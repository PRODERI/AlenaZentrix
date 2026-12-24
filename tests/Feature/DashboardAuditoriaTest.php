<?php

use App\Enums\ConclusionAuditoria;
use App\Enums\EstadoOrden;
use App\Enums\EstadoSurveyRegistro;
use App\Enums\TipoServicio;
use App\Exports\SurveyAuditoria\FiltrosSurveyExportacion;
use App\Livewire\Coordinador\SurveyAuditoria\DashboardAuditoria;
use App\Livewire\Coordinador\SurveyAuditoria\SurveyRegistrosIndex;
use App\Models\AjusteModulos;
use App\Models\Company;
use App\Models\Contratista;
use App\Models\DecisionAuditoria;
use App\Models\OrdenJob;
use App\Models\OrigenInformacion;
use App\Models\personals;
use App\Models\Proceso;
use App\Models\reportes;
use App\Models\SurveyReconexion;
use App\Models\SurveyRegistro;
use App\Models\ubicacion;
use App\Models\User;
use App\Services\coordinador\AsignarAuditoriaSurveyService;
use App\Services\survey123\CatalogoDeTecnicos;
use App\Services\survey123\EstadisticasAuditoria;
use Barryvdh\DomPDF\Facade\Pdf;
use Database\Seeders\PermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    AjusteModulos::olvidar();
    Carbon::setTestNow(Carbon::parse('2026-11-15 14:35:00', 'America/Bogota'));
});

afterEach(fn () => Carbon::setTestNow());

function dashAudUsuario(?Company $empresa = null, string $rol = 'Coordinador'): User
{
    if (! Role::query()->exists()) {
        test()->seed(PermissionsSeeder::class);
    }

    $usuario = User::factory()->create(['company_id' => ($empresa ?? Company::factory()->create())->id]);
    $usuario->assignRole($rol);

    return $usuario;
}

/** @param array<int, array{0: string, 1: string}> $hallazgos [regla, severidad] */
function dashAudRegistro(Company $empresa, array $atributos, array $hallazgos = []): SurveyRegistro
{
    $lista = array_map(fn (array $h): array => ['regla' => $h[0], 'severidad' => $h[1], 'campo' => $h[0], 'mensaje' => "Problema en {$h[0]}"], $hallazgos);

    return SurveyRegistro::factory()->create($atributos + [
        'company_id' => $empresa->id,
        'hallazgos' => $lista,
        'total_errores' => count(array_filter($hallazgos, fn ($h) => $h[1] === 'error')),
        'total_alertas' => count(array_filter($hallazgos, fn ($h) => $h[1] === 'alerta')),
        'auditado_en' => now(),
    ]);
}

function dashAudDecision(SurveyRegistro $registro, ConclusionAuditoria $conclusion): void
{
    DecisionAuditoria::query()->create([
        'survey_registro_id' => $registro->id, 'company_id' => $registro->company_id, 'ronda' => 1, 'conclusion' => $conclusion->value,
    ]);
}

function dashAudRevision(SurveyRegistro $registro, bool $conObservaciones, ?string $evaluacion = null): void
{
    $registro->revisionesIA()->create([
        'modelo' => 'gpt-4o', 'detalle_imagen' => 'high', 'instrucciones_hash' => sha1('x'),
        'veredicto' => $conObservaciones ? ['hallazgos' => [['severidad' => 'alerta', 'detalle' => 'La serie no se alcanza a leer.']]] : [],
        'fotos' => 1, 'tokens_entrada' => 1, 'tokens_salida' => 1, 'evaluacion' => $evaluacion,
    ]);
}

/**
 * Datos conocidos de la empresa del usuario (R1..R4 caen en los últimos 30 días y R5 no) y tres registros de otra empresa.
 *
 * @return array<string, SurveyRegistro>
 */
function dashAudSembrar(User $usuario): array
{
    $empresa = $usuario->company;
    $dia = fn (string $f): Carbon => Carbon::parse("{$f} 12:00:00", 'America/Bogota');

    $r1 = dashAudRegistro($empresa, ['tecnico' => 'Ana Gómez', 'fecha_registro' => $dia('2026-11-10'), 'estado' => EstadoSurveyRegistro::Pendiente,
        'suspension_ejecutada' => true, 'metodo_suspension' => 'sonda_ips', 'categoria' => 'residencial'], [['contrato', 'error']]);
    $r2 = dashAudRegistro($empresa, ['tecnico' => 'Ana Gómez', 'fecha_registro' => $dia('2026-11-10'), 'estado' => EstadoSurveyRegistro::Asignado,
        'suspension_ejecutada' => false, 'metodo_suspension' => null, 'motivo_no_ejecucion' => 'predio_cerrado', 'categoria' => 'comercial'], [['lectura', 'alerta']]);
    $r3 = dashAudRegistro($empresa, ['tecnico' => 'Luis Quiroga', 'fecha_registro' => $dia('2026-11-11'), 'estado' => EstadoSurveyRegistro::Pendiente,
        'suspension_ejecutada' => true, 'metodo_suspension' => 'taponamiento_acometida', 'categoria' => 'residencial']);
    $r4 = dashAudRegistro($empresa, ['tecnico' => 'Luis Quiroga', 'fecha_registro' => $dia('2026-11-12'), 'estado' => EstadoSurveyRegistro::Asignado,
        'suspension_ejecutada' => true, 'metodo_suspension' => 'sonda_cts', 'categoria' => 'residencial', 'correccion_recibida_en' => $dia('2026-11-13')],
        [['contrato', 'error'], ['fotos_minimas', 'error'], ['lectura', 'alerta']]);
    $r5 = dashAudRegistro($empresa, ['tecnico' => 'Luis Quiroga', 'fecha_registro' => $dia('2026-10-01'), 'estado' => EstadoSurveyRegistro::Pendiente,
        'suspension_ejecutada' => true, 'metodo_suspension' => 'sonda_ips', 'categoria' => 'residencial', 'auditado_en' => null]);

    dashAudDecision($r1, ConclusionAuditoria::NoAprobada);
    dashAudDecision($r2, ConclusionAuditoria::AprobadaConCorrecciones);
    dashAudDecision($r3, ConclusionAuditoria::Aprobada);
    dashAudDecision($r4, ConclusionAuditoria::AprobadaConCorrecciones);

    dashAudRevision($r1, true, 'de_acuerdo');
    dashAudRevision($r3, false, 'en_desacuerdo');
    dashAudRevision($r4, true);

    $otra = Company::factory()->create();

    foreach (range(1, 3) as $i) {
        dashAudRegistro($otra, ['tecnico' => 'Ana Gómez', 'fecha_registro' => $dia('2026-11-10'), 'suspension_ejecutada' => false, 'motivo_no_ejecucion' => 'redes_terraza'], [['contrato', 'error']]);
    }

    return compact('r1', 'r2', 'r3', 'r4', 'r5');
}

