<?php

namespace App\Http\Middleware;

use App\Support\Audit\AuditContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class EnsureRequestId
{
    public function handle(Request $request, Closure $next): Response
    {
        $id = (string) $request->header('X-Request-Id');

        // \z y no $: `$` aceptaría un salto de línea final.
        if (! preg_match('/\A[A-Za-z0-9-]{8,64}\z/', $id)) {
            $id = (string) Str::uuid();
            $request->headers->set('X-Request-Id', $id);
        }

        Log::withContext(['request_id' => $id]);

        $context = app(AuditContext::class);
        $context->requestId = $id;
        $context->ipAddress = $request->ip();

        $response = $next($request);
        $response->headers->set('X-Request-Id', $id);

        return $response;
    }
}
