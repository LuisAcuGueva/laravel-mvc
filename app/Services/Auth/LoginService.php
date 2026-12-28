<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Support\Audit\AuditContext;
use App\Support\Security\SecurityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Inicio y cierre de sesión comunes a la web (cookies) y a la API (cabeceras). */
class LoginService
{
    public function __construct(private readonly TokenService $tokens) {}

    public function login(Request $request): TokenPair
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $user = User::where('email', Str::lower($data['email']))->first();

        // Siempre se comprueba un hash: el tiempo de respuesta no revela si el email existe.
        $hash = $user->password ?? $this->dummyHash();
        $valid = Hash::check($data['password'], $hash);

        if ($user === null || ! $valid || $user->status !== User::STATUS_ACTIVE) {
            SecurityLogger::log('login_failed', $request, ['email' => SecurityLogger::maskEmail($data['email'])]);

            throw ValidationException::withMessages(['email' => 'Credenciales incorrectas.']);
        }

        $pair = $this->tokens->startSession($user, $request);

        Auth::setUser($user);
        app(AuditContext::class)->sessionId = $pair->sessionId;
        $user->forceFill(['last_login_at' => now()])->saveQuietly();
        activity('auth')->causedBy($user)->event('login')->log('login');
        SecurityLogger::log('login_succeeded', $request);

        return $pair;
    }

    /**
     * Hash de relleno para emails que no existen. Se guarda en caché: generarlo en cada
     * petición duplicaría el tiempo de respuesta y delataría qué cuentas existen.
     */
    private function dummyHash(): string
    {
        return Cache::rememberForever(
            'auth:dummy_hash:'.config('hashing.bcrypt.rounds'),
            fn (): string => Hash::make(Str::random(32)),
        );
    }

    public function logout(Request $request): void
    {
        $this->tokens->revokeSession($request->attributes->get('auth_session'), 'logout');
        activity('auth')->causedBy($request->user())->event('logout')->log('logout');
    }
}
