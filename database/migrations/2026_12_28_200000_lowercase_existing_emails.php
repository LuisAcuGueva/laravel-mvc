<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Los correos se guardan en minúsculas (ver los modelos). Esto iguala los ya existentes.
 * Si dos solo difieren en mayúsculas, el índice único hace fallar la migración: hay que decidir cuál queda.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['users', 'clients'] as $table) {
            DB::table($table)->update(['email' => DB::raw('lower(email)')]);
        }
    }

    public function down(): void
    {
        // Las mayúsculas originales no se pueden recuperar.
    }
};
