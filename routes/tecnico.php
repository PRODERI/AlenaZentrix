<?php

use App\Http\Controllers\AvisoSuscripcionController;
use App\Http\Controllers\OrdenReferenciaController;
use App\Http\Controllers\Tecnico\VisitasSinSenalController;
use App\Livewire\Auditor\AuditoriaRevisar;
use App\Livewire\Tecnico\MisOrdenesIndex;
use App\Livewire\Tecnico\OrdenShow;
use App\Livewire\Tecnico\ReporteCreate;
use App\Livewire\Tecnico\ReporteEdit;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'permission:mis-ordenes.ver'])
    ->prefix('tecnico')
    ->name('tecnico.')
    ->group(function () {
        Route::get('mis-ordenes', MisOrdenesIndex::class)->middleware('preoperacional')->name('mis-ordenes');
        Route::post('avisos', [AvisoSuscripcionController::class, 'guardar'])->name('avisos.guardar');
        Route::delete('avisos', [AvisoSuscripcionController::class, 'quitar'])->name('avisos.quitar');
        Route::get('mis-ordenes/{auditoria}/auditar', AuditoriaRevisar::class)->middleware('preoperacional')->name('mis-ordenes.auditar');
        Route::get('ordenes/{orden}', OrdenShow::class)->middleware('preoperacional')->name('ordenes.show');
        Route::get('ordenes/{orden}/referencia/fachada', [OrdenReferenciaController::class, 'fachada'])->name('ordenes.referencia.fachada');
        Route::get('ordenes/{orden}/referencia/mapa', [OrdenReferenciaController::class, 'mapa'])->name('ordenes.referencia.mapa');
        Route::get('ordenes/{orden}/reportar', ReporteCreate::class)->middleware('preoperacional')->name('ordenes.reportar');
        Route::get('ordenes/{orden}/reporte/editar', ReporteEdit::class)->middleware('preoperacional')->name('ordenes.reporte.editar');

        // Modo sin señal de la Visita de Calidad — Suspensiones.
        Route::middleware('permission:mis-ordenes.reportar')
            ->prefix('sin-senal')
            ->name('sin-senal.')
            ->controller(VisitasSinSenalController::class)
            ->group(function () {
                // Solo la página se bloquea sin preoperacional: subir fotos y reportes ya llenados sin señal sigue abierto para no perder datos.
                Route::get('/', 'pagina')->middleware('preoperacional')->name('pagina');
                Route::get('sesion', 'sesion')->name('sesion');
                Route::get('visitas', 'visitas')->name('visitas');
                Route::post('visitas/{orden}/fotos', 'subirFoto')->middleware('throttle:120,1')->name('fotos');
                Route::post('visitas/{orden}/reporte', 'enviar')->middleware('throttle:30,1')->name('enviar');
            });
    });
