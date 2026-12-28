<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Support\Audit\AuditContext;
use App\Support\Security\SecurityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Acciones del usuario sobre su propia cuenta, comunes a la web y a la futura API. */
class AccountService
{
    public function __construct(private readonly TokenService $tokens) {}

    /** Cierra todas las sesiones y devuelve una nueva para el dispositivo actual. */
    public function changePassword(User $user, string $password, Request $request): TokenPair
    {
        $pair = DB::transaction(function () use ($user, $password, $request): TokenPair {
            // El modelo sube token_version y revoca las sesiones al guardar.
            $user->forceFill(['password' => $password])->save();
            $pair = $this->tokens->startSession($user, $request);

            app(AuditContext::class)->sessionId = $pair->sessionId;
            activity('auth')->performedOn($user)->causedBy($user)->event('password_changed')->log('password_changed');

            return $pair;
        });

        SecurityLogger::log('password_changed', $request);

        return $pair;
    }

    /** @param array<string, mixed> $context */
    public function recordRevokedSessions(User $user, Request $request, array $context): void
    {
        activity('auth')->performedOn($user)->causedBy($user)->withProperties(['attributes' => $context])
            ->event('sessions_revoked')->log('sessions_revoked');
        SecurityLogger::log('sessions_revoked', $request);
    }
}
