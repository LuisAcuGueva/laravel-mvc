<?php

namespace Tests\Feature\Security;

use App\Models\Activity;
use App\Models\AuthSession;
use App\Models\RefreshToken;
use App\Models\User;
use App\Services\Auth\TokenPair;
use App\Services\Auth\TokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\AuthenticatesWithJwt;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use AuthenticatesWithJwt, RefreshDatabase;

    private const NEW_PASSWORD = 'Clave-nueva-2026';

    private function otherDevice(User $user): TokenPair
    {
        return app(TokenService::class)->startSession($user, Request::create('/'));
    }

    private function changePassword(array $overrides = [])
    {
        return $this->from('/account/password')->put('/account/password', [
            'current_password' => 'password',
            'password' => self::NEW_PASSWORD,
            'password_confirmation' => self::NEW_PASSWORD,
            ...$overrides,
        ]);
    }

    public function test_changing_the_password_closes_every_session_and_opens_a_new_one(): void
    {
        $user = User::factory()->create();
        $other = $this->otherDevice($user);
        $current = $this->signIn($user);

        $response = $this->changePassword()->assertRedirect('/account/password')->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->fresh()->password));
        $this->assertSame(2, $user->fresh()->token_version);
        $this->assertSame(2, AuthSession::whereNotNull('revoked_at')->where('revoked_reason', 'password_changed')->count());
        $this->assertSame(1, AuthSession::active()->count());
        $this->assertSame(1, Activity::where('event', 'password_changed')->count());

        $new = [
            'access_token' => $response->getCookie('access_token')->getValue(),
            'refresh_token' => $response->getCookie('refresh_token')->getValue(),
        ];
        $this->withCookies($new)->get('/account/devices')->assertOk();

        foreach ([$current, $other] as $old) {
            $this->useTokens($old);
            $this->get('/account/devices')->assertRedirect('/login');
        }
    }

    public function test_rejects_wrong_current_or_weak_new_password(): void
    {
        $this->signIn();

        $this->changePassword(['current_password' => 'otra'])->assertSessionHasErrors('current_password');
        $this->changePassword(['password' => 'corta', 'password_confirmation' => 'corta'])->assertSessionHasErrors('password');
        $this->changePassword(['password_confirmation' => 'no-coincide'])->assertSessionHasErrors('password');

        $this->assertSame(1, AuthSession::active()->count());
    }

    public function test_password_attempts_are_limited(): void
    {
        $this->signIn();

        for ($i = 0; $i < 5; $i++) {
            $this->changePassword(['current_password' => 'otra'])->assertRedirect();
        }

        $this->changePassword()->assertTooManyRequests();
    }

    public function test_closing_a_device_cuts_its_access_on_the_next_request(): void
    {
        $user = User::factory()->create();
        $other = $this->otherDevice($user);
        $current = $this->signIn($user);

        $this->get('/account/devices')->assertOk()->assertSee('Este dispositivo');
        $this->delete("/account/devices/{$other->sessionId}")->assertRedirect('/account/devices');

        $this->useTokens($other);
        $this->get('/account/devices')->assertRedirect('/login');
        $this->useTokens($current);
        $this->get('/account/devices')->assertOk();
    }

    public function test_cannot_see_or_close_another_users_session(): void
    {
        $foreign = $this->otherDevice(User::factory()->create());
        $this->signIn();

        $this->get('/account/devices')->assertDontSee($foreign->sessionId);
        $this->delete("/account/devices/{$foreign->sessionId}")->assertNotFound();
        $this->delete('/account/devices')->assertRedirect();
        $this->assertNull(AuthSession::find($foreign->sessionId)->revoked_at);
    }

    public function test_close_all_the_others_keeps_the_current_one(): void
    {
        $user = User::factory()->create();
        $this->otherDevice($user);
        $this->otherDevice($user);
        $current = $this->signIn($user);

        $this->delete('/account/devices')->assertRedirect('/account/devices');

        $this->assertSame([$current->sessionId], AuthSession::active()->pluck('id')->all());
        $this->assertSame(1, Activity::where('event', 'sessions_revoked')->count());
    }

    public function test_deactivating_or_changing_the_password_elsewhere_revokes_sessions(): void
    {
        foreach ([['status' => User::STATUS_INACTIVE], ['password' => self::NEW_PASSWORD]] as $change) {
            $user = User::factory()->create();
            $this->otherDevice($user);

            $user->forceFill($change)->save();

            $this->assertSame(0, AuthSession::active()->where('user_id', $user->id)->count());
            $this->assertSame(2, $user->fresh()->token_version);
        }
    }

    public function test_status_and_token_version_cannot_be_mass_assigned(): void
    {
        $user = User::factory()->create();

        $user->fill(['status' => User::STATUS_INACTIVE, 'token_version' => 99]);

        $this->assertFalse($user->isDirty());
    }

    public function test_prune_keeps_what_is_still_needed(): void
    {
        $user = User::factory()->create();
        $old = $this->otherDevice($user);
        app(TokenService::class)->revokeAllSessions($user, 'logout');
        $this->travel(91)->days();

        $live = $this->otherDevice($user);
        RefreshToken::where('auth_session_id', $live->sessionId)->update(['used_at' => now()]);

        $this->artisan('auth:prune')->assertSuccessful();

        $this->assertNull(AuthSession::find($old->sessionId));
        $this->assertNotNull(AuthSession::find($live->sessionId));
        $this->assertSame(1, RefreshToken::whereNotNull('used_at')->count());
        $this->assertSame(1, RefreshToken::count());
    }

    public function test_activity_log_is_cleaned_after_a_year(): void
    {
        $this->travel(-366)->days();
        activity()->log('antiguo');
        $this->travelBack();
        activity()->log('reciente');

        $this->artisan('activitylog:clean', ['--force' => true])->assertSuccessful();

        $this->assertSame(['reciente'], Activity::pluck('description')->all());
    }
}
