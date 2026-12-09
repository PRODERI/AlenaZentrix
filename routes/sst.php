<?php

use App\Http\Controllers\Sst\PreoperacionalFotoController;
use App\Livewire\Sst\PreoperacionalesIndex;
use App\Livewire\Sst\PreoperacionalMotoForm;
use App\Livewire\Sst\PreoperacionalShow;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'modulo:sst-preoperacional'])
    ->prefix('sst')
    ->name('sst.')
    ->group(function () {
        Route::middleware('permission:sst.preoperacional')->group(function () {
            Route::get('preoperacional', PreoperacionalMotoForm::class)->name('preoperacional.inicio');
            Route::get('preoperacional/cierre', PreoperacionalMotoForm::class)->defaults('tipo', 'cierre')->name('preoperacional.cierre');
        });

        Route::middleware('permission:sst.ver')->group(function () {
            Route::get('preoperacionales', PreoperacionalesIndex::class)->name('preoperacionales.index');
            Route::get('preoperacionales/{preoperacional}', PreoperacionalShow::class)->name('preoperacionales.show');
            Route::get('preoperacionales/{preoperacional}/fotos/{indice}', PreoperacionalFotoController::class)
                ->middleware('signed')
                ->whereNumber('indice')
                ->name('preoperacionales.foto');
        });
    });
