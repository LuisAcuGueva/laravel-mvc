<?php

namespace Tests\Feature\Security;

use App\Models\Activity;
use App\Models\Client;
use App\Models\User;
use App\Services\Auth\RoleService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Concerns\AuthenticatesWithJwt;
use Tests\TestCase;

class PermissionsTest extends TestCase
{
    use AuthenticatesWithJwt, RefreshDatabase;

    /** Rutas sin permiso, nombradas una por una. Cualquier otra ruta debe llevar jwt y permission. */
    private const EXCEPTIONS = [
        'GET /', 'GET up',
        'GET login', 'POST login', 'POST logout',
        // Cuenta propia: cada usuario solo alcanza lo suyo.
        'GET account/password', 'PUT account/password', 'GET account/devices',
        'DELETE account/devices', 'DELETE account/devices/{session}',
        'POST api/v1/auth/login', 'GET api/v1/auth/me', 'POST api/v1/auth/logout',
        'PUT api/v1/account/password', 'GET api/v1/account/devices',
        'DELETE api/v1/account/devices', 'DELETE api/v1/account/devices/{session}',
    ];

    public function test_every_business_route_requires_authentication_and_permission(): void
    {
        foreach (Route::getRoutes() as $route) {
            $name = $route->methods()[0].' '.$route->uri();

            // Route::redirect responde a todos los verbos.
            if (in_array($name, self::EXCEPTIONS, true) || $route->uri() === '/') {
                continue;
            }

            $middleware = $route->gatherMiddleware();
            $jwt = str_starts_with($route->uri(), 'api/') ? 'jwt:api' : 'jwt';

            $this->assertContains($jwt, $middleware, "{$name} no exige {$jwt}");
            $this->assertNotEmpty(
                array_filter($middleware, fn ($m) => is_string($m) && str_starts_with($m, 'permission:')),
                "{$name} no exige un permiso",
            );
        }
    }

    public function test_a_role_without_delete_sees_no_button_and_gets_403(): void
    {
        $this->signIn(role: 'asesor');
        $client = Client::factory()->create();

        $this->get(route('clients.show', $client))
            ->assertOk()
            ->assertSee(route('clients.edit', $client), false)
            ->assertDontSee('data-confirm', false);

        $this->delete(route('clients.destroy', $client))->assertForbidden()->assertSee('Acceso denegado');
        $this->delete('/clients/999999')->assertForbidden();
        $this->assertNotSoftDeleted($client);
    }

    public function test_read_only_role_cannot_create_or_edit(): void
    {
        $this->signIn(role: 'contabilidad');
        $client = Client::factory()->create();

        $this->get(route('clients.index'))->assertOk()->assertDontSee('Nuevo cliente');
        $this->get(route('clients.create'))->assertForbidden();
        $this->put(route('clients.update', $client), ['name' => 'X', 'email' => 'x@example.com'])->assertForbidden();
    }

    public function test_user_without_role_cannot_see_clients(): void
    {
        $this->signIn(role: null);

        $this->get(route('clients.index'))->assertForbidden();
    }

    public function test_seeder_can_run_twice(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->assertSame(count(config('access.roles')), Role::count());
        $this->assertSame(count(config('access.permissions')), Permission::count());
    }

    public function test_role_changes_are_audited(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();

        app(RoleService::class)->sync($user, ['asesor']);
        app(RoleService::class)->sync($user, ['asesor']);

        $activity = Activity::where('event', 'roles_updated')->sole();
        $this->assertSame(['roles' => []], $activity->properties['old']);
        $this->assertSame(['roles' => ['asesor']], $activity->properties['attributes']);
    }

    public function test_create_admin_command_requires_a_strong_password(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $run = fn (string $password) => $this->artisan('user:create-admin')
            ->expectsQuestion('Nombre', 'Ana')
            ->expectsQuestion('Email', 'ana@example.com')
            ->expectsQuestion('Contraseña', $password)
            ->expectsQuestion('Repite la contraseña', $password);

        $run('corta')->assertFailed()->run();
        $this->assertDatabaseCount('users', 0);

        $run('Clave-segura-2026')->assertSuccessful()->run();
        $this->assertTrue(User::sole()->hasRole('admin'));
    }
}
