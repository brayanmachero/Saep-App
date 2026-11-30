<?php

use Illuminate\Support\Facades\Route;
use App\Modules\Comercial\Http\Controllers\CotizacionController;
use App\Modules\Comercial\Http\Controllers\ClienteController;
use App\Modules\Comercial\Http\Controllers\CentroCostoController;
use App\Modules\Comercial\Http\Controllers\ParametroController;
use App\Modules\Comercial\Http\Controllers\ReporteController;
use App\Modules\Comercial\Http\Controllers\TarifaApiController;

Route::prefix('comercial/api')
    ->name('comercial.api.')
    ->middleware('throttle:'.config('comercial.api.throttle', '60,1'))
    ->withoutMiddleware([
        \Illuminate\Cookie\Middleware\EncryptCookies::class,
        \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
        \Illuminate\Session\Middleware\StartSession::class,
        \Illuminate\View\Middleware\ShareErrorsFromSession::class,
        \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class,
    ])
    ->group(function () {
        Route::get('clientes', [TarifaApiController::class, 'clientes'])->name('clientes');
        Route::get('sabana-tarifas', [TarifaApiController::class, 'sabana'])->name('sabana');
        Route::get('tarifas-cotizadas', [TarifaApiController::class, 'tarifasCotizadas'])->name('tarifas-cotizadas');
    });

