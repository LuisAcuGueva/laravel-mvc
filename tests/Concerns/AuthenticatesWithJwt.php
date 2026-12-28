<?php

namespace Tests\Concerns;

use App\Models\User;
use App\Services\Auth\TokenPair;
use App\Services\Auth\TokenService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\Request;

trait AuthenticatesWithJwt
{
    protected function signIn(?User $user = null, ?string $role = 'admin'): TokenPair
    {
        $user ??= User::factory()->create();

        if ($role !== null) {
            $this->seed(RolesAndPermissionsSeeder::class);
            $user->assignRole($role);
        }

        $pair = app(TokenService::class)->startSession($user, Request::create('/'));
        $this->useTokens($pair);

        return $pair;
    }

    protected function useTokens(TokenPair $pair): void
    {
        $this->withCookies(['access_token' => $pair->accessToken, 'refresh_token' => $pair->refreshToken]);
    }
}
