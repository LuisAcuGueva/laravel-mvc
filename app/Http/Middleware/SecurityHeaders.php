<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = $response->headers;

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $headers->set('Cross-Origin-Resource-Policy', 'same-origin');
        $headers->set('X-Permitted-Cross-Domain-Policies', 'none');

        // La página de error de depuración de Laravel usa estilos y scripts en línea.
        $isDebugErrorPage = app()->isLocal() && config('app.debug') && $response->isServerError();

        if (! $isDebugErrorPage) {
            $headers->set('Content-Security-Policy', config('security.csp'));
        }

        if ($request->isSecure() && app()->isProduction()) {
            $headers->set('Strict-Transport-Security', config('security.hsts'));
        }

        // La añade PHP, no Symfony: $headers->remove() no la quita.
        header_remove('X-Powered-By');

        return $response;
    }
}
