<?php

use App\Livewire\Coordinador\SurveyAuditoria\SurveyRegistrosIndex;
use App\Models\SurveyRegistro;
use App\Models\User;
use Database\Seeders\PermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

test('la tabla muestra el técnico sin guion bajo y con mayúscula inicial', function () {
    $this->seed(PermissionsSeeder::class);

    $usuario = User::factory()->create();
    $usuario->assignRole('Administrador');

    $registro = SurveyRegistro::factory()->create([
        'company_id' => $usuario->company_id,
        'tecnico' => 'edgar_carmona',
    ]);

    Livewire::actingAs($usuario)->test(SurveyRegistrosIndex::class)
        ->assertTableColumnFormattedStateSet('tecnico', 'Edgar Carmona', $registro);

    expect($registro->fresh()->tecnico)->toBe('edgar_carmona');
});