/**
 * Orden de auditoría de campo del registro, con proceso y origen «Auditoría de Suspensiones» (salvo $deSuspensiones = false)
 * y asignada a $auditor; si hay comparación, también el reporte del auditor con ese resultado.
 */
function dashAudVisita(SurveyRegistro $registro, EstadoOrden $estado, string $resultado = 'pendiente', ?string $comparacion = null, ?personals $auditor = null, bool $deSuspensiones = true): OrdenJob
{
    $catalogo = fn (string $modelo): ?string => $deSuspensiones
        ? $modelo::query()->withoutGlobalScopes()->firstOrCreate(['company_id' => $registro->company_id, 'nombre' => AsignarAuditoriaSurveyService::NOMBRE_EN_CATALOGOS], ['activo' => true])->id
        : null;

    $orden = OrdenJob::factory()->create([
        'company_id' => $registro->company_id, 'tipo_servicio' => TipoServicio::AuditoriaCampo,
        'tipo_auditoria_campo' => 'visita_calidad_suspensiones', 'survey_registro_id' => $registro->id,
        'estado' => $estado->value, 'resultado' => $resultado, 'personals_id' => $auditor?->id,
        'proceso_id' => $catalogo(Proceso::class), 'origen_informacion_id' => $catalogo(OrigenInformacion::class),
    ]);

    if ($comparacion !== null) {
        $reporte = reportes::create([
            'orden_job_id' => $orden->id, 'numero_orden' => $orden->numero_orden,
            'ubicacions_id' => ubicacion::create(['latitud' => '10.4074', 'longitud' => '-75.488048'])->id,
            'datos_servicio' => ['suspension_ejecutada' => true],
        ]);
        $reporte->forceFill(['resultado_comparacion' => $comparacion])->saveQuietly();
    }

    return $orden;
}

function dashAudTablero(User $usuario)
{
    return Livewire::actingAs($usuario)->test(DashboardAuditoria::class);
}

// ---------------------------------------------------------------- acceso

test('la ruta exige estar autenticado y tener el permiso de ver órdenes', function () {
    $this->get(route('operaciones.survey-auditoria.dashboard'))->assertRedirect();

    $sinPermiso = User::factory()->create();
    $this->actingAs($sinPermiso)->get(route('operaciones.survey-auditoria.dashboard'))->assertForbidden();
    $this->actingAs($sinPermiso)->get(route('operaciones.survey-auditoria.dashboard.pdf'))->assertForbidden();

    $coordinador = dashAudUsuario();
    $this->actingAs($coordinador)->get(route('operaciones.survey-auditoria.dashboard'))->assertOk()->assertSee('Dashboard de Auditoría de Suspensiones');
});

test('la dirección del dashboard no la captura la ruta del detalle de un registro', function () {
    expect(route('operaciones.survey-auditoria.dashboard', absolute: false))->toBe('/operaciones/auditoria-suspensiones/dashboard');

    $coordinador = dashAudUsuario();
    $this->actingAs($coordinador)->get('/operaciones/auditoria-suspensiones/dashboard')->assertOk()->assertSee('Exportar PDF');
});

test('si la empresa desactivó el módulo, el dashboard y su PDF responden 404', function () {
    $coordinador = dashAudUsuario();
    AjusteModulos::query()->create(['company_id' => $coordinador->company_id, 'ocultos' => ['survey-auditoria']]);
    AjusteModulos::olvidar();

    $this->actingAs($coordinador)->get(route('operaciones.survey-auditoria.dashboard'))->assertNotFound();
    $this->actingAs($coordinador)->get(route('operaciones.survey-auditoria.dashboard.pdf'))->assertNotFound();
});

test('la lista tiene el botón Dashboard que lleva a la página y el dashboard vuelve a la lista', function () {
    $coordinador = dashAudUsuario();

    Livewire::actingAs($coordinador)->test(SurveyRegistrosIndex::class)
        ->assertSee('Dashboard')->assertSee(route('operaciones.survey-auditoria.dashboard'), false);

    dashAudTablero($coordinador)->assertSee('Volver a la lista')->assertSee(route('operaciones.survey-auditoria.index'), false);
});

// ---------------------------------------------------------------- cifras

