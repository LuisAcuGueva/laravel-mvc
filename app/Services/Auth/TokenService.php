<?php

namespace App\Services\Auth;

use App\Exceptions\RefreshRejected;
use App\Models\AuthSession;
use App\Models\RefreshToken;
use App\Models\User;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use UnexpectedValueException;

class TokenService
{
    private const ALGORITHM = 'HS256';

    private string $secret;

    public function __construct()
    {
        $this->secret = (string) config('jwt.secret');

        if (strlen($this->secret) < 32) {
            throw new RuntimeException('JWT_SECRET falta o mide menos de 32 bytes. Genéralo con: openssl rand -base64 48');
        }
    }

    public function startSession(User $user, Request $request): TokenPair
    {
        return DB::transaction(function () use ($user, $request): TokenPair {
            $absolute = now()->addSeconds(config('jwt.absolute_ttl'));

            $session = AuthSession::create([
                'user_id' => $user->id,
                'ip_address' => $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 497),
                'last_used_at' => now(),
                'expires_at' => now()->addSeconds(config('jwt.refresh_ttl'))->min($absolute),
                'absolute_expires_at' => $absolute,
            ]);

            return $this->issuePair($user, $session);
        });
    }

    /**
     * Cambia un refresh token por un par nuevo. Cada refresh token sirve una sola vez.
     *
     * @throws RefreshRejected
     */
    public function rotate(string $plainToken, Request $request): TokenPair
    {
        $hash = hash('sha256', $plainToken);

        return Cache::lock("jwt:rotate:{$hash}", 10)->block(5, function () use ($hash, $request): TokenPair {
            $stored = RefreshToken::with('session.user')->where('token_hash', $hash)->first();

            if ($stored === null) {
                throw new RefreshRejected('not_found');
            }

            $session = $stored->session;

            if (! $session->isActive() || $stored->expires_at->isPast()) {
                throw new RefreshRejected('session_inactive');
            }

            if ($session->user->status !== User::STATUS_ACTIVE) {
                throw new RefreshRejected('user_inactive');
            }

            if ($stored->used_at !== null) {
                return $this->resolveUsedToken($stored, $hash);
            }

            $pair = DB::transaction(function () use ($stored, $session, $request): TokenPair {
                // Marcado condicional: aunque el lock de caché fallara, solo una petición gana.
                $claimed = RefreshToken::whereKey($stored->id)->whereNull('used_at')->update(['used_at' => now()]);

                if ($claimed !== 1) {
                    throw new RefreshRejected('concurrent_use');
                }

                $session->update([
                    'ip_address' => $request->ip(),
                    'user_agent' => Str::limit((string) $request->userAgent(), 497),
                    'last_used_at' => now(),
                    'expires_at' => now()->addSeconds(config('jwt.refresh_ttl'))->min($session->absolute_expires_at),
                ]);

                return $this->issuePair($session->user, $session);
            });

            // Después del commit y cifrado: la caché vive en la base de datos.
            Cache::put("jwt:rotated:{$hash}", Crypt::encrypt((array) $pair), config('jwt.grace_seconds'));

            return $pair;
        });
    }

    /** @return array<string, mixed> */
    public function decode(string $accessToken): array
    {
        JWT::$timestamp = now()->getTimestamp();

        $claims = (array) JWT::decode($accessToken, new Key($this->secret, self::ALGORITHM));

        // firebase/php-jwt no comprueba iss ni aud por su cuenta.
        if (($claims['iss'] ?? null) !== config('jwt.issuer') || ($claims['aud'] ?? null) !== config('jwt.audience')) {
            throw new UnexpectedValueException('iss o aud no válidos.');
        }

        return $claims;
    }

    public function revokeSession(AuthSession $session, string $reason): void
    {
        AuthSession::whereKey($session->id)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'revoked_reason' => $reason]);
    }

    public function revokeAllSessions(User $user, string $reason, ?string $exceptId = null): int
    {
        return AuthSession::where('user_id', $user->id)
            ->whereNull('revoked_at')
            ->when($exceptId, fn ($query) => $query->whereKeyNot($exceptId))
            ->update(['revoked_at' => now(), 'revoked_reason' => $reason]);
    }

    public function queueCookies(TokenPair $pair): void
    {
        $refreshMinutes = max(1, (int) ceil(($pair->refreshExpiresAt - now()->getTimestamp()) / 60));
        $accessMinutes = max(1, (int) ceil(config('jwt.access_ttl') / 60));

        Cookie::queue($this->cookie('access_token', $pair->accessToken, $accessMinutes));
        Cookie::queue($this->cookie('refresh_token', $pair->refreshToken, $refreshMinutes));
    }

    public function forgetCookies(): void
    {
        Cookie::queue($this->cookie('access_token', '', -2628000));
        Cookie::queue($this->cookie('refresh_token', '', -2628000));
    }

    /** `__Host-` obliga al navegador a exigir Secure, Path=/ y ningún Domain. */
    public function cookieName(string $name): string
    {
        return $this->secureCookies() ? "__Host-{$name}" : $name;
    }

    private function cookie(string $name, string $value, int $minutes): \Symfony\Component\HttpFoundation\Cookie
    {
        return cookie($this->cookieName($name), $value, $minutes, '/', null, $this->secureCookies(), true, false, 'lax');
    }

    private function secureCookies(): bool
    {
        return (bool) (config('session.secure') ?? app()->isProduction());
    }

    private function resolveUsedToken(RefreshToken $stored, string $hash): TokenPair
    {
        if ($stored->used_at->copy()->addSeconds(config('jwt.grace_seconds'))->isFuture()) {
            $cached = Cache::get("jwt:rotated:{$hash}");

            if ($cached !== null) {
                return new TokenPair(...Crypt::decrypt($cached));
            }

            throw new RefreshRejected('grace_pair_missing');
        }

        // Un token ya usado reaparece fuera del margen: posible robo. Cae la sesión entera.
        // Va fuera de cualquier transacción para que la excepción no revierta la revocación.
        $this->revokeSession($stored->session, 'refresh_reuse');

        throw new RefreshRejected('reuse_detected');
    }

    private function issuePair(User $user, AuthSession $session): TokenPair
    {
        $now = now()->getTimestamp();
        $refreshToken = bin2hex(random_bytes(32));

        RefreshToken::create([
            'auth_session_id' => $session->id,
            'token_hash' => hash('sha256', $refreshToken),
            'expires_at' => $session->expires_at,
        ]);

        // Sin email, nombre ni permisos: el JWT solo identifica; se autoriza contra la BD.
        $accessToken = JWT::encode([
            'iss' => config('jwt.issuer'),
            'aud' => config('jwt.audience'),
            'iat' => $now,
            'nbf' => $now,
            'exp' => $now + config('jwt.access_ttl'),
            'sub' => (string) $user->id,
            'sid' => $session->id,
            'tv' => (int) $user->token_version,
            'jti' => (string) Str::uuid(),
        ], $this->secret, self::ALGORITHM);

        return new TokenPair($accessToken, $refreshToken, $session->id, $session->expires_at->getTimestamp());
    }
}
