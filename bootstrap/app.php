<?php

use App\Http\Middleware\EnsureRequestId;
use App\Http\Middleware\JwtAuthenticate;
use App\Http\Middleware\SecurityHeaders;
use App\Support\Security\SecurityLogger;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append([EnsureRequestId::class, SecurityHeaders::class]);
        $middleware->alias(['jwt' => JwtAuthenticate::class, 'permission' => PermissionMiddleware::class]);

        // Autenticar antes de throttle y de buscar el modelo de la ruta: así el límite de la
        // API cuenta por usuario y un visitante no distingue si un registro existe.
        $middleware->prependToPriorityList(before: ThrottleRequests::class, prepend: JwtAuthenticate::class);
        // El permiso se comprueba antes de buscar el registro: sin permiso es 403, exista o no.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: PermissionMiddleware::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());

        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            SecurityLogger::log('rate_limited', $request, ['path' => $request->path()]);

            return null; // sigue el render normal (429)
        });

        // La sesión HTTP (CSRF) caduca antes que el refresh token: no perder el formulario.
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            if ($response->getStatusCode() === 419 && ! $request->expectsJson()) {
                return back()
                    ->withInput($request->except(['_token', 'password', 'password_confirmation', 'current_password']))
                    ->with('status', 'La página había caducado. Revisa los datos y vuelve a enviarlos.');
            }

            // Los mensajes del framework para estos estados vienen en inglés.
            $message = match ($response->getStatusCode()) {
                401 => 'No autenticado.',
                403 => 'No tienes permiso para realizar esta acción.',
                404 => 'No encontrado.',
                405 => 'Método no permitido.',
                429 => 'Demasiados intentos. Espera un momento.',
                500 => config('app.debug') ? null : 'Ocurrió un error.',
                503 => 'Servicio no disponible.',
                default => null,
            };

            if ($message !== null && $response instanceof JsonResponse) {
                $response->setData(['message' => $message]);
            }

            return $response;
        });
    })->create();
