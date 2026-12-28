<?php

namespace App\Support\Audit;

/** Datos de la petición que se copian a cada registro de auditoría. Se registra como `scoped`. */
class AuditContext
{
    public ?string $sessionId = null;

    public ?string $ipAddress = null;

    public ?string $requestId = null;
}
