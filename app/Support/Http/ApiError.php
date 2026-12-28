<?php

namespace App\Support\Http;

use App\Support\Audit\AuditContext;
use Illuminate\Support\Str;

/** La forma única de los errores JSON: mensaje, request_id y, en 422, los errores por campo. */
final class ApiError
{
    private const MESSAGES = [
        401 => 'No autenticado.',
        403 => 'No tienes permiso para realizar esta acción.',
        404 => 'No encontrado.',
        405 => 'Método no permitido.',
        429 => 'Demasiados intentos. Espera un momento.',
        500 => 'Ocurrió un error.',
        503 => 'Servicio no disponible.',
    ];

    /**
     * Solo se conservan `message` y `errors`: nada de clases, rutas ni trazas.
     *
     * @param  array<string, mixed>  $data  Lo que el framework iba a responder.
     * @return array<string, mixed>
     */
    public static function payload(int $status, array $data = []): array
    {
        $message = self::MESSAGES[$status]
            ?? ($status === 422 ? ($data['message'] ?? null) : null)
            ?? ($status >= 500 ? self::MESSAGES[500] : 'No se pudo completar la solicitud.');

        return [
            'message' => $message,
            'request_id' => app(AuditContext::class)->requestId ?? (string) Str::uuid(),
            ...($status === 422 && isset($data['errors']) ? ['errors' => $data['errors']] : []),
        ];
    }
}
