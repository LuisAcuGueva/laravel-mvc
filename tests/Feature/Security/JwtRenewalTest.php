<?php

namespace Tests\Feature\Security;

use App\Models\Activity;
use App\Models\AuthSession;
use App\Models\Client;
use App\Models\RefreshToken;
use App\Models\User;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\AuthenticatesWithJwt;
use Tests\TestCase;

class JwtRenewalTest extends TestCase
{
    use AuthenticatesWithJwt, RefreshDatabase;

    public function test_guest_is_redirected_without_revealing_whether_a_client_exists(): void
    {
        $client = Client::factory()->create();

        $this->get("/clients/{$client->id}")->assertRedirect('/login');
        $this->get('/clients/999999')->assertRedirect('/login');
        $this->getJson('/clients')->assertUnauthorized();
    }

    public function test_login_sets_two_http_only_cookies(): void
    {
        $user = User::factory()->create();
        $response = $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/clients');

        foreach (['access_token', 'refresh_token'] as $name) {
            $cookie = $response->getCookie($name);
            $this->assertTrue($cookie->isHttpOnly());
            $this->assertSame('lax', $cookie->getSameSite());
        }
    }

    public function test_expired_access_token_is_renewed_in_the_same_request(): void
    {
        $pair = $this->signIn();
        $this->travel(16)->minutes();

        $response = $this->get('/clients')->assertOk();

        $this->assertNotSame($pair->accessToken, $response->getCookie('access_token')->getValue());
        $this->assertNotSame($pair->refreshToken, $response->getCookie('refresh_token')->getValue());
        $this->assertDatabaseCount('auth_sessions', 1);
    }

    public function test_form_submitted_with_expired_access_token_is_not_lost(): void
    {
        $this->signIn();
        $this->travel(16)->minutes();

        $this->post('/clients', ['name' => 'Ana', 'email' => 'ana@example.com'])->assertRedirect();
        $this->assertDatabaseHas('clients', ['email' => 'ana@example.com']);
    }

    public function test_renews_when_browser_already_dropped_the_access_cookie(): void
    {
        $pair = $this->signIn();
        $this->defaultCookies = [];

        $this->withCookies(['refresh_token' => $pair->refreshToken])->get('/clients')->assertOk()->assertCookie('access_token');
    }

    public function test_valid_access_token_does_not_rotate(): void
    {
        $this->signIn();
        $this->get('/clients')->assertOk()->assertCookieMissing('refresh_token');
    }

    public function test_new_cookies_are_delivered_even_when_the_page_fails(): void
    {
        $this->signIn();
        $this->travel(16)->minutes();
        $this->get('/clients/999999')->assertNotFound()->assertCookie('refresh_token')->assertHeader('X-Frame-Options', 'DENY');
    }

    public function test_simultaneous_requests_receive_the_same_pair(): void
    {
        $this->signIn();
        $this->travel(16)->minutes();

        $first = $this->get('/clients')->getCookie('refresh_token')->getValue();
        $second = $this->get('/clients')->assertOk()->getCookie('refresh_token')->getValue();

        $this->assertSame($first, $second);
        $this->assertSame(2, RefreshToken::count());
    }

    public function test_reusing_an_old_refresh_token_revokes_the_whole_session(): void
    {
        $old = $this->signIn();
        $this->travel(16)->minutes();
        $response = $this->get('/clients');
        $fresh = ['access_token' => $response->getCookie('access_token')->getValue(), 'refresh_token' => $response->getCookie('refresh_token')->getValue()];

        $this->travel(21)->seconds();
        $this->useTokens($old);
        $this->get('/clients')->assertRedirect('/login');

        $this->assertSame('refresh_reuse', AuthSession::sole()->revoked_reason);
        $this->withCookies($fresh)->get('/clients')->assertRedirect('/login');
    }

    public function test_logout_kills_a_copied_access_token_immediately(): void
    {
        $this->signIn();
        $this->post('/logout')->assertRedirect('/login');
        $this->get('/clients')->assertRedirect('/login');
    }

