<?php

use App\Http\Controllers\DashboardAuditoriaPdfController;
use App\Http\Controllers\SurveyAdjuntoController;
use App\Http\Controllers\SurveyRegistroPdfController;
use App\Http\Controllers\SurveyZipDescargaController;
use App\Livewire\Coordinador\SurveyAuditoria\DashboardAuditoria;
use App\Livewire\Coordinador\SurveyAuditoria\SurveyRegistroShow;
use App\Livewire\Coordinador\SurveyAuditoria\SurveyRegistrosIndex;
use App\Livewire\Coordinador\SurveyAuditoria\TecnicosContratistas;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'permission:ordenes.ver', 'modulo:survey-auditoria'])
    ->prefix('operaciones/auditoria-suspensiones')
    ->name('operaciones.survey-auditoria.')
    ->group(function () {
        Route::get('/', SurveyRegistrosIndex::class)->name('index');
        Route::get('dashboard', DashboardAuditoria::class)->name('dashboard');
        Route::get('dashboard/pdf', DashboardAuditoriaPdfController::class)->name('dashboard.pdf');
        Route::get('tecnicos', TecnicosContratistas::class)->middleware('permission:contratistas.asignar')->name('tecnicos');
        Route::get('adjuntos/{adjunto}', [SurveyAdjuntoController::class, 'show'])->name('adjuntos.show');
        Route::get('zip-descarga', SurveyZipDescargaController::class)->middleware('signed')->name('zip-descarga');
        Route::get('{registro}/pdf', SurveyRegistroPdfController::class)->name('pdf');
        Route::get('{registro}', SurveyRegistroShow::class)->name('show');
    });
