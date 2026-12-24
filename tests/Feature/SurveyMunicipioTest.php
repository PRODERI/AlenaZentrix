<?php

use App\Livewire\Coordinador\SurveyAuditoria\SurveyRegistrosIndex;
use App\Models\SurveyRegistro;
use App\Models\User;
use Database\Seeders\PermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

uses(RefreshDatabase::class);

test('la lista muestra el municipio del contrato y filtra por él, incluidos los que no cruzan', function () {
    $this->seed(PermissionsSeeder::class);
    $user = User::factory()->create();
    $user->assignRole('Coordinador');
    $this->actingAs($user);

    DB::table('contrato_municipio')->insert(['contrato' => 900001, 'municipio' => 'MUNICIPIO UNO']);
    $conMunicipio = SurveyRegistro::factory()->create(['company_id' => $user->company_id, 'contrato' => '900001']);
    $sinMunicipio = SurveyRegistro::factory()->create(['company_id' => $user->company_id, 'contrato' => '900002']);

    Livewire::test(SurveyRegistrosIndex::class)
        ->assertTableColumnStateSet('municipio', 'MUNICIPIO UNO', $conMunicipio)
        ->assertTableColumnStateSet('municipio', null, $sinMunicipio)
        ->filterTable('municipio', 'MUNICIPIO UNO')
        ->assertCanSeeTableRecords([$conMunicipio])
        ->assertCanNotSeeTableRecords([$sinMunicipio])
        ->filterTable('municipio', SurveyRegistro::SIN_MUNICIPIO)
        ->assertCanSeeTableRecords([$sinMunicipio])
        ->assertCanNotSeeTableRecords([$conMunicipio]);
});
