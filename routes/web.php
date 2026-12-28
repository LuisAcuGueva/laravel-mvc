<?php

use App\Http\Controllers\AuditController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\PasswordController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/clients');

Route::get('/login', [AuthController::class, 'create'])->name('login');
Route::post('/login', [AuthController::class, 'store'])->middleware('throttle:login')->name('login.store');

Route::middleware('jwt')->group(function () {
    Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');

    // Cuenta propia: solo exige sesión.
    Route::get('/account/password', [PasswordController::class, 'edit'])->name('account.password.edit');
    Route::put('/account/password', [PasswordController::class, 'update'])->middleware('throttle:password')->name('account.password.update');
    Route::get('/account/devices', [DeviceController::class, 'index'])->name('account.devices.index');
    Route::delete('/account/devices', [DeviceController::class, 'destroyOthers'])->name('account.devices.destroy-others');
    Route::delete('/account/devices/{session}', [DeviceController::class, 'destroy'])->whereUuid('session')->name('account.devices.destroy');
    Route::resource('clients', ClientController::class)
        ->middlewareFor(['index', 'show'], 'permission:clients.view')
        ->middlewareFor(['create', 'store'], 'permission:clients.create')
        ->middlewareFor(['edit', 'update'], 'permission:clients.update')
        ->middlewareFor('destroy', 'permission:clients.delete');

    Route::middleware('permission:audit.view')->group(function () {
        Route::get('/audit', [AuditController::class, 'index'])->name('audit.index');
        Route::get('/audit/{activity}', [AuditController::class, 'show'])->whereNumber('activity')->name('audit.show');
    });
});
