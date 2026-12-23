<?php

use App\Enums\EstadoOrden;
use App\Enums\TipoServicio;
use App\Exports\SurveyAuditoria\SurveyAuditoriaExport;
use App\Livewire\Coordinador\SurveyAuditoria\SurveyRegistrosIndex;
use App\Models\Company;
use App\Models\OrdenJob;
use App\Models\SurveyRegistro;
use App\Models\User;
use Database\Seeders\PermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Maatwebsite\Excel\Excel as TipoExcel;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;

uses(RefreshDatabase::class);

function coordinadorDeCampo(): User
{
    test()->seed(PermissionsSeeder::class);

    $usuario = User::factory()->create(['company_id' => Company::factory()->create()->id]);
    $usuario->assignRole('Coordinador');

    return $usuario;
}

/**
 * Un registro con su orden de auditoría de campo (o sin ella si $estado es null).
 *
 * @param  array<string, mixed>  $orden
 */
function registroConVisita(User $usuario, string $ot, ?EstadoOrden $estado, ?string $resultado = null, array $orden = []): SurveyRegistro
{
    $registro = SurveyRegistro::factory()->create([
        'company_id' => $usuario->company_id,
        'orden_trabajo' => $ot,
        'suspension_ejecutada' => true,
    ]);

    if ($estado !== null) {
        OrdenJob::factory()->create($orden + [
            'company_id' => $usuario->company_id,
            'tipo_servicio' => TipoServicio::AuditoriaCampo,
            'survey_registro_id' => $registro->id,
            'estado' => $estado,
            'resultado' => $resultado ?? 'pendiente',
        ]);
    }

    return $registro;
}

/**
 * Filas de la hoja Auditoría del libro como [encabezados, filas].
 *
 * @return array{0: array<int, string>, 1: array<int, array<int, mixed>>}
 */
function hojaAuditoriaDe(string $contenido): array
{
    $ruta = tempnam(sys_get_temp_dir(), 'sx').'.xlsx';
    file_put_contents($ruta, $contenido);
    $filas = IOFactory::load($ruta)->getSheetByName('Auditoría')->toArray(null, false, false, false);
    @unlink($ruta);

    $encabezados = array_shift($filas);

    return [$encabezados, $filas];
}

test('el resultado de campo sale de la orden más reciente y distingue pendiente, cancelada y sin asignar', function () {
    $usuario = coordinadorDeCampo();

    $positivo = registroConVisita($usuario, '1', EstadoOrden::Completada, 'positivo');
    $negativo = registroConVisita($usuario, '2', EstadoOrden::Completada, 'negativo');
    $pendiente = registroConVisita($usuario, '3', EstadoOrden::Asignada);
    $cancelada = registroConVisita($usuario, '4', EstadoOrden::Cancelada);
    $sinVisita = registroConVisita($usuario, '5', null);

    $reasignado = registroConVisita($usuario, '6', EstadoOrden::Cancelada, null, ['created_at' => now()->subDay()]);
    OrdenJob::factory()->create([
        'company_id' => $usuario->company_id, 'tipo_servicio' => TipoServicio::AuditoriaCampo,
        'survey_registro_id' => $reasignado->id, 'estado' => EstadoOrden::Completada, 'resultado' => 'negativo',
    ]);

    $this->actingAs($usuario);
    $resultado = fn (SurveyRegistro $r): string => $r->fresh()->load('ultimaOrdenCampo')->resultadoDeCampo();

    expect($resultado($positivo))->toBe('positivo')
        ->and($resultado($negativo))->toBe('negativo')
        ->and($resultado($pendiente))->toBe('pendiente')
        ->and($resultado($cancelada))->toBe('cancelada')
        ->and($resultado($sinVisita))->toBe('sin_visita')
        ->and($resultado($reasignado))->toBe('negativo');
});