test('los indicadores, gráficos y tablas muestran las cifras exactas de los últimos 30 días', function () {
    $coordinador = dashAudUsuario();
    dashAudSembrar($coordinador);

    dashAudTablero($coordinador)->assertViewHas('datos', function (array $d): bool {
        expect($d['total'])->toBe(4)
            ->and([$d['con_errores'], $d['con_alertas'], $d['limpios'], $d['sin_auditar']])->toBe([2, 2, 1, 0])
            ->and([$d['pct_errores'], $d['pct_alertas'], $d['pct_limpios']])->toBe([50.0, 50.0, 25.0])
            ->and([$d['pendientes'], $d['asignados'], $d['ejecutadas'], $d['no_ejecutadas']])->toBe([2, 2, 3, 1])
            ->and($d['decisiones'])->toBe(['aprobada' => 1, 'aprobada_con_correcciones' => 2, 'aprobada_tras_correccion' => 0, 'no_aprobada' => 1, 'sin_decision' => 0])
            ->and([$d['correcciones_pendientes'], $d['correcciones_recibidas']])->toBe([1, 1])
            ->and($d['ia'])->toBe(['sin_revisar' => 1, 'con_observaciones' => 2, 'sin_observaciones' => 1, 'de_acuerdo' => 1, 'en_desacuerdo' => 1])
            ->and($d['por_estado'])->toBe(['pendiente' => 2, 'asignado' => 2])
            ->and($d['por_metodo'])->toBe(['sonda_cts' => 1, 'sonda_ips' => 1, 'taponamiento_acometida' => 1])
            ->and($d['motivos'])->toBe(['predio_cerrado' => 1]);

        $dias = collect($d['por_dia'])->pluck('total', 'fecha');
        expect($d['por_dia'])->toHaveCount(30)
            ->and($dias['2026-11-10'])->toBe(2)->and($dias['2026-11-11'])->toBe(1)->and($dias['2026-11-12'])->toBe(1)
            ->and($dias->sum())->toBe(4)
            ->and($d['por_dia'][0]['fecha'])->toBe('2026-10-17')->and($d['por_dia'][29]['fecha'])->toBe('2026-11-15');

        $reglas = collect($d['reglas'])->keyBy('regla');
        expect($reglas['contrato'])->toMatchArray(['nombre' => 'Contrato', 'errores' => 2, 'alertas' => 0, 'total' => 2])
            ->and($reglas['lectura'])->toMatchArray(['errores' => 0, 'alertas' => 2, 'total' => 2])
            ->and($reglas['fotos_minimas'])->toMatchArray(['errores' => 1, 'alertas' => 0, 'total' => 1])
            ->and($d['reglas'])->toHaveCount(3);

        $tecnicos = collect($d['tecnicos'])->keyBy('tecnico');
        expect($tecnicos['Ana Gómez'])->toMatchArray(['registros' => 2, 'con_errores' => 1, 'con_alertas' => 1, 'no_ejecutadas' => 1, 'pct_errores' => 50.0, 'pct_alertas' => 50.0, 'ejecutadas' => 1, 'pct_efectividad' => 50.0])
            ->and($tecnicos['Luis Quiroga'])->toMatchArray(['registros' => 2, 'con_errores' => 1, 'con_alertas' => 1, 'no_ejecutadas' => 0, 'ejecutadas' => 2, 'pct_efectividad' => 100.0]);

        return true;
    })
        ->assertSee('Registros por día')->assertSee('Hallazgos por regla')->assertSee('Motivos de no ejecución')
        ->assertSeeInOrder(['Total verificaciones escritorio', '4.434', '0,1 %', 'Avance: 3 ejecutadas de 4.434. Faltan 4.431',
            'Total verificaciones de campo', '1.200', '0,0 %', 'Avance: 0 visitadas por el auditor de 1.200. Faltan 1.200'])
        ->assertSeeInOrder(['Suspensiones reportadas', '4', 'Ejecutadas', '3', '75,0 %', 'El % es la efectividad: ejecutadas ÷ reportadas',
            'No ejecutadas', '1', '25,0 %', '% sobre las reportadas', 'Con errores', '2', '50,0 %'])
        ->assertSee('0 esperando la corrección, 1 recibidas')
        ->assertDontSeeHtml('data-test="frase-resumen"')->assertSee('Predio cerrado o desocupado')->assertSee('Sonda (Dispositivo CTS)')
        ->assertDontSee('No hay registros con estos filtros')
        ->assertSeeHtmlInOrder(['Efectividad', 'Ana Gómez', '50,0 % (1)', 'Luis Quiroga', '100,0 % (2)'])
        ->assertViewHas('datos', fn (array $d) => $d['escritorio'] === [
            'revisables' => 3, 'aprobada' => 1, 'aprobada_con_correcciones' => 1, 'aprobada_tras_correccion' => 0, 'no_aprobada' => 1,
            'correcciones_pendientes' => 0, 'correcciones_recibidas' => 1,
        ])
        ->assertSeeInOrder(['Revisión en escritorio', 'Solo se revisan las suspensiones ejecutadas', 'se revisaron', '3', 'de 3 ejecutadas', '(100,0 %)', 'faltan', '0',
            'Las 1 no ejecutadas no pasan por esta revisión',
            'Se aprueba', '1', '33,3 %',
            'Aprobada solicitando correcciones', '1', '33,3 %',
            'Aprobada tras la corrección', '0,0 %', 'No se aprueba', '33,3 %']);
});

