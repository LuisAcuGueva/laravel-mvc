<?php

namespace Tests\Feature\Security;

use App\Models\AuthSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\AuthenticatesWithJwt;
use Tests\TestCase;

class ApiAuthTest extends TestCase
{
    use AuthenticatesWithJwt, RefreshDatabase;

    private function login(): array
    {
        $user = User::factory()->create();

        return $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json('data');
    }

    private function me(string $access, string $refresh = ''): TestResponse
    {
        return $this->getJson('/api/v1/auth/me', ['Authorization' => "Bearer {$access}", 'X-Refresh-Token' => $refresh]);
    }

    public function test_api_limit_is_counted_per_user_and_not_per_ip(): void
    {
        $first = $this->login();
        $second = $this->login();

        $this->me($first['access_token'])->assertHeader('X-RateLimit-Remaining', 119);
        $this->me($first['access_token'])->assertHeader('X-RateLimit-Remaining', 118);
        $this->me($second['access_token'])->assertHeader('X-RateLimit-Remaining', 119);
    }

    public function test_dummy_hash_is_generated_once_for_unknown_emails(): void
    {
        Hash::shouldReceive('make')->once()->andReturn('hash-de-relleno');
        Hash::shouldReceive('check')->twice()->andReturnFalse();

        foreach (['nadie@example.com', 'otro@example.com'] as $email) {
            $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => 'x'])->assertUnprocessable();
        }
    }

    public function test_login_and_me_without_cookies(): void
    {
        $tokens = $this->login();
        $response = $this->me($tokens['access_token'])->assertOk()->assertHeaderMissing('X-New-Access-Token');
        $this->assertSame(['id', 'name', 'email'], array_keys($response->json('data')));
        $this->assertSame([], $response->headers->getCookies());
    }

    public function test_expired_token_is_renewed_through_headers(): void
    {
        $tokens = $this->login();
        $this->travel(16)->minutes();

        $response = $this->me($tokens['access_token'], $tokens['refresh_token'])->assertOk();
        $access = $response->headers->get('X-New-Access-Token');
        $refresh = $response->headers->get('X-New-Refresh-Token');
        $this->me($access, $refresh)->assertOk()->assertHeaderMissing('X-New-Access-Token');

        $this->travel(21)->seconds();
        $this->me($tokens['access_token'], $tokens['refresh_token'])->assertUnauthorized();
        $this->assertSame('refresh_reuse', AuthSession::sole()->revoked_reason);
    }

    public function test_expired_token_without_refresh_is_rejected(): void
    {
        $tokens = $this->login();
        $this->travel(16)->minutes();
        $this->me($tokens['access_token'])->assertUnauthorized()->assertJsonPath('message', 'No autenticado.')->assertJsonStructure(['message', 'request_id']);
    }

    public function test_api_ignores_web_cookies(): void
    {
        $pair = $this->signIn();
        $this->withCredentials()->withUnencryptedCookies(['access_token' => $pair->accessToken, 'refresh_token' => $pair->refreshToken])
            ->postJson('/api/v1/auth/logout')->assertUnauthorized();
        $this->assertNull(AuthSession::sole()->revoked_at);
    }

    public function test_logout_and_json_errors_without_accept_header(): void
    {
        $tokens = $this->login();
        $this->postJson('/api/v1/auth/logout', [], ['Authorization' => "Bearer {$tokens['access_token']}"])->assertNoContent();
        $this->me($tokens['access_token'], $tokens['refresh_token'])->assertUnauthorized();
        $this->post('/api/v1/auth/login', [])->assertUnprocessable()->assertJsonValidationErrors(['email', 'password']);
        $this->get('/api/v1/no-existe')->assertNotFound()->assertHeader('Content-Type', 'application/json');
    }
}
