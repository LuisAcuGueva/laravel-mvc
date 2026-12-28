<?php

namespace Tests\Concerns;

use App\Models\User;
use App\Services\Auth\TokenPair;
use App\Services\Auth\TokenService;
use Illuminate\Http\Request;

trait AuthenticatesWithJwt
{
    protected function signIn(?User $user = null): TokenPair
    {
        $pair = app(TokenService::class)->startSession($user ?? User::factory()->create(), Request::create('/'));
        $this->useTokens($pair);

        return $pair;
    }

    protected function useTokens(TokenPair $pair): void
    {
        $this->withCookies(['access_token' => $pair->accessToken, 'refresh_token' => $pair->refreshToken]);
    }
}