test('muestra las visitas de campo con su resultado preliminar y su comparación', function () {
    $coordinador = dashAudUsuario();
    $registros = dashAudSembrar($coordinador);

    $marta = personals::factory()->create(['company_id' => $coordinador->company_id, 'nombres' => 'Marta', 'apellidos' => 'Ríos']);
    $pedro = personals::factory()->create(['company_id' => $coordinador->company_id, 'nombres' => 'Pedro', 'apellidos' => 'Díaz']);

    dashAudVisita($registros['r1'], EstadoOrden::Asignada, auditor: $pedro);
    dashAudVisita($registros['r2'], EstadoOrden::Completada, 'negativo', 'no_conforme', $marta);
    dashAudVisita($registros['r4'], EstadoOrden::Completada, 'positivo', 'conforme', $marta);
    dashAudVisita($registros['r5'], EstadoOrden::Completada, 'positivo', 'no_conforme', $marta);
    dashAudVisita($registros['r3'], EstadoOrden::Completada, 'negativo', 'no_conforme', $pedro, deSuspensiones: false);

    dashAudTablero($coordinador)->set('pestana', 'campo')->assertViewHas('datos', function (array $d): bool {
        expect($d['campo']['ordenes'])->toBe(3)
            ->and($d['campo']['visitadas'])->toBe(2)
            ->and(array_filter($d['campo']['por_estado']))->toBe(['asignada' => 1, 'completada' => 2])
            ->and($d['campo']['preliminar'])->toBe(['positivo' => 1, 'negativo' => 1, 'no_concluyente' => 0, 'pendiente' => 1])
            ->and($d['campo']['comparacion'])->toBe(['conforme' => 1, 'no_conforme' => 1, 'no_verificable' => 0, 'sin_resultado' => 1])
            ->and($d['campo']['auditores'])->toBe([
                ['auditor' => 'Marta Ríos', 'asignadas' => 2, 'visitadas' => 2, 'pct_efectividad' => 100.0],
                ['auditor' => 'Pedro Díaz', 'asignadas' => 1, 'visitadas' => 0, 'pct_efectividad' => 0.0],
            ]);

        return true;
    })
        ->assertSeeHtml('data-test="avance-campo"')->assertDontSeeHtml('data-test="tabla-visitas"')
        ->assertSeeHtmlInOrder(['Enviadas a auditoría de campo', '3', 'Visitadas por el auditor', '2', '66,7 %',
            'Pendientes por visitar', '1', '33,3 %', 'No coinciden con lo reportado', '1', '50,0 %'])
        ->assertSeeHtmlInOrder(['Avance del trabajo de campo', '66,7 %', 'terminadas', 'Asignadas', '1', 'Completadas', '2'])
        ->assertSeeHtml('data-test="tabla-tecnicos-campo"')->assertSeeHtmlInOrder(['Técnicos en campo', 'Efectividad = órdenes visitadas ÷ asignadas', 'Marta Ríos', '2', '2', '100,0 %', 'Pedro Díaz', '1', '0', '0,0 %'])
        ->assertDontSeeHtml('No verificables</th>');
});

test('las pestañas separan la auditoría en escritorio de la de campo', function () {
    $coordinador = dashAudUsuario();
    dashAudSembrar($coordinador);

    dashAudTablero($coordinador)
        ->assertSet('pestana', 'escritorio')
        ->assertSee('Resumen')->assertSee('Revisión en escritorio')->assertSeeHtml('data-test="tabla-tecnicos"')
        ->assertDontSeeHtml('data-test="avance-campo"')->assertDontSeeHtml('data-test="tabla-tecnicos-campo"')
        ->set('pestana', 'campo')
        ->assertSee('Resumen')->assertSeeHtml('data-test="avance-campo"')->assertSee('No hay órdenes de campo asignadas con estos filtros.')
        ->assertDontSeeHtml('data-test="tabla-tecnicos"')->assertDontSeeHtml('data-test="revision-escritorio"')
        ->set('pestana', 'cualquiera')->assertSet('pestana', 'escritorio');

    Livewire::withQueryParams(['pestana' => 'campo'])->actingAs($coordinador)->test(DashboardAuditoria::class)
        ->assertSet('pestana', 'campo')->assertSeeHtml('data-test="avance-campo"');
});

test('la tabla de técnicos se pagina de diez en diez', function () {
    $coordinador = dashAudUsuario();

    foreach (range(1, 12) as $i) {
        $registro = dashAudRegistro($coordinador->company, ['tecnico' => sprintf('Técnico %02d', $i), 'fecha_registro' => Carbon::parse('2026-11-10 12:00:00', 'America/Bogota')]);
        dashAudVisita($registro, EstadoOrden::Asignada);
    }

    $tablero = dashAudTablero($coordinador)->call('ordenarTecnicos', 'tecnico')->call('ordenarTecnicos', 'tecnico')
        ->assertViewHas('tecnicos', fn ($pagina) => $pagina->total() === 12 && $pagina->count() === 10)
        ->assertViewHas('tecnicos', fn ($pagina) => $pagina->last()['tecnico'] === 'Técnico 10');

    $tablero->call('setPage', 2, 'tecnicos')
        ->assertViewHas('tecnicos', fn ($pagina) => $pagina->count() === 2 && $pagina->first()['tecnico'] === 'Técnico 11');

    $tablero->set('categoria', 'residencial')->assertViewHas('tecnicos', fn ($pagina) => $pagina->currentPage() === 1);
});

test('no cuenta los registros de otra empresa', function () {
    $coordinador = dashAudUsuario();
    dashAudSembrar($coordinador);
    $ajeno = dashAudUsuario();
    dashAudRegistro($ajeno->company, ['fecha_registro' => Carbon::parse('2026-11-11 10:00:00', 'America/Bogota'), 'tecnico' => 'Solo Ajeno']);

    dashAudTablero($coordinador)
        ->assertViewHas('datos', fn (array $d) => $d['total'] === 4 && ! isset($d['motivos']['redes_terraza']))
        ->assertViewHas('listaDeTecnicos', fn ($lista) => $lista->all() === ['Ana Gómez', 'Luis Quiroga'])
        ->assertDontSee('Solo Ajeno');

    dashAudTablero($ajeno)->assertViewHas('datos', fn (array $d) => $d['total'] === 1);
});

// ---------------------------------------------------------------- filtros

