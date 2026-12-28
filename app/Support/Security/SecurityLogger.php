<?php

namespace App\Support\Security;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

final class SecurityLogger
{
    private const FORBIDDEN = ['password', 'current_password', 'password_confirmation', 'token', 'access_token', 'refresh_token', 'authorization', 'x-refresh-token', 'cookie', '_token'];

    /** @param array<string, scalar|null> $context */
    public static function log(string $event, Request $request, array $context = []): void
    {
        $data = array_diff_key($context, array_flip(self::FORBIDDEN)) + [
            'request_id' => $request->header('X-Request-Id'),
            'ip' => $request->ip(),
            'user_id' => $request->user()?->getAuthIdentifier(),
            'user_agent' => $request->userAgent(),
        ];

        Log::channel('security')->info($event, array_map(self::clean(...), $data));
    }

    public static function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return Str::substr($local, 0, 2).'***@'.$domain;
    }

    private static function clean(mixed $value): mixed
    {
        return is_string($value) ? Str::limit((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value), 200) : $value;
    }
}