    public function test_token_version_and_inactive_user_are_rejected(): void
    {
        $user = User::factory()->create();
        $this->signIn($user);
        $user->increment('token_version');
        $this->get('/clients')->assertRedirect('/login');

        $this->signIn($user->fresh());
        $this->get('/clients')->assertOk();
        $user->forceFill(['status' => 'inactive'])->save();
        $this->get('/clients')->assertRedirect('/login');
    }

    public function test_forged_or_foreign_tokens_are_rejected_and_not_renewed(): void
    {
        $pair = $this->signIn();
        $claims = ['iss' => 'otro', 'aud' => 'otro', 'exp' => now()->addHour()->timestamp, 'sub' => '1'];

        foreach ([str_repeat('x', 40), config('jwt.secret')] as $secret) {
            $this->withCookies(['access_token' => JWT::encode($claims, $secret, 'HS256')])->get('/clients')->assertRedirect('/login');
        }
        $this->assertNull(RefreshToken::sole()->used_at);
    }

    public function test_session_has_an_absolute_limit(): void
    {
        $this->signIn();
        for ($day = 0; $day < 30; $day += 6) {
            $this->travel(6)->days();
            $response = $this->get('/clients');
            if ($response->isRedirect()) {
                break;
            }
            $this->withCookies(['access_token' => $response->getCookie('access_token')->getValue(), 'refresh_token' => $response->getCookie('refresh_token')->getValue()]);
        }
        $this->assertSame(24, $day);
        $response->assertRedirect('/login');
    }

    public function test_there_is_no_refresh_endpoint(): void
    {
        foreach (Route::getRoutes() as $route) {
            $this->assertStringNotContainsString('refresh', $route->uri());
        }
    }

    public function test_audit_records_who_what_where_and_is_immutable(): void
    {
        $user = User::factory()->create();
        $pair = $this->signIn($user);
        $this->withHeader('X-Request-Id', 'prueba-12345678');

        $this->post('/clients', ['name' => 'Ana', 'email' => 'ana@example.com']);
        $client = Client::sole();
        $this->put("/clients/{$client->id}", ['name' => 'Ana María', 'email' => 'ana@example.com']);
        $this->delete("/clients/{$client->id}");

        $this->assertSame(['created', 'updated', 'deleted'], Activity::where('subject_type', 'client')->orderBy('id')->pluck('event')->all());
        $update = Activity::where('event', 'updated')->sole();
        $this->assertSame(['name' => 'Ana María'], $update->properties['attributes']);
        $this->assertSame(['name' => 'Ana'], $update->properties['old']);
        $this->assertSame('client', $update->subject_type);
        $this->assertTrue($update->causer->is($user));
        $this->assertSame($pair->sessionId, $update->session_id);
        $this->assertSame('prueba-12345678', $update->request_id);
        $this->assertSame('127.0.0.1', $update->ip_address);

        $this->expectException(\LogicException::class);
        $update->delete();
    }

    public function test_request_id_and_headers(): void
    {
        foreach (["abcdefgh\n", 'corto', str_repeat('a', 65), 'con espacio 123'] as $bad) {
            $this->assertNotSame($bad, $this->get('/login', ['X-Request-Id' => $bad])->headers->get('X-Request-Id'));
        }
        $this->get('/login')->assertHeader('Content-Security-Policy')->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_login_is_limited_per_account_across_ips(): void
    {
        for ($i = 1; $i <= 15; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])->post('/login', ['email' => 'a@b.com', 'password' => 'mala-clave-xyz'])->assertSessionHasErrors('email');
        }
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])->post('/login', ['email' => 'a@b.com', 'password' => 'x'])->assertTooManyRequests();
        $log = file_get_contents(collect(glob(storage_path('logs/security-*.log')))->last());
        $this->assertStringContainsString('login_failed', $log);
        $this->assertStringNotContainsString('mala-clave-xyz', $log);
    }
}