test('cada filtro cambia las cifras con valores exactos', function (string $propiedad, string|bool $valor, int $esperado) {
    $coordinador = dashAudUsuario();
    dashAudSembrar($coordinador);

    dashAudTablero($coordinador)->set($propiedad, $valor)
        ->assertViewHas('datos', fn (array $d) => $d['total'] === $esperado);
})->with([
    'estado pendiente' => ['estado', 'pendiente', 2],
    'estado asignado' => ['estado', 'asignado', 2],
    'decisión aprobada' => ['decision', 'aprobada', 1],
    'decisión no aprobada' => ['decision', 'no_aprobada', 1],
    'decisión con correcciones' => ['decision', 'aprobada_con_correcciones', 2],
    'decisión tras la corrección' => ['decision', 'aprobada_tras_correccion', 0],
    'sin decisión (el R5 queda fuera por fecha)' => ['decision', 'sin_decision', 0],
    'corrección recibida' => ['decision', 'correccion_recibida', 1],
    'esperando la corrección' => ['decision', 'esperando_correccion', 1],
    'IA sin revisar' => ['revisionIa', 'sin_revisar', 1],
    'IA con observaciones' => ['revisionIa', 'con_observaciones', 2],
    'IA sin observaciones' => ['revisionIa', 'sin_observaciones', 1],
    'técnico Ana' => ['tecnico', 'Ana Gómez', 2],
    'técnico Luis' => ['tecnico', 'Luis Quiroga', 2],
    'categoría comercial' => ['categoria', 'comercial', 1],
    'categoría residencial' => ['categoria', 'residencial', 3],
    'método sonda IPS' => ['metodo', 'sonda_ips', 1],
    'método taponamiento' => ['metodo', 'taponamiento_acometida', 1],
    'ejecutada sí' => ['ejecutada', '1', 3],
    'ejecutada no' => ['ejecutada', '0', 1],
    'con errores' => ['conErrores', true, 2],
    'con alertas' => ['conAlertas', true, 2],
    'un solo día' => ['desde', '2026-11-11', 2],
]);

test('el rango de fechas incluye el día completo en hora de Colombia', function () {
    $coordinador = dashAudUsuario();
    $registros = dashAudSembrar($coordinador);
    $registros['r3']->forceFill(['fecha_registro' => Carbon::parse('2026-11-11 23:59:30', 'America/Bogota')])->save();

    dashAudTablero($coordinador)->set('desde', '2026-11-11')->set('hasta', '2026-11-11')
        ->assertViewHas('datos', fn (array $d) => $d['total'] === 1 && $d['por_dia'] === [['fecha' => '2026-11-11', 'total' => 1]]);

    dashAudTablero($coordinador)->set('desde', '')->set('hasta', '')
        ->assertViewHas('datos', fn (array $d) => $d['total'] === 5 && $d['sin_auditar'] === 1 && $d['decisiones']['sin_decision'] === 1)
        ->assertViewHas('datos', fn (array $d) => array_column($d['por_dia'], 'fecha') === ['2026-10-01', '2026-11-10', '2026-11-11', '2026-11-12']);
});

test('los filtros se combinan y Limpiar vuelve a los últimos 30 días', function () {
    $coordinador = dashAudUsuario();
    dashAudSembrar($coordinador);

    $tablero = dashAudTablero($coordinador)->set('tecnico', 'Luis Quiroga')->set('conErrores', true)
        ->assertViewHas('datos', fn (array $d) => $d['total'] === 1 && $d['decisiones']['aprobada_con_correcciones'] === 1);

    $tablero->set('estado', 'pendiente')->assertViewHas('datos', fn (array $d) => $d['total'] === 0);

    $tablero->call('limpiarFiltros')
        ->assertSet('tecnico', '')->assertSet('estado', '')->assertSet('conErrores', false)
        ->assertSet('desde', '2026-10-17')->assertSet('hasta', '2026-11-15')
        ->assertViewHas('datos', fn (array $d) => $d['total'] === 4);
});

test('sin datos en el filtro se ve un estado vacío claro y las tablas lo dicen', function () {
    $coordinador = dashAudUsuario();
    dashAudSembrar($coordinador);

    dashAudTablero($coordinador)->set('categoria', 'industrial')
        ->assertViewHas('datos', fn (array $d) => $d['total'] === 0 && $d['por_dia'] !== [] && $d['tecnicos'] === [] && $d['reglas'] === [])
        ->assertSee('No hay registros con estos filtros')->assertSee('Sin técnicos para estos filtros.')
        ->assertSee('Ningún registro tiene hallazgos con estos filtros.')->assertSee('Sin datos para estos filtros.');

    $vacia = dashAudUsuario();
    dashAudTablero($vacia)->assertSee('No hay registros con estos filtros')
        ->assertViewHas('datos', fn (array $d) => $d['pct_errores'] === 0.0 && $d['pct_limpios'] === 0.0);
});

test('la tabla de técnicos se ordena por la columna elegida', function () {
    $coordinador = dashAudUsuario();
    dashAudSembrar($coordinador);

    $nombres = fn ($tecnicos): array => array_column($tecnicos->items(), 'tecnico');

    dashAudTablero($coordinador)
        ->call('ordenarTecnicos', 'tecnico')->assertViewHas('tecnicos', fn ($t) => $nombres($t) === ['Luis Quiroga', 'Ana Gómez'])
        ->call('ordenarTecnicos', 'tecnico')->assertViewHas('tecnicos', fn ($t) => $nombres($t) === ['Ana Gómez', 'Luis Quiroga'])
        ->call('ordenarTecnicos', 'no_ejecutadas')->assertViewHas('tecnicos', fn ($t) => $nombres($t) === ['Ana Gómez', 'Luis Quiroga'])
        ->call('ordenarTecnicos', 'no_ejecutadas')->assertViewHas('tecnicos', fn ($t) => $nombres($t) === ['Luis Quiroga', 'Ana Gómez'])
        ->call('ordenarTecnicos', 'pct_efectividad')->assertViewHas('tecnicos', fn ($t) => $nombres($t) === ['Luis Quiroga', 'Ana Gómez'])
        ->call('ordenarTecnicos', 'pct_efectividad')->assertViewHas('tecnicos', fn ($t) => $nombres($t) === ['Ana Gómez', 'Luis Quiroga'])
        ->call('ordenarTecnicos', 'columna_falsa')->assertSet('ordenTecnicos', 'pct_efectividad');
});

