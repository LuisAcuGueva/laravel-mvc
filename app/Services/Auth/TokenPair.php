<?php

namespace App\Services\Auth;

final readonly class TokenPair
{
    public function __construct(
        public string $accessToken,
        public string $refreshToken,
        public string $sessionId,
        public int $refreshExpiresAt,
    ) {}

    /** @return array<string, mixed> Cuerpo de las respuestas de la API que entregan tokens. */
    public function toArray(): array
    {
        return [
            'access_token' => $this->accessToken,
            'refresh_token' => $this->refreshToken,
            'token_type' => 'Bearer',
            'expires_in' => config('jwt.access_ttl'),
        ];
    }
}
