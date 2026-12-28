<?php

/*
 * Roles y permisos de la aplicación. Esta es la fuente de verdad: después de editarla, ejecuta
 * `php artisan db:seed --class=RolesAndPermissionsSeeder`.
 *
 * La matriz es PROVISIONAL (mínimo privilegio) hasta revisar las reglas del sistema actual,
 * que hoy valida por id de usuario dentro del código.
 */
return [
    'permissions' => ['clients.view', 'clients.create', 'clients.update', 'clients.delete', 'audit.view'],

    // '*' = todos los permisos.
    'roles' => [
        'admin' => '*',
        'gerencia' => '*',
        'jefatura' => ['clients.view', 'clients.create', 'clients.update'],
        'asesor' => ['clients.view', 'clients.create', 'clients.update'],
        'vendedor' => ['clients.view', 'clients.create', 'clients.update'],
        'contabilidad' => ['clients.view'],
        'auditor' => ['clients.view', 'audit.view'],
    ],
];