test('los filtros del dashboard y de la exportación comparten la misma lógica y descartan valores inválidos', function () {
    $coordinador = dashAudUsuario();
    dashAudSembrar($coordinador);

    $filtros = FiltrosSurveyExportacion::desdeArreglo($coordinador->company_id, [
        'estado' => 'inventado', 'decision' => 'inventada', 'revision_ia' => 'x', 'metodo' => 'y', 'desde' => 'no es fecha', 'ejecutada' => '', 'con_errores' => 'false',
    ]);

    expect($filtros->estado)->toBeNull()->and($filtros->decision)->toBeNull()->and($filtros->desde)->toBeNull()->and($filtros->ejecutada)->toBeNull()
        ->and($filtros->soloConErrores)->toBeFalse()->and($filtros->query()->count())->toBe(5);

    $conTodo = FiltrosSurveyExportacion::desdeArreglo($coordinador->company_id, ['tecnico' => 'Ana Gómez', 'ejecutada' => '0', 'decision' => 'correccion_recibida']);
    expect($conTodo->descripcion())->toBe(['Técnico: Ana Gómez', 'Decisión: Corrección recibida (por verificar)', 'Solo suspensiones no ejecutadas']);
});

// ---------------------------------------------------------------- PDF

test('el PDF se descarga con el nombre correcto, el tipo application/pdf y empieza con la firma de un PDF', function () {
    $coordinador = dashAudUsuario();
    dashAudSembrar($coordinador);

    $respuesta = $this->actingAs($coordinador)->get(route('operaciones.survey-auditoria.dashboard.pdf'));

    $respuesta->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($respuesta->headers->get('content-disposition'))->toContain('attachment')->toContain('dashboard-auditoria-suspensiones-2026-11-15-1435.pdf')
        ->and(str_starts_with($respuesta->getContent(), '%PDF'))->toBeTrue();
});

test('el PDF respeta los filtros activos y no cuenta otras empresas', function () {
    $coordinador = dashAudUsuario();
    dashAudSembrar($coordinador);
    $captura = null;
    $real = app('dompdf.wrapper');

    Pdf::shouldReceive('loadView')->once()->andReturnUsing(function (string $vista, array $datos) use (&$captura, $real) {
        $captura = [$vista, $datos];

        return $real->loadView($vista, $datos);
    });

    $this->actingAs($coordinador)->get(route('operaciones.survey-auditoria.dashboard.pdf', [
        'desde' => '2026-11-01', 'hasta' => '2026-11-30', 'tecnico' => 'Ana Gómez', 'ejecutada' => '0',
    ]))->assertOk()->assertHeader('content-type', 'application/pdf');

    [$vista, $datos] = $captura;

    expect($vista)->toBe('pdf.dashboard-auditoria')
        ->and($datos['datos']['total'])->toBe(1)
        ->and($datos['datos']['motivos'])->toBe(['predio_cerrado' => 1])
        ->and($datos['filtros'])->toBe(['Fecha de registro: del 01/11/2026 al 30/11/2026', 'Técnico: Ana Gómez', 'Solo suspensiones no ejecutadas'])
        ->and($datos['generado'])->toBe('15/11/2026 02:35 pm');
});

test('la vista del PDF lista los filtros, los indicadores, los gráficos y las tablas', function () {
    $coordinador = dashAudUsuario();
    dashAudSembrar($coordinador);
    $filtros = FiltrosSurveyExportacion::desdeArreglo($coordinador->company_id, ['desde' => '2026-10-17', 'hasta' => '2026-11-15', 'estado' => 'pendiente']);
    $datos = app(EstadisticasAuditoria::class)->calcular($filtros);

    $html = view('pdf.dashboard-auditoria', [
        'datos' => $datos, 'tecnicos' => $datos['tecnicos'], 'filtros' => $filtros->descripcion(), 'empresa' => 'Empresa Demo', 'generadoPor' => 'Ana', 'generado' => '15/11/2026 02:35 pm',
    ])->render();

    expect($html)->toContain('Filtros aplicados')->toContain('Estado: Pendiente por asignar')->toContain('Fecha de registro: del 17/10/2026 al 15/11/2026')
        ->toContain('Resumen')->toContain('Auditoría en escritorio')->toContain('Auditoría de campo')->toContain('Resultados de campo')->toContain('data-test="avance-campo"')
        ->toContain('Resultado de las reglas de auditoría')->toContain('Registros por día')->toContain('Revisión en escritorio')
        ->toContain('Hallazgos por regla')->toContain('data-test="tabla-tecnicos"')->toContain('data-test="tabla-reglas"')
        ->not->toContain('wire:click')->not->toContain('data-test="pestanas"');
});

test('el enlace Exportar PDF de la pantalla lleva los filtros activos', function () {
    $coordinador = dashAudUsuario();
    dashAudSembrar($coordinador);

    $enlace = null;
    dashAudTablero($coordinador)->set('tecnico', 'Luis Quiroga')->set('conErrores', true)
        ->assertViewHas('enlacePdf', function (string $url) use (&$enlace): bool {
            $enlace = $url;

            return true;
        });

    parse_str((string) parse_url($enlace, PHP_URL_QUERY), $consulta);

    expect($consulta)->toMatchArray(['tecnico' => 'Luis Quiroga', 'con_errores' => '1', 'desde' => '2026-10-17', 'hasta' => '2026-11-15'])
        ->and($consulta)->not->toHaveKey('estado');
});

// ---------------------------------------------------------------- volumen

