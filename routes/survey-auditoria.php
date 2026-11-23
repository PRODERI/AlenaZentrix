<?php

use App\Http\Controllers\DashboardAuditoriaPdfController;
use App\Http\Controllers\SurveyAdjuntoController;
use App\Livewire\Coordinador\SurveyAuditoria\DashboardAuditoria;
use App\Livewire\Coordinador\SurveyAuditoria\SurveyRegistroShow;
use App\Livewire\Coordinador\SurveyAuditoria\SurveyRegistrosIndex;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'permission:ordenes.ver', 'modulo:survey-auditoria'])
    ->prefix('operaciones/auditoria-suspensiones')
    ->name('operaciones.survey-auditoria.')
    ->group(function () {
        Route::get('/', SurveyRegistrosIndex::class)->name('index');
        Route::get('dashboard', DashboardAuditoria::class)->name('dashboard');
        Route::get('dashboard/pdf', DashboardAuditoriaPdfController::class)->name('dashboard.pdf');
        Route::get('adjuntos/{adjunto}', [SurveyAdjuntoController::class, 'show'])->name('adjuntos.show');
        Route::get('{registro}', SurveyRegistroShow::class)->name('show');
    });
