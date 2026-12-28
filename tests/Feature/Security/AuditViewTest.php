<?php

namespace Tests\Feature\Security;

use App\Models\Activity;
use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\AuthenticatesWithJwt;
use Tests\TestCase;

class AuditViewTest extends TestCase
{
    use AuthenticatesWithJwt, RefreshDatabase;

    public function test_only_users_with_audit_view_can_read_it(): void
    {
        $this->get('/audit')->assertRedirect('/login');

        $this->signIn(role: 'asesor');
        $client = Client::factory()->create();
        $this->get('/audit')->assertForbidden();
        $this->get('/audit/999999')->assertForbidden();
        $this->get(route('clients.show', $client))->assertOk()->assertDontSee('Ver historial')->assertDontSee(route('audit.index'), false);

        $this->signIn(role: 'auditor');
        $this->get('/audit')->assertOk();
        $this->get('/audit/999999')->assertNotFound();
        $this->get(route('clients.show', $client))->assertOk()->assertSee('Ver historial');
    }

    public function test_lists_and_filters(): void
    {
        $author = User::factory()->create(['name' => 'Marta Ruiz']);
        $pair = $this->signIn($author);
        $this->post('/clients', ['name' => 'Ana', 'email' => 'ana@example.com']);
        $this->post('/clients', ['name' => 'Luis', 'email' => 'luis@example.com']);
        [$ana, $luis] = Client::orderBy('id')->get()->all();

        $ids = fn (array $filters): array => $this->get(route('audit.index', $filters))->assertOk()
            ->viewData('activities')->pluck('id')->all();
        $created = Activity::where('subject_type', 'client')->orderByDesc('id')->pluck('id')->all();

        $this->assertSame($created, $ids(['subject_type' => 'client']));
        $this->assertSame([$created[1]], $ids(['subject_type' => 'client', 'subject_id' => $ana->id]));
        $this->assertSame($created, $ids(['event' => 'created', 'subject_type' => 'client', 'user' => $author->id]));
        $this->assertSame($created, $ids(['session' => $pair->sessionId, 'subject_type' => 'client']));
        $this->assertSame([], $ids(['user' => $author->id + 100]));
        $this->assertSame([], $ids(['subject_type' => 'client', 'from' => now()->addDays(2)->format('Y-m-d')]));
    }

    public function test_date_filter_uses_the_local_day(): void
    {
        config(['app.display_timezone' => 'America/Lima']);
        // 03:00 UTC del día 10 todavía es la noche del día 9 en Lima.
        $this->travelTo('2026-03-10 03:00:00');
        $this->signIn();
        Client::factory()->create();

        $count = fn (string $day): int => $this->get(route('audit.index', ['subject_type' => 'client', 'from' => $day, 'to' => $day]))
            ->viewData('activities')->total();

        $this->assertSame(1, $count('2026-03-09'));
        $this->assertSame(0, $count('2026-03-10'));
    }

    public function test_invalid_filters_return_to_the_list(): void
    {
        $this->signIn();

        foreach ([['subject_id' => 1], ['subject_type' => 'App\Models\User'], ['session' => 'x'], ['from' => '2026-02-02', 'to' => '2026-02-01']] as $filters) {
            $this->get(route('audit.index', $filters))->assertRedirect(route('audit.index'))->assertSessionHasErrors();
        }
    }

    public function test_detail_shows_changes_escaped(): void
    {
        $this->signIn();
        $client = Client::factory()->create(['name' => 'Ana']);
        $client->update(['name' => '<script>alert(1)</script>']);
        $activity = Activity::where('event', 'updated')->where('subject_type', 'client')->sole();

        $this->get(route('audit.show', $activity))
            ->assertOk()
            ->assertSee('Ana')
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)', false);
    }

    public function test_user_changes_are_audited_without_secrets(): void
    {
        $user = User::factory()->create(['name' => 'Ana', 'password' => 'Secreta-muy-larga-1']);
        $user->update(['password' => 'Otra-clave-larga-2']);
        $user->forceFill(['remember_token' => 'abc', 'token_version' => 2, 'last_login_at' => now()])->save();
        $user->forceFill(['name' => 'Ana María', 'status' => User::STATUS_INACTIVE])->save();

        $activities = Activity::where('subject_type', 'user')->orderBy('id')->get();

        // Cambiar solo contraseña, token o último ingreso no deja registro.
        $this->assertSame(['created', 'updated'], $activities->pluck('event')->all());
        $this->assertEqualsCanonicalizing(['name', 'email', 'status'], array_keys($activities[0]->properties['attributes']));
        $this->assertEqualsCanonicalizing(['name', 'status'], array_keys($activities[1]->properties['attributes']));
        $this->assertStringNotContainsString('$2y$', $activities->toJson());
    }
}