Route::middleware(['auth', 'consentimiento', 'force.password', 'modulo:comercial'])
    ->prefix('comercial')
    ->name('comercial.')
    ->group(function () {
    Route::get('tarifas', [\App\Modules\Comercial\Http\Controllers\SabanaTarifasController::class, 'index'])->name('tarifas.index');
    Route::get('tarifas/exportar', [\App\Modules\Comercial\Http\Controllers\SabanaTarifasController::class, 'export'])->name('tarifas.export');
    Route::get('tarifas/create', [\App\Modules\Comercial\Http\Controllers\SabanaTarifasController::class, 'create'])->middleware('modulo:comercial,puede_crear')->name('tarifas.create');
    Route::post('tarifas', [\App\Modules\Comercial\Http\Controllers\SabanaTarifasController::class, 'store'])->middleware('modulo:comercial,puede_crear')->name('tarifas.store');
    Route::get('tarifas/comparar', [\App\Modules\Comercial\Http\Controllers\SabanaTarifasController::class, 'comparar'])->name('tarifas.comparar');
    Route::get('tarifas/validacion', [\App\Modules\Comercial\Http\Controllers\SabanaTarifasController::class, 'validacion'])->middleware('modulo:comercial,puede_editar')->name('tarifas.validacion');
    Route::get('tarifas/{tarifa}/archivo', [\App\Modules\Comercial\Http\Controllers\SabanaTarifasController::class, 'archivo'])->name('tarifas.archivo');
    Route::get('tarifas/{tarifa}', [\App\Modules\Comercial\Http\Controllers\SabanaTarifasController::class, 'show'])->name('tarifas.show');
    Route::patch('tarifas/{tarifa}/revision', [\App\Modules\Comercial\Http\Controllers\SabanaTarifasController::class, 'revisar'])->middleware(['modulo:comercial,puede_editar', 'permission:puede_aprobar'])->name('tarifas.revisar');
    // Cotizaciones
    Route::get('cotizaciones', [CotizacionController::class, 'index'])->name('cotizaciones.index');
    Route::get('cotizaciones/create', [CotizacionController::class, 'create'])->middleware('modulo:comercial,puede_crear')->name('cotizaciones.create');
    Route::post('cotizaciones', [CotizacionController::class, 'store'])->middleware('modulo:comercial,puede_crear')->name('cotizaciones.store');
    Route::post('cotizaciones/previsualizar', [CotizacionController::class, 'previsualizar'])->name('cotizaciones.preview');
    Route::post('cotizaciones/{cotizacion}/duplicar', [CotizacionController::class, 'duplicar'])->middleware('modulo:comercial,puede_crear')->name('cotizaciones.duplicar');
    Route::post('cotizaciones/{cotizacion}/reajustar-ipc', [CotizacionController::class, 'reajustarIpc'])->middleware('modulo:comercial,puede_crear')->name('cotizaciones.reajustar-ipc');
    Route::get('cotizaciones/{cotizacion}', [CotizacionController::class, 'show'])->name('cotizaciones.show');
    Route::get('cotizaciones/{cotizacion}/edit', [CotizacionController::class, 'edit'])->middleware('modulo:comercial,puede_editar')->name('cotizaciones.edit');
    Route::match(['put', 'patch'], 'cotizaciones/{cotizacion}', [CotizacionController::class, 'update'])->middleware('modulo:comercial,puede_editar')->name('cotizaciones.update');
    Route::delete('cotizaciones/{cotizacion}', [CotizacionController::class, 'destroy'])->middleware(['modulo:comercial,puede_eliminar', 'role:SUPER_ADMIN,ADMIN,ADMINISTRADOR'])->name('cotizaciones.destroy');
    Route::patch('cotizaciones/{cotizacion}/aprobar', [CotizacionController::class, 'aprobar'])->middleware('permission:puede_aprobar')->name('cotizaciones.aprobar');
    Route::patch('cotizaciones/{cotizacion}/hacer-vigente', [CotizacionController::class, 'hacerVigente'])->middleware('permission:puede_aprobar')->name('cotizaciones.hacer-vigente');
    Route::patch('cotizaciones/{cotizacion}/rechazar', [CotizacionController::class, 'rechazar'])->middleware('permission:puede_aprobar')->name('cotizaciones.rechazar');
    Route::patch('cotizaciones/{cotizacion}/cancelar', [CotizacionController::class, 'cancelar'])->middleware('permission:puede_aprobar')->name('cotizaciones.cancelar');
    Route::get('cotizaciones/{cotizacion}/historico', [CotizacionController::class, 'historico'])->name('cotizaciones.historico');
    Route::post('cotizaciones/{cotizacion}/enviar-email', [CotizacionController::class, 'enviarEmail'])->middleware('modulo:comercial,puede_editar')->name('cotizaciones.enviar-email');
    Route::get('cotizaciones/{cotizacion}/pdf', [CotizacionController::class, 'generatePdf'])->name('cotizaciones.pdf');

    // Clientes
    Route::get('clientes', [ClienteController::class, 'index'])->name('clientes.index');
    Route::get('clientes/create', [ClienteController::class, 'create'])->middleware('modulo:comercial,puede_crear')->name('clientes.create');
    Route::get('clientes/importar/plantilla', [ClienteController::class, 'plantillaImportacion'])->middleware('modulo:comercial,puede_crear')->name('clientes.importar.plantilla');
    Route::post('clientes/importar', [ClienteController::class, 'importar'])->middleware('modulo:comercial,puede_crear')->name('clientes.importar');
    Route::post('clientes', [ClienteController::class, 'store'])->middleware('modulo:comercial,puede_crear')->name('clientes.store');
    Route::get('clientes/{cliente}', [ClienteController::class, 'show'])->name('clientes.show');
    Route::get('clientes/{cliente}/edit', [ClienteController::class, 'edit'])->middleware('modulo:comercial,puede_editar')->name('clientes.edit');
    Route::match(['put', 'patch'], 'clientes/{cliente}', [ClienteController::class, 'update'])->middleware('modulo:comercial,puede_editar')->name('clientes.update');
    Route::delete('clientes/{cliente}', [ClienteController::class, 'destroy'])->middleware('modulo:comercial,puede_eliminar')->name('clientes.destroy');

    // Centros de Costo
    Route::get('centros-costo', [CentroCostoController::class, 'index'])->name('centros-costo.index');
    Route::get('centros-costo/create', [CentroCostoController::class, 'create'])->middleware('modulo:comercial,puede_crear')->name('centros-costo.create');
    Route::get('centros-costo/importar/plantilla', [CentroCostoController::class, 'plantillaImportacion'])->middleware('modulo:comercial,puede_crear')->name('centros-costo.importar.plantilla');
    Route::post('centros-costo/importar', [CentroCostoController::class, 'importar'])->middleware('modulo:comercial,puede_crear')->name('centros-costo.importar');
    Route::post('centros-costo', [CentroCostoController::class, 'store'])->middleware('modulo:comercial,puede_crear')->name('centros-costo.store');
    Route::get('centros-costo/{centroCosto}', [CentroCostoController::class, 'show'])->name('centros-costo.show');
    Route::get('centros-costo/{centroCosto}/edit', [CentroCostoController::class, 'edit'])->middleware('modulo:comercial,puede_editar')->name('centros-costo.edit');
    Route::match(['put', 'patch'], 'centros-costo/{centroCosto}', [CentroCostoController::class, 'update'])->middleware('modulo:comercial,puede_editar')->name('centros-costo.update');
    Route::delete('centros-costo/{centroCosto}', [CentroCostoController::class, 'destroy'])->middleware('modulo:comercial,puede_eliminar')->name('centros-costo.destroy');

    // ParÃ¡metros (Mantenedor)
    Route::get('mantenedor/parametros', [ParametroController::class, 'index'])->name('parametros.index');
    Route::patch('mantenedor/parametros', [ParametroController::class, 'update'])->middleware('modulo:comercial,puede_editar')->name('parametros.update');
    Route::post('mantenedor/parametros/batch-update', [ParametroController::class, 'batchUpdate'])->middleware('modulo:comercial,puede_editar')->name('parametros.batch-update');
    Route::post('mantenedor/parametros/actualizar-gobierno', [ParametroController::class, 'actualizarGobierno'])->middleware('modulo:comercial,puede_editar')->name('parametros.actualizar-gobierno');

    // Reportes
    Route::get('reportes/cotizaciones', [ReporteController::class, 'cotizaciones'])->name('reportes.cotizaciones');
    Route::get('reportes/clientes', [ReporteController::class, 'clientes'])->name('reportes.clientes');
    Route::post('reportes/export-excel', [ReporteController::class, 'exportExcel'])->name('reportes.exportExcel');
});
