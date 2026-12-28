<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Solo columnas con valor por defecto: laravel-clean comparte esta tabla.
        Schema::table('users', function (Blueprint $table) {
            $table->string('status', 20)->default('active');
            $table->unsignedInteger('token_version')->default(1);
            $table->timestamp('last_login_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['status', 'token_version', 'last_login_at']);
        });
    }
};
