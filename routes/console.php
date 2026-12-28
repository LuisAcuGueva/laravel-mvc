<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// En el servidor hace falta ejecutar `php artisan schedule:run` cada minuto.
Schedule::command('auth:prune')->daily();
// --force: en producción el comando pide confirmación. Retención en config/activitylog.php (365 días).
Schedule::command('activitylog:clean --force')->daily();
