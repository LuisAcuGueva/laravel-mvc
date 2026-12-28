<?php

namespace App\Http\Middleware;

use App\Exceptions\RefreshRejected;
use App\Models\AuthSession;
use App\Models\User;
use App\Services\Auth\TokenService;
use App\Support\Audit\AuditContext;
use App\Support\Http\ApiError;
use App\Support\Security\SecurityLogger;
use Closure;
use Firebase\JWT\ExpiredException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * `jwt`: web, tokens en cookies HttpOnly (exige el CSRF del grupo web).
 * `jwt:api`: móvil y API, tokens en cabeceras; las cookies se ignoran.
 */
class JwtAuthenticate
{
    public function __construct(private readonly TokenService $tokens) {}

    public function handle(Request $request, Closure $next, string $transport = 'web'): Response
    {
        $api = $transport === 'api';
        $access = (string) ($api ? $request->bearerToken() : $request->cookie($this->tokens->cookieName('access_token')));
        $refresh = (string) ($api ? $request->header('X-Refresh-Token') : $request->cookie($this->tokens->cookieName('refresh_token')));
        $claims = null;
        $newPair = null;

        if ($access !== '') {
            try {
                $claims = $this->tokens->decode($access);
            } catch (ExpiredException) {
                // Caducado pero auténtico: se renueva más abajo.
            } catch (Throwable) {
                SecurityLogger::log('access_token_invalid', $request);

                return $this->deny($request, $api);
            }
        }

        if ($claims === null) {
            if ($refresh === '') {
                return $this->deny($request, $api);
            }

            try {
                $newPair = $this->tokens->rotate($refresh, $request);
            } catch (RefreshRejected $e) {
                SecurityLogger::log('refresh_rejected', $request, ['reason' => $e->getMessage()]);

                return $this->deny($request, $api);
            }

            $claims = $this->tokens->decode($newPair->accessToken);
        }

        // Se consulta en cada petición: cerrar una sesión corta el acceso al instante.
        $session = AuthSession::with('user')->find($claims['sid'] ?? null);
        $user = $session?->user;

        if ($user === null
            || ! $session->isActive()
            || (string) $user->id !== ($claims['sub'] ?? null)
            || $user->status !== User::STATUS_ACTIVE
            || $user->token_version !== ($claims['tv'] ?? null)) {
            return $this->deny($request, $api);
        }

        Auth::setUser($user);
        $request->attributes->set('auth_session', $session);
        app(AuditContext::class)->sessionId = $session->id;

        if ($newPair !== null && ! $api) {
            $this->tokens->queueCookies($newPair);
        }

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        // Si la propia petición cerró la sesión (salir, cambiar la contraseña), el par renovado ya no
        // vale: enviarlo haría que la app lo guardara encima del bueno.
        if ($newPair !== null && $api && AuthSession::whereKey($session->id)->whereNull('revoked_at')->exists()) {
            $response->headers->set('X-New-Access-Token', $newPair->accessToken);
            $response->headers->set('X-New-Refresh-Token', $newPair->refreshToken);
        }

        return $response;
    }

    private function deny(Request $request, bool $api): Response
    {
        if ($api) {
            return response()->json(ApiError::payload(401), 401);
        }

        $this->tokens->forgetCookies();

        return $request->expectsJson()
            ? response()->json(ApiError::payload(401), 401)
            : redirect()->guest(route('login'));
    }
}
