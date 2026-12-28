<?php

namespace App\Support\Audit;

use App\Models\Activity;

/** Textos en español para las pantallas de auditoría. */
class AuditLabels
{
    private const EVENTS = [
        'created' => 'Creación',
        'updated' => 'Modificación',
        'deleted' => 'Eliminación',
        'login' => 'Ingreso',
        'logout' => 'Salida',
        'roles_updated' => 'Cambio de roles',
        'password_changed' => 'Cambio de contraseña',
        'sessions_revoked' => 'Cierre de sesiones',
    ];

    private const SUBJECTS = ['client' => 'Cliente', 'user' => 'Usuario'];

    public static function event(?string $event): string
    {
        return self::EVENTS[$event] ?? ($event ?? '—');
    }

    public static function subjectType(string $type): string
    {
        return self::SUBJECTS[$type] ?? $type;
    }

    public static function subject(Activity $activity): string
    {
        return $activity->subject_type === null
            ? '—'
            : self::subjectType($activity->subject_type)." #{$activity->subject_id}";
    }

    public static function value(mixed $value): string
    {
        return match (true) {
            $value === null || $value === [] => '—',
            is_bool($value) => $value ? 'Sí' : 'No',
            is_array($value) => array_is_list($value) ? implode(', ', array_map(self::value(...), $value)) : json_encode($value, JSON_UNESCAPED_UNICODE),
            default => (string) $value,
        };
    }
}
