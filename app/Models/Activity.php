<?php

namespace App\Models;

use App\Support\Audit\AuditContext;
use LogicException;
use Spatie\Activitylog\Models\Activity as SpatieActivity;

class Activity extends SpatieActivity
{
    protected static function booted(): void
    {
        static::creating(function (Activity $activity): void {
            $context = app(AuditContext::class);
            $activity->session_id ??= $context->sessionId;
            $activity->ip_address ??= $context->ipAddress;
            $activity->request_id ??= $context->requestId;
        });

        static::updating(fn () => throw new LogicException('El registro de auditoría no se puede modificar.'));
        static::deleting(fn () => throw new LogicException('El registro de auditoría no se puede eliminar.'));
    }
}