test('con 2.000 registros el dashboard y el PDF responden sin una consulta por registro', function () {
    $coordinador = dashAudUsuario();
    $tecnicos = ['Ana Gómez', 'Luis Quiroga', 'Marta Ríos', 'Pedro Soto', 'Elena Paz'];
    $filas = [];

    foreach (range(1, 2000) as $i) {
        $base = SurveyRegistro::factory()->raw(['company_id' => $coordinador->company_id]);
        $filas[] = array_merge($base, [
            'id' => (string) Str::uuid(),
            'object_id' => $i,
            'tecnico' => $tecnicos[$i % 5],
            'fecha_registro' => Carbon::parse('2026-11-14 10:00:00')->subDays($i % 20)->format('Y-m-d H:i:s'),
            'estado' => ($i % 2 === 0 ? EstadoSurveyRegistro::Pendiente : EstadoSurveyRegistro::Asignado)->value,
            'suspension_ejecutada' => $i % 7 !== 0,
            'motivo_no_ejecucion' => $i % 7 === 0 ? 'predio_cerrado' : null,
            'hallazgos' => json_encode($i % 3 === 0 ? [['regla' => 'contrato', 'severidad' => 'error', 'campo' => 'contrato', 'mensaje' => 'x'], ['regla' => 'lectura', 'severidad' => 'alerta', 'campo' => 'lectura', 'mensaje' => 'y']] : []),
            'total_errores' => $i % 3 === 0 ? 1 : 0,
            'total_alertas' => $i % 3 === 0 ? 1 : 0,
            'auditado_en' => '2026-11-14 11:00:00',
            'created_at' => '2026-11-14 11:00:00',
            'updated_at' => '2026-11-14 11:00:00',
        ]);
    }

    foreach (array_chunk($filas, 250) as $lote) {
        DB::table('survey_registros')->insert($lote);
    }

    DB::flushQueryLog();
    DB::enableQueryLog();
    $datos = app(EstadisticasAuditoria::class)->calcular(FiltrosSurveyExportacion::desdeArreglo($coordinador->company_id, []));
    $consultas = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($datos['total'])->toBe(2000)
        ->and($datos['con_errores'])->toBe(666)
        ->and($datos['no_ejecutadas'])->toBe(285)
        ->and($datos['tecnicos'])->toHaveCount(5)
        ->and(collect($datos['reglas'])->firstWhere('regla', 'contrato')['errores'])->toBe(666)
        ->and(collect($datos['por_dia'])->sum('total'))->toBe(2000)
        ->and($consultas)->toBeLessThan(40);

    $this->actingAs($coordinador)->get(route('operaciones.survey-auditoria.dashboard.pdf'))
        ->assertOk()->assertHeader('content-type', 'application/pdf');
});

test('la gráfica de registros por día muestra la cifra encima de cada columna con registros', function () {
    $html = view('survey-auditoria.dashboard.serie-dias', ['serie' => [
        ['fecha' => '2026-11-10', 'total' => 12], ['fecha' => '2026-11-11', 'total' => 0], ['fecha' => '2026-11-12', 'total' => 114],
    ]])->render();

    expect(substr_count($html, 'data-test="cifra-dia"'))->toBe(2)
        ->and($html)->toMatch('/data-test="cifra-dia"[^>]*>12<\/div>.*data-test="cifra-dia"[^>]*>114<\/div>/s');

    $serieLarga = collect(range(0, 69))->map(fn (int $i): array => ['fecha' => Carbon::parse('2026-09-01')->addDays($i)->format('Y-m-d'), 'total' => 3])->all();

    expect(view('survey-auditoria.dashboard.serie-dias', ['serie' => $serieLarga])->render())->not->toContain('data-test="cifra-dia"');
});

// ---------------------------------------------------------------- contratistas

/** Ana Gómez (R1, R2) queda en CIC y Luis Quiroga (R3, R4, R5) sin contratista. */
function dashAudConContratista(User $usuario): array
{
    $registros = dashAudSembrar($usuario);
    $catalogo = app(CatalogoDeTecnicos::class);

    foreach ($registros as $registro) {
        $catalogo->enlazar($registro);
    }

    $cic = Contratista::factory()->create(['company_id' => $usuario->company_id, 'nombre' => 'CIC']);
    $catalogo->asignarContratista($registros['r1']->refresh()->tecnicoSurvey, $cic, $usuario);

    return $registros + ['cic' => $cic];
}

test('el rendimiento por contratista sale con cifras exactas y los técnicos sin contratista aparte', function () {
    $usuario = dashAudUsuario();
    dashAudConContratista($usuario);

    $filtros = FiltrosSurveyExportacion::desdeArreglo($usuario->company_id, ['desde' => '2026-10-17', 'hasta' => '2026-11-15']);
    $contratistas = app(EstadisticasAuditoria::class)->calcular($filtros)['contratistas'];

    expect($contratistas)->toHaveCount(2)
        ->and($contratistas[0])->toMatchArray([
            'contratista' => 'CIC', 'tecnicos' => 1, 'registros' => 2, 'ejecutadas' => 1, 'no_ejecutadas' => 1, 'pct_efectividad' => 50.0,
            'con_errores' => 1, 'pct_errores' => 50.0, 'revisadas' => 1, 'aprobadas' => 0, 'no_aprobadas' => 1, 'pct_no_aprobadas' => 100.0,
        ])
        ->and($contratistas[1])->toMatchArray([
            'contratista' => 'Sin contratista', 'registros' => 2, 'ejecutadas' => 2, 'pct_efectividad' => 100.0,
            'revisadas' => 2, 'aprobadas' => 1, 'con_correcciones' => 1, 'pct_aprobadas' => 50.0,
        ]);
});

test('el dashboard filtra por contratista y por los registros sin contratista', function () {
    $usuario = dashAudUsuario();
    $datos = dashAudConContratista($usuario);

    dashAudTablero($usuario)
        ->set('contratista', $datos['cic']->id)
        ->assertViewHas('datos', fn (array $d) => $d['total'] === 2)
        ->set('contratista', FiltrosSurveyExportacion::SIN_CONTRATISTA)
        ->assertViewHas('datos', fn (array $d) => $d['total'] === 2)
        ->call('limpiarFiltros')
        ->assertSet('contratista', '')
        ->assertViewHas('datos', fn (array $d) => $d['total'] === 4);
});

