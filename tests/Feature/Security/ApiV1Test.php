<?php

namespace Tests\Feature\Security;

use App\Models\Activity;
use App\Models\AuthSession;
use App\Models\Client;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ApiV1Test extends TestCase
{
    use RefreshDatabase;

    private const NEW_PASSWORD = 'Clave-nueva-2026';

    /** @return array{access_token: string, refresh_token: string} */
    private function tokensFor(User $user, string $role = 'admin'): array
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user->syncRoles($role);

        return $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])->json('data');
    }

    private function api(string $method, string $uri, array $tokens, array $data = []): TestResponse
    {
        return $this->json($method, "/api/v1/{$uri}", $data, [
            'Authorization' => "Bearer {$tokens['access_token']}",
            'X-Refresh-Token' => $tokens['refresh_token'],
        ]);
    }

    public function test_client_crud_lists_only_declared_fields_and_is_audited(): void
    {
        $user = User::factory()->create();
        $tokens = $this->tokensFor($user);

        $id = $this->api('POST', 'clients', $tokens, ['name' => 'Ana', 'email' => 'ana@example.com'])
            ->assertCreated()->assertHeader('Cache-Control', 'no-store, private')->json('data.id');

        $show = $this->api('GET', "clients/{$id}", $tokens)->assertOk();
        $this->assertSame(['id', 'name', 'email', 'phone', 'address', 'created_at', 'updated_at'], array_keys($show->json('data')));

        $this->api('GET', 'clients', $tokens)->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $id);
        $this->api('PUT', "clients/{$id}", $tokens, ['name' => 'Ana María', 'email' => 'ana@example.com'])
            ->assertOk()->assertJsonPath('data.name', 'Ana María');
        $this->api('DELETE', "clients/{$id}", $tokens)->assertNoContent();

        $this->assertSoftDeleted('clients', ['id' => $id]);
        $activity = Activity::where('subject_type', 'client')->orderBy('id')->get();
        $this->assertSame(['created', 'updated', 'deleted'], $activity->pluck('event')->all());
        $this->assertTrue($activity->every(fn (Activity $a): bool => $a->causer->is($user) && $a->session_id !== null));
    }

    public function test_api_applies_the_same_permissions(): void
    {
        $tokens = $this->tokensFor(User::factory()->create(), 'contabilidad');
        $client = Client::factory()->create();

        $this->api('GET', "clients/{$client->id}", $tokens)->assertOk();
        $this->api('POST', 'clients', $tokens, ['name' => 'X', 'email' => 'x@example.com'])->assertForbidden();
        $this->api('PUT', "clients/{$client->id}", $tokens, ['name' => 'X', 'email' => 'x@example.com'])->assertForbidden();
        $this->api('DELETE', "clients/{$client->id}", $tokens)->assertForbidden();
        $this->api('DELETE', 'clients/999999', $tokens)->assertForbidden();
    }

    public function test_every_error_has_the_same_shape_and_no_internals(): void
    {
        config(['app.debug' => true]);
        Route::get('/api/v1/prueba-error', fn () => throw new \RuntimeException('secreto interno'));
        $admin = $this->tokensFor(User::factory()->create());
        $reader = $this->tokensFor(User::factory()->create(), 'contabilidad');

        $errors = [
            401 => $this->getJson('/api/v1/clients'),
            403 => $this->api('POST', 'clients', $reader),
            404 => $this->api('GET', 'clients/999999', $admin),
            405 => $this->getJson('/api/v1/auth/login'),
            422 => $this->api('POST', 'clients', $admin),
            500 => $this->getJson('/api/v1/prueba-error'),
        ];
        for ($i = 0; $i < 6; $i++) {
            $errors[429] = $this->api('PUT', 'account/password', $admin);
        }

        foreach ($errors as $status => $response) {
            $keys = $status === 422 ? ['message', 'request_id', 'errors'] : ['message', 'request_id'];
            $response->assertStatus($status);
            $this->assertSame($keys, array_keys($response->json()), "Forma del {$status}");
            $this->assertSame($response->headers->get('X-Request-Id'), $response->json('request_id'));
        }
        $this->assertStringNotContainsString('secreto interno', $errors[500]->getContent());
    }

    public function test_renewed_tokens_travel_also_on_error_responses(): void
    {
        $tokens = $this->tokensFor(User::factory()->create(), 'contabilidad');
        $this->travel(16)->minutes();

        $this->api('POST', 'clients', $tokens)->assertForbidden()
            ->assertHeader('X-New-Access-Token')->assertHeader('X-New-Refresh-Token');
    }

    public function test_password_change_returns_a_pair_and_kills_the_previous_ones(): void
    {
        $user = User::factory()->create();
        $old = $this->tokensFor($user);
        $other = $this->tokensFor($user);
        $this->travel(16)->minutes(); // la misma petición renueva y cambia la contraseña

        $response = $this->api('PUT', 'account/password', $old, [
            'current_password' => 'password',
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
        ])->assertOk()->assertHeaderMissing('X-New-Access-Token')->assertHeader('Cache-Control', 'no-store, private');

        $this->api('GET', 'auth/me', $response->json('data'))->assertOk();
        $this->api('GET', 'auth/me', $old)->assertUnauthorized();
        $this->api('GET', 'auth/me', $other)->assertUnauthorized();
    }

    public function test_devices_can_be_listed_and_closed(): void
    {
        $user = User::factory()->create();
        $phone = $this->tokensFor($user);
        $laptop = $this->tokensFor($user);
        $foreign = AuthSession::where('user_id', $user->id)->count();
        $stranger = $this->tokensFor(User::factory()->create());
        $strangerSession = AuthSession::latest('id')->where('user_id', '!=', $user->id)->sole();

        $list = $this->api('GET', 'account/devices', $phone)->assertOk()->assertJsonCount($foreign, 'data');
        $this->assertSame(['id', 'user_agent', 'ip_address', 'current', 'created_at', 'last_used_at'], array_keys($list->json('data.0')));
        $target = collect($list->json('data'))->firstWhere('current', false)['id'];

        $this->api('DELETE', "account/devices/{$strangerSession->id}", $phone)->assertNotFound();
        $this->api('DELETE', "account/devices/{$target}", $phone)->assertNoContent();
        $this->api('GET', 'auth/me', $laptop)->assertUnauthorized();

        $third = $this->tokensFor($user);
        $this->api('DELETE', 'account/devices', $phone)->assertNoContent();
        $this->api('GET', 'auth/me', $third)->assertUnauthorized();
        $this->api('GET', 'auth/me', $phone)->assertOk();
        $this->api('GET', 'auth/me', $stranger)->assertOk();
    }

    public function test_cors_is_closed_to_other_origins(): void
    {
        $preflight = ['Origin' => 'https://otro.example', 'Access-Control-Request-Method' => 'POST'];

        $this->withHeaders($preflight)->options('/api/v1/auth/login')->assertHeaderMissing('Access-Control-Allow-Origin');

        config(['cors.allowed_origins' => ['https://app.example']]);
        $this->withHeaders(['Origin' => 'https://app.example'] + $preflight)->options('/api/v1/auth/login')
            ->assertHeader('Access-Control-Allow-Origin', 'https://app.example')
            ->assertHeaderMissing('Access-Control-Allow-Credentials');
    }
}
