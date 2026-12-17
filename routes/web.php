<?php

use App\Http\Controllers\AjusteStockController;
use App\Http\Controllers\AlmacenController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\CuentaController;
use App\Http\Controllers\EstadoController;
use App\Http\Controllers\RegistroController;
use App\Http\Controllers\TrasladoController;
use Illuminate\Support\Facades\Route;

// Ingreso: solo para quienes no han iniciado sesión.
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
});

// Todo el sistema de inventarios requiere sesión iniciada.
Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    // Solo ADMIN.
    Route::middleware('rol:ADMIN')->group(function () {
        Route::get('/', [EstadoController::class, 'index'])->name('estado');
        Route::get('/estado', [EstadoController::class, 'json'])->name('estado.json');

        Route::get('/cuentas', [CuentaController::class, 'index'])->name('cuentas.index');
        Route::get('/cuentas/{cuenta}', [CuentaController::class, 'show'])->whereNumber('cuenta')->name('cuentas.show');

        Route::get('/registros', [RegistroController::class, 'index'])->name('registros.index');
        Route::get('/registros/{registro}', [RegistroController::class, 'show'])->whereNumber('registro')->name('registros.show');
    });

    // ADMIN y ALMACEN.
    Route::middleware('rol:ADMIN,ALMACEN')->group(function () {
        Route::get('/almacen/nuevo', [AlmacenController::class, 'create'])->name('almacen.create');
        Route::get('/almacen/productos', [AlmacenController::class, 'buscar'])->name('almacen.buscar');
        Route::post('/almacen', [AlmacenController::class, 'store'])->name('almacen.store');

        Route::get('/ajuste-stock', [AjusteStockController::class, 'index'])->name('ajuste.index');
        Route::get('/ajuste-stock/productos', [AjusteStockController::class, 'productos'])->name('ajuste.productos');
        Route::post('/ajuste-stock', [AjusteStockController::class, 'store'])->name('ajuste.store');

        Route::get('/traslados/nuevo', [TrasladoController::class, 'create'])->name('traslados.create');
        Route::get('/traslados/productos', [TrasladoController::class, 'productos'])->name('traslados.productos');
        Route::post('/traslados', [TrasladoController::class, 'store'])->name('traslados.store');
    });
});