test('las pestañas muestran la tabla de contratistas y la de técnicos dice la contratista de cada uno', function () {
    $usuario = dashAudUsuario();
    $datos = dashAudConContratista($usuario);
    dashAudVisita($datos['r1'], EstadoOrden::Completada, 'negativo', 'no_conforme');
    dashAudVisita($datos['r3'], EstadoOrden::Completada, 'positivo', 'conforme');

    dashAudTablero($usuario)
        ->assertSeeHtml('data-test="tabla-contratistas"')
        ->assertSeeInOrder(['Contratistas', 'CIC', '50,0 % (1)', 'Sin contratista', '100,0 % (2)'])
        ->assertSeeInOrder(['Técnicos en escritorio', 'Ana Gómez', 'CIC'])
        ->set('pestana', 'campo')
        ->assertSeeHtml('data-test="tabla-contratistas-campo"')
        ->assertSeeHtmlInOrder(['Contratistas en campo', 'CIC', '100,0 %', 'Sin contratista', '0,0 %']);
});

test('el aviso de técnicos sin contratista solo sale a quien puede asignarla y lleva a la pantalla', function () {
    $usuario = dashAudUsuario();
    dashAudConContratista($usuario);

    dashAudTablero($usuario)
        ->assertSee('Hay 1 técnico sin contratista')
        ->assertSee(route('operaciones.survey-auditoria.tecnicos'));

    $legal = dashAudUsuario($usuario->company, 'Legal');

    dashAudTablero($legal)->assertDontSeeHtml('data-test="aviso-sin-contratista"');
});

test('el PDF respeta el filtro de contratista y lo nombra en los filtros', function () {
    $usuario = dashAudUsuario();
    $datos = dashAudConContratista($usuario);

    $filtros = FiltrosSurveyExportacion::desdeArreglo($usuario->company_id, ['contratista' => $datos['cic']->id]);

    expect($filtros->descripcion())->toContain('Contratista: CIC')
        ->and($filtros->query()->count())->toBe(2);
});

test('el riesgo del técnico sale de la proporción de visitas positivas de sus suspensiones', function () {
    $usuario = dashAudUsuario();
    $empresa = $usuario->company;
    $visitar = function (string $tecnico, array $resultados) use ($empresa): array {
        return array_map(function (string $resultado) use ($empresa, $tecnico): SurveyRegistro {
            $registro = dashAudRegistro($empresa, ['tecnico' => $tecnico, 'fecha_registro' => now()->subDays(3), 'suspension_ejecutada' => true]);
            dashAudVisita($registro, EstadoOrden::Completada, $resultado);

            return $registro;
        }, $resultados);
    };

    $visitar('Alto', ['positivo', 'positivo', 'positivo', 'negativo', 'negativo', 'no_concluyente', 'pendiente']);
    $visitar('Medio', ['positivo', 'positivo', 'negativo', 'negativo', 'negativo', 'negativo']);
    $visitar('Bajo', ['negativo', 'negativo', 'negativo', 'negativo', 'negativo']);
    $reconectados = $visitar('Poca muestra', ['positivo', 'positivo', 'positivo', 'positivo', 'positivo']);

    SurveyReconexion::factory()->create([
        'company_id' => $empresa->id, 'contrato' => $reconectados[0]->contrato, 'fecha_registro' => now()->subDays(2),
    ]);

    dashAudTablero($usuario)->assertViewHas('datos', function (array $d): bool {
        $tecnicos = collect($d['tecnicos'])->keyBy('tecnico');

        expect($tecnicos['Alto'])->toMatchArray(['visitas' => 5, 'positivas' => 3, 'pct_positivas' => 60.0, 'riesgo' => 'Alto'])
            ->and($tecnicos['Medio'])->toMatchArray(['visitas' => 6, 'positivas' => 2, 'riesgo' => 'Medio'])
            ->and($tecnicos['Bajo'])->toMatchArray(['visitas' => 5, 'positivas' => 0, 'riesgo' => 'Bajo'])
            ->and($tecnicos['Poca muestra'])->toMatchArray(['visitas' => 4, 'riesgo' => 'Sin muestra suficiente']);

        return true;
    })
        ->assertSee('Visitas con resultado')
        ->call('ordenarTecnicos', 'riesgo_orden')
        ->assertSeeHtmlInOrder(['data-test="tabla-tecnicos"', 'Alto', 'Medio', 'Bajo', 'Poca muestra']);
});

test('las ejecutadas y no ejecutadas se agrupan por el municipio del contrato', function () {
    $usuario = dashAudUsuario();
    DB::table('contrato_municipio')->insert([
        ['contrato' => 111111, 'municipio' => 'SINCELEJO'],
        ['contrato' => 222222, 'municipio' => 'MAGANGUE'],
    ]);

    foreach ([['111111', true], ['111111', false], ['222222', true], ['999999', false]] as [$contrato, $ejecutada]) {
        dashAudRegistro($usuario->company, ['contrato' => $contrato, 'suspension_ejecutada' => $ejecutada, 'fecha_registro' => now()->subDay()]);
    }

    dashAudTablero($usuario)->assertViewHas('datos', function (array $d): bool {
        expect($d['municipios'])->toBe([
            ['municipio' => 'SINCELEJO', 'registros' => 2, 'ejecutadas' => 1, 'no_ejecutadas' => 1, 'pct_efectividad' => 50.0],
            ['municipio' => 'MAGANGUE', 'registros' => 1, 'ejecutadas' => 1, 'no_ejecutadas' => 0, 'pct_efectividad' => 100.0],
            ['municipio' => 'Sin municipio', 'registros' => 1, 'ejecutadas' => 0, 'no_ejecutadas' => 1, 'pct_efectividad' => 0.0],
        ]);

        return true;
    })->assertSee('Suspensiones por municipio');
});