test('la tabla muestra la columna Resultado de campo y la filtra por cada resultado', function () {
    $usuario = coordinadorDeCampo();

    $positivo = registroConVisita($usuario, '1', EstadoOrden::Completada, 'positivo');
    $negativo = registroConVisita($usuario, '2', EstadoOrden::Completada, 'negativo');
    $pendiente = registroConVisita($usuario, '3', EstadoOrden::EnProgreso);
    $cancelada = registroConVisita($usuario, '4', EstadoOrden::Cancelada);
    $sinVisita = registroConVisita($usuario, '5', null);

    $tabla = Livewire::actingAs($usuario)->test(SurveyRegistrosIndex::class)
        ->assertTableColumnExists('resultado_campo')
        ->assertTableColumnStateSet('resultado_campo', 'positivo', $positivo)
        ->assertTableColumnStateSet('resultado_campo', 'sin_visita', $sinVisita)
        ->assertSee('Resultado de campo')->assertSee('Positivo')->assertSee('Negativo')->assertSee('Visita pendiente');

    $tabla->filterTable('resultado_campo', 'positivo')
        ->assertCanSeeTableRecords([$positivo])->assertCanNotSeeTableRecords([$negativo, $pendiente, $cancelada, $sinVisita]);

    $tabla->filterTable('resultado_campo', 'negativo')
        ->assertCanSeeTableRecords([$negativo])->assertCanNotSeeTableRecords([$positivo, $pendiente, $cancelada, $sinVisita]);

    $tabla->filterTable('resultado_campo', 'pendiente')
        ->assertCanSeeTableRecords([$pendiente])->assertCanNotSeeTableRecords([$positivo, $negativo, $cancelada, $sinVisita]);

    $tabla->filterTable('resultado_campo', 'cancelada')
        ->assertCanSeeTableRecords([$cancelada])->assertCanNotSeeTableRecords([$positivo, $negativo, $pendiente, $sinVisita]);

    $tabla->filterTable('resultado_campo', 'sin_visita')
        ->assertCanSeeTableRecords([$sinVisita])->assertCanNotSeeTableRecords([$positivo, $negativo, $pendiente, $cancelada]);
});

test('el Excel lleva la columna Resultado de campo después de Revisión y respeta el filtro de la tabla', function () {
    $usuario = coordinadorDeCampo();

    registroConVisita($usuario, '1', EstadoOrden::Completada, 'positivo');
    registroConVisita($usuario, '2', EstadoOrden::Completada, 'negativo');
    registroConVisita($usuario, '3', EstadoOrden::Asignada);
    registroConVisita($usuario, '4', EstadoOrden::Cancelada);
    registroConVisita($usuario, '5', null);

    $this->actingAs($usuario);

    [$encabezados, $filas] = hojaAuditoriaDe(Excel::raw(new SurveyAuditoriaExport(SurveyRegistro::query()), TipoExcel::XLSX));
    $ot = array_search('Orden de Trabajo', $encabezados, true);
    $campo = array_search('Resultado de campo', $encabezados, true);

    expect($encabezados[$campo - 1])->toBe('Revisión')
        ->and($encabezados[$campo + 1])->toBe('Reconexión')
        ->and(collect($filas)->mapWithKeys(fn (array $fila) => [(string) $fila[$ot] => $fila[$campo]])->sortKeys()->all())->toBe([
            '1' => 'Positivo',
            '2' => 'Negativo',
            '3' => 'Visita pendiente',
            '4' => 'Visita cancelada',
            '5' => 'Sin asignar a campo',
        ]);

    $componente = Livewire::actingAs($usuario)->test(SurveyRegistrosIndex::class)
        ->filterTable('resultado_campo', 'negativo')
        ->callTableAction('exportar_excel');

    [$encabezados, $filas] = hojaAuditoriaDe(base64_decode($componente->effects['download']['content']));

    expect($filas)->toHaveCount(1)
        ->and($filas[0][array_search('Resultado de campo', $encabezados, true)])->toBe('Negativo');
});

test('una visita no concluyente no se cuenta como pendiente y se filtra aparte', function () {
    $usuario = coordinadorDeCampo();

    $noConcluyente = registroConVisita($usuario, '1', EstadoOrden::Completada, 'no_concluyente');
    $pendiente = registroConVisita($usuario, '2', EstadoOrden::EnProgreso);
    $positivo = registroConVisita($usuario, '3', EstadoOrden::Completada, 'positivo');

    expect($noConcluyente->fresh()->load('ultimaOrdenCampo')->resultadoDeCampo())->toBe('no_concluyente');

    $tabla = Livewire::actingAs($usuario)->test(SurveyRegistrosIndex::class)
        ->assertTableColumnStateSet('resultado_campo', 'no_concluyente', $noConcluyente)
        ->assertSee('No concluyente');

    $tabla->filterTable('resultado_campo', 'no_concluyente')
        ->assertCanSeeTableRecords([$noConcluyente])->assertCanNotSeeTableRecords([$pendiente, $positivo]);

    $tabla->filterTable('resultado_campo', 'pendiente')
        ->assertCanSeeTableRecords([$pendiente])->assertCanNotSeeTableRecords([$noConcluyente, $positivo]);
});
