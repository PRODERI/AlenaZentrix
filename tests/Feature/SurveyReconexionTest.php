<?php

use App\Livewire\Coordinador\SurveyAuditoria\SurveyRegistrosIndex;
use App\Models\Company;
use App\Models\SurveyReconexion;
use App\Models\SurveyRegistro;
use App\Models\User;
use App\Services\survey123\Survey123Client;
use App\Services\survey123\Survey123Sincronizador;
use Database\Seeders\PermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function avisoEnLaVentana(mixed $pantalla): string
{
    return (string) $pantalla->instance()->getMountedAction()?->getModalDescription();
}

function suspensionDe(string $empresa, string $contrato = '296192', string $fecha = '2026-11-10 12:00:00'): SurveyRegistro
{
    return SurveyRegistro::factory()->create(['company_id' => $empresa, 'contrato' => $contrato, 'fecha_registro' => $fecha]);
}

function reconexionDe(string $empresa, string $fecha, ?bool $ejecutada = true, string $contrato = '296192'): SurveyReconexion
{
    return SurveyReconexion::factory()->create(['company_id' => $empresa, 'contrato' => $contrato, 'fecha_registro' => $fecha, 'ejecutada' => $ejecutada]);
}

test('solo cuenta la reconexión posterior, del mismo contrato y de la misma empresa', function () {
    $empresa = Company::factory()->create()->id;
    $registro = suspensionDe($empresa);

    reconexionDe($empresa, '2026-11-09 08:00:00');
    reconexionDe($empresa, '2026-11-11 08:00:00', contrato: '111111');
    reconexionDe(Company::factory()->create()->id, '2026-11-11 08:00:00');

    expect($registro->fresh()->estadoDeReconexion())->toBe(SurveyRegistro::SIN_RECONEXION);

    reconexionDe($empresa, '2026-11-12 08:00:00');

    expect($registro->fresh()->textoDeReconexion())->toBe('Reconectado 12/11/2026 08:00 am');
});

test('una reconexión no ejecutada es solo un intento', function () {
    $empresa = Company::factory()->create()->id;
    $registro = suspensionDe($empresa);
    reconexionDe($empresa, '2026-11-12 08:00:00', false);

    expect($registro->estadoDeReconexion())->toBe(SurveyRegistro::INTENTO_RECONEXION);
});

test('la reconexión posterior a una nueva suspensión es de la nueva y no de la anterior', function () {
    $empresa = Company::factory()->create()->id;
    $primera = suspensionDe($empresa);
    $segunda = suspensionDe($empresa, fecha: '2026-11-15 12:00:00');
    reconexionDe($empresa, '2026-11-16 08:00:00');

    expect($primera->estadoDeReconexion())->toBe(SurveyRegistro::SIN_RECONEXION)
        ->and($segunda->estadoDeReconexion())->toBe(SurveyRegistro::RECONECTADO);
});

test('la sincronización guarda las reconexiones aparte, sin crear registros por auditar', function () {
    $empresa = Company::factory()->create()->id;
    $campos = [
        ['name' => 'contrato', 'alias' => 'Contrato'],
        ['name' => 'fecha', 'alias' => 'Fecha de registro'],
        ['name' => 'actividad', 'alias' => '¿Qué actividad va a ejecutar?', 'domain' => ['codedValues' => [
            ['code' => 'suspension', 'name' => 'Suspensión'], ['code' => 'reconexion', 'name' => 'Reconexión'],
        ]]],
        ['name' => 'reco', 'alias' => '¿Se pudo ejecutar la reconexión?', 'domain' => ['codedValues' => [['code' => 'si', 'name' => 'Sí']]]],
    ];
    $feature = ['attributes' => ['OBJECTID' => 7, 'GlobalID' => 'gid-7', 'contrato' => 296192.0, 'fecha' => 1_762_900_000_000, 'actividad' => 'reconexion', 'reco' => 'si']];

    Http::fake([
        '*/sharing/rest/generateToken' => Http::response(['token' => 'tok']),
        'https://services.test/FeatureServer/0' => Http::response(['fields' => $campos]),
        'https://services.test/FeatureServer/0/query' => Http::response(['features' => [$feature]]),
    ]);

    $sincronizador = new Survey123Sincronizador(new Survey123Client('u', 'c', 'https://portal.test', 'https://services.test/FeatureServer/0'));
    $sincronizador->sincronizar($empresa, null, false);
    $sincronizador->sincronizar($empresa, null, false);

    $reconexion = SurveyReconexion::query()->withoutGlobalScopes()->sole();

    expect($reconexion->contrato)->toBe('296192')
        ->and($reconexion->ejecutada)->toBeTrue()
        ->and(SurveyRegistro::query()->withoutGlobalScopes()->count())->toBe(0);
});

test('la lista muestra y filtra la reconexión, y al asignar avisa sin bloquear', function () {
    $this->seed(PermissionsSeeder::class);
    $user = User::factory()->create();
    $user->assignRole('Coordinador');
    $this->actingAs($user);

    $reconectado = suspensionDe($user->company_id);
    $sinReconexion = suspensionDe($user->company_id, '555555');
    reconexionDe($user->company_id, '2026-11-12 08:00:00');

    $pantalla = Livewire::test(SurveyRegistrosIndex::class)
        ->assertSee('Reconectado 12/11/2026')
        ->filterTable('reconexion', SurveyRegistro::RECONECTADO)
        ->assertCanSeeTableRecords([$reconectado])
        ->assertCanNotSeeTableRecords([$sinReconexion])
        ->removeTableFilters()
        ->mountTableAction('asignar', $reconectado);

    expect(avisoEnLaVentana($pantalla))->toContain('La visita podría dar un falso positivo');

    $pantalla->unmountTableAction()->mountTableBulkAction('asignar_seleccionados', [$reconectado, $sinReconexion]);

    expect(avisoEnLaVentana($pantalla))
        ->toContain("OT {$reconectado->orden_trabajo}")
        ->not->toContain("OT {$sinReconexion->orden_trabajo}");
});

test('al asignar un contrato sin reconexión no hay aviso', function () {
    $this->seed(PermissionsSeeder::class);
    $user = User::factory()->create();
    $user->assignRole('Coordinador');
    $this->actingAs($user);

    $pantalla = Livewire::test(SurveyRegistrosIndex::class)
        ->mountTableAction('asignar', suspensionDe($user->company_id));

    expect(avisoEnLaVentana($pantalla))->not->toContain('falso positivo');
});
