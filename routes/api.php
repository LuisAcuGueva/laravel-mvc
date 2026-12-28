<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ClientController;
use App\Http\Controllers\Api\V1\DeviceController;
use App\Http\Controllers\Api\V1\PasswordController;
use Illuminate\Support\Facades\Route;

// Contrato en docs/api. Un cambio incompatible va en /api/v2: las apps instaladas no se actualizan a la vez.
Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login')->name('auth.login');

    // jwt:api lee los tokens de cabeceras e ignora las cookies: sin cookies no hay CSRF.
    Route::middleware(['jwt:api', 'throttle:api'])->group(function () {
        Route::get('/auth/me', [AuthController::class, 'me'])->name('auth.me');
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('auth.logout');

        // Cuenta propia: solo exige sesión.
        Route::put('/account/password', [PasswordController::class, 'update'])->middleware('throttle:password')->name('account.password.update');
        Route::get('/account/devices', [DeviceController::class, 'index'])->name('account.devices.index');
        Route::delete('/account/devices', [DeviceController::class, 'destroyOthers'])->name('account.devices.destroy-others');
        Route::delete('/account/devices/{session}', [DeviceController::class, 'destroy'])->whereUuid('session')->name('account.devices.destroy');

        Route::apiResource('clients', ClientController::class)
            ->middlewareFor(['index', 'show'], 'permission:clients.view')
            ->middlewareFor('store', 'permission:clients.create')
            ->middlewareFor('update', 'permission:clients.update')
            ->middlewareFor('destroy', 'permission:clients.delete');
    });
});
