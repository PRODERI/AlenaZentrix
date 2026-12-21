<?php

use App\Enums\EstadoAuditoria;
use App\Enums\EstadoOrden;
use App\Enums\TipoServicio;
use App\Livewire\Auditor\AuditoriaRevisar;
use App\Livewire\Coordinador\ReporteRevisar;
use App\Models\auditoria;
use App\Models\Company;
use App\Models\OrdenJob;
use App\Models\reportes;
use App\Models\SurveyRegistro;
use App\Models\ubicacion;
use App\Models\User;
use App\Services\survey123\VerificacionCampoSuspension;
use Barryvdh\DomPDF\Facade\Pdf;
use Database\Seeders\PermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/**
 * Orden de verificación con lo que reportó el técnico en Survey123 y un usuario coordinador de su empresa.
 *
 * @param  array<string, mixed>  $registro
 * @return array{0: User, 1: OrdenJob}
 */
function ordenDeVerificacion(array $registro = []): array
{
    test()->seed(PermissionsSeeder::class);
    $empresa = Company::factory()->create();
    $coordinador = User::factory()->create(['company_id' => $empresa->id]);
    $coordinador->assignRole('Coordinador');

    $survey = SurveyRegistro::factory()->create($registro + [
        'company_id' => $empresa->id,
        'categoria' => 'residencial',
        'suspension_ejecutada' => true,
        'metodo_suspension' => 'taponamiento_acometida',
        'serie_medidor' => '981797',
        'lectura_medidor' => '6972',
        'latitud' => 10.407333,
        'longitud' => -75.488048,
    ]);

    $orden = OrdenJob::factory()->create([
        'company_id' => $empresa->id,
        'creado_por_id' => $coordinador->id,
        'personals_id' => $coordinador->personals_id,
        'tipo_servicio' => TipoServicio::AuditoriaCampo,
        'tipo_auditoria_campo' => 'visita_calidad_suspensiones',
        'estado' => EstadoOrden::EnRevision,
        'survey_registro_id' => $survey->id,
        'lectura_referencia' => $survey->lectura_medidor,
        'serie_medidor_referencia' => $survey->serie_medidor,
        'latitud_referencia' => $survey->latitud,
        'longitud_referencia' => $survey->longitud,
    ]);

    return [$coordinador, $orden];
}

/**
 * Reporte del auditor con el formulario de verificación; lo no indicado coincide con lo del técnico.
 *
 * @param  array<string, mixed>  $datos
 */
function verificacionDelAuditor(OrdenJob $orden, array $datos = []): reportes
{
    $punto = ubicacion::create(['latitud' => '10.407333', 'longitud' => '-75.488048']);

    return reportes::create([
        'orden_job_id' => $orden->id,
        'numero_orden' => $orden->numero_orden,
        'company_id' => $orden->company_id,
        'ubicacions_id' => $punto->id,
        'imagenes' => [],
        'observaciones' => 'Visita sin novedad',
        'datos_servicio' => $datos + [
            'categoria_campo' => 'residencial',
            'predio_verificado' => true,
            'suspension_ejecutada' => true,
            'metodo_suspension' => 'taponamiento_acometida',
            'hay_fuga_gas' => false,
            'acceso_medidor' => true,
            'serie_medidor' => '981797',
            'lectura_medidor' => '6972',
            'estado_sellos' => 'integros',
            'quien_atiende' => 'nadie',
            'fotos_fachada' => ['reportes/fachada-1.jpg'],
            'fotos_lectura' => ['reportes/lectura-1.jpg'],
        ],
    ])->fresh();
}

/** @return array<string, string> campo => resultado */
function resultadosDeVerificacion(reportes $reporte): array
{
    return collect($reporte->comparacion['filas'])->pluck('resultado', 'campo')->all();
}

test('todo en orden: conforme, con la fuga y los sellos verificados', function () {
    [, $orden] = ordenDeVerificacion();
    $reporte = verificacionDelAuditor($orden);

    expect($reporte->resultado_comparacion)->toBe('conforme')
        ->and($reporte->comparacion['alertas'])->toBe(0)
        ->and(resultadosDeVerificacion($reporte))->toMatchArray([
            'ejecucion' => 'coincide', 'metodo' => 'coincide', 'serie_medidor' => 'coincide',
            'lectura' => 'coincide', 'fuga' => 'coincide', 'sellos' => 'coincide', 'ubicacion' => 'coincide',
        ]);
});

test('si el auditor no pudo verificar el predio el resultado es no verificable', function () {
    [, $orden] = ordenDeVerificacion();
    $reporte = verificacionDelAuditor($orden, [
        'predio_verificado' => false,
        'motivo_no_verificado' => 'predio_cerrado',
        'suspension_ejecutada' => null,
        'lectura_medidor' => null,
    ]);

    expect($reporte->resultado_comparacion)->toBe('no_verificable')
        ->and(array_keys(resultadosDeVerificacion($reporte)))->toBe(['ubicacion']);
});

test('una fuga de gas tras una suspensión reportada hace la auditoría no conforme', function () {
    [, $orden] = ordenDeVerificacion();
    $reporte = verificacionDelAuditor($orden, ['hay_fuga_gas' => true, 'medicion_fuga' => '40 ppm']);

    $fuga = collect($reporte->comparacion['filas'])->firstWhere('campo', 'fuga');

    expect($reporte->resultado_comparacion)->toBe('no_conforme')
        ->and($fuga['critico'])->toBeTrue()
        ->and($fuga['resultado'])->toBe('no_coincide')
        ->and($fuga['detalle'])->toBe('Medición: 40 ppm');
});

test('sellos rotos, usuario que no confirma la visita y usuario hostil quedan como alertas', function () {
    [, $orden] = ordenDeVerificacion();
    $reporte = verificacionDelAuditor($orden, [
        'estado_sellos' => 'rotos',
        'quien_atiende' => 'titular',
        'hablo_con_usuario' => true,
        'confirma_visita_tecnico' => 'no',
    ]);

    expect($reporte->resultado_comparacion)->toBe('conforme')
        ->and($reporte->comparacion['alertas'])->toBe(2)
        ->and(resultadosDeVerificacion($reporte))->toMatchArray(['sellos' => 'no_coincide', 'confirma_visita' => 'no_coincide']);

    [, $orden2] = ordenDeVerificacion();
    $hostil = verificacionDelAuditor($orden2, ['quien_atiende' => 'titular', 'hablo_con_usuario' => false, 'motivo_sin_entrevista' => 'hostil']);

    expect(resultadosDeVerificacion($hostil))->toHaveKey('riesgo')
        ->and($hostil->resultado_comparacion)->toBe('conforme');
});

test('si el técnico no ejecutó y sí era posible ejecutarla, la auditoría es no conforme', function () {
    [, $orden] = ordenDeVerificacion(['suspension_ejecutada' => false, 'metodo_suspension' => null, 'motivo_no_ejecucion' => 'redes_terraza']);
    $reporte = verificacionDelAuditor($orden, [
        'suspension_ejecutada' => false,
        'metodo_suspension' => null,
        'era_posible_ejecutar' => true,
        'detalle_posible_ejecutar' => 'El medidor está al frente',
        'lectura_medidor' => '7100',
    ]);

    expect($reporte->resultado_comparacion)->toBe('no_conforme')
        ->and(resultadosDeVerificacion($reporte))->toMatchArray(['ejecucion' => 'coincide', 'posible_ejecutar' => 'no_coincide'])
        ->and(resultadosDeVerificacion($reporte))->not->toHaveKey('lectura');

    [, $orden2] = ordenDeVerificacion(['suspension_ejecutada' => false, 'metodo_suspension' => null, 'motivo_no_ejecucion' => 'redes_terraza']);
    $real = verificacionDelAuditor($orden2, ['suspension_ejecutada' => false, 'metodo_suspension' => null, 'era_posible_ejecutar' => false]);

    expect($real->resultado_comparacion)->toBe('conforme');
});

test('la lectura se contrasta aunque el auditor encuentre el servicio sin suspender', function () {
    [, $orden] = ordenDeVerificacion();
    $reporte = verificacionDelAuditor($orden, [
        'suspension_ejecutada' => false,
        'metodo_suspension' => null,
        'hallazgo_no_suspendido' => 'reconectado',
        'lectura_medidor' => '7050',
    ]);

    expect($reporte->resultado_comparacion)->toBe('no_conforme')
        ->and(resultadosDeVerificacion($reporte))->toMatchArray(['ejecucion' => 'no_coincide', 'lectura' => 'no_coincide']);
});

test('sin acceso al medidor la orden queda no verificable aunque la fuga y la ubicación coincidan', function () {
    [, $orden] = ordenDeVerificacion();
    $reporte = verificacionDelAuditor($orden, [
        'acceso_medidor' => false,
        'motivo_sin_acceso' => 'rejas_nadie_atendio',
        'suspension_ejecutada' => null,
        'metodo_suspension' => null,
        'serie_medidor' => null,
        'lectura_medidor' => null,
    ]);

    expect($reporte->resultado_comparacion)->toBe('no_verificable')
        ->and(resultadosDeVerificacion($reporte))->toMatchArray(['fuga' => 'coincide'])
        ->and(resultadosDeVerificacion($reporte))->not->toHaveKeys(['ejecucion', 'lectura', 'serie_medidor']);
});

test('el resumen solo incluye lo respondido y nada para reportes del formulario anterior', function () {
    $resumen = VerificacionCampoSuspension::resumen([
        'predio_verificado' => true,
        'suspension_ejecutada' => false,
        'hallazgo_no_suspendido' => 'reconectado',
        'hay_fuga_gas' => false,
        'acceso_medidor' => false,
        'motivo_sin_acceso' => 'rejas_nadie_atendio',
        'quien_atiende' => 'nadie',
    ]);

    expect(array_keys($resumen))->toBe(['Verificación del predio', 'Medidor', 'Estado del servicio', 'Contacto con el usuario'])
        ->and(collect($resumen['Medidor'])->pluck('valor', 'etiqueta')->all())->toBe([
            '¿Hubo acceso al medidor?' => 'No',
            'Motivo por el que no hubo acceso' => 'Predio con rejas o cerrado, nadie atendió',
        ])
        ->and(collect($resumen['Estado del servicio'])->pluck('valor', 'etiqueta')->all())->toBe([
            '¿El servicio está suspendido?' => 'No',
            'Lo que se encontró' => 'Se reconectó o se manipuló el dispositivo',
            '¿Hay fuga de gas?' => 'No',
        ])
        ->and(VerificacionCampoSuspension::resumen(['suspension_ejecutada' => true]))->toBe([]);
});

test('la revisión del coordinador muestra la verificación en campo, sus fotos y el aviso de riesgo', function () {
    Storage::fake('s3');
    [$coordinador, $orden] = ordenDeVerificacion();
    verificacionDelAuditor($orden, [
        'quien_atiende' => 'titular',
        'hablo_con_usuario' => false,
        'motivo_sin_entrevista' => 'no_seguro',
        'hay_fuga_gas' => true,
        'medicion_fuga' => '25 ppm',
    ]);

    $this->actingAs($coordinador);

    Livewire::test(ReporteRevisar::class, ['orden' => $orden])
        ->assertSee('Verificación en campo')
        ->assertSee('Riesgo en la visita')
        ->assertSee('No era seguro hablar con él')
        ->assertSee('25 ppm')
        ->assertSeeHtml('Categoría: <span class="font-semibold text-zinc-900 dark:text-white">Residencial</span>')
        ->assertSee('Fotos de la visita')
        ->assertSee('Lectura del medidor')
        ->assertDontSee('Lectura del medidor (1 foto)')
        ->assertDontSee('Justificación de no ejecución');
});

test('la pantalla de Auditorías también muestra la verificación en campo', function () {
    Storage::fake('s3');
    [$coordinador, $orden] = ordenDeVerificacion();
    $reporte = verificacionDelAuditor($orden, ['estado_sellos' => 'retirados']);

    $registro = auditoria::create([
        'reportes_id' => $reporte->id,
        'estado' => EstadoAuditoria::Confirmado->value,
        'evidencias' => [],
        'fecha_auditoria' => now(),
    ]);

    $this->actingAs($coordinador);

    Livewire::test(AuditoriaRevisar::class, ['auditoria' => $registro])
        ->assertSee('Verificación en campo')
        ->assertSee('Retirados')
        ->assertSee('Sellos sin manipulación');
});

test('el pdf muestra la verificación en campo y las fotos nuevas', function () {
    Storage::fake('s3');
    $imagen = imagecreatetruecolor(4, 4);
    ob_start();
    imagejpeg($imagen);
    Storage::disk('s3')->put('reportes/lectura-1.jpg', (string) ob_get_clean());
    [$coordinador, $orden] = ordenDeVerificacion();
    verificacionDelAuditor($orden, ['quien_atiende' => 'familiar', 'hablo_con_usuario' => true, 'dejaron_aviso' => 'si']);

    $capturado = null;
    $pdf = Mockery::mock(Barryvdh\DomPDF\PDF::class);
    $pdf->shouldReceive('setPaper')->andReturnSelf();
    $pdf->shouldReceive('download')->andReturn(response('pdf'));
    Pdf::shouldReceive('loadView')
        ->once()
        ->withArgs(function (string $vista, array $datos) use (&$capturado): bool {
            $capturado = [$vista, $datos];

            return true;
        })
        ->andReturn($pdf);

    $this->actingAs($coordinador)
        ->get(route('operaciones.ordenes-trabajo.reporte-auditoria-campo', $orden))
        ->assertOk();

    $html = view($capturado[0], $capturado[1])->render();

    expect($html)->toContain('VERIFICACIÓN EN CAMPO')
        ->toContain('Contacto con el usuario')
        ->toContain('¿Le dejaron aviso de suspensión?')
        ->toContain('EVIDENCIAS FOTOGRÁFICAS')
        ->toContain('Lectura del medidor')
        ->not->toContain('LECTURA DEL MEDIDOR')
        ->toMatch('/class="col2-lbl-r">\s*Método encontrado/')
        ->not->toContain('DATOS DE LA SUSPENSIÓN')
        ->not->toContain('JUSTIFICACIÓN DE NO EJECUCIÓN');
});

test('la API acepta y guarda las respuestas de la verificación en campo', function () {
    $user = User::factory()->create();
    $orden = OrdenJob::factory()->create([
        'company_id' => $user->company_id,
        'personals_id' => $user->personals_id,
        'tipo_servicio' => TipoServicio::AuditoriaCampo->value,
        'tipo_auditoria_campo' => 'visita_calidad_suspensiones',
        'estado' => EstadoOrden::EnProgreso->value,
    ]);
    $fotos = fn (string $prefijo, int $n = 3): array => collect(range(1, $n))->map(fn (int $i): string => "{$user->company_id}/{$prefijo}-{$i}.jpg")->all();

    $this->withHeader('X-App-Version', '1.1.0')
        ->withToken($user->createToken('test')->plainTextToken)
        ->postJson("/api/tecnico/ordenes/{$orden->id}/reporte", [
            'categoria_campo' => 'residencial',
            'suspension_ejecutada' => true,
            'metodo_suspension' => 'taponamiento_acometida',
            'fotos_fachada' => $fotos('fachada'),
            'fotos_suspension' => $fotos('suspension'),
            'fotos_medidor' => $fotos('medidor'),
            'lectura_medidor' => '1234.5',
            'predio_verificado' => true,
            'hay_fuga_gas' => false,
            'acceso_medidor' => true,
            'estado_sellos' => 'integros',
            'quien_atiende' => 'titular',
            'hablo_con_usuario' => true,
            'confirma_visita_tecnico' => 'si',
            'fotos_lectura' => $fotos('lectura', 1),
        ])
        ->assertCreated();

    $datos = $orden->fresh()->reportes()->first()->datos_servicio;

    expect($datos['predio_verificado'])->toBeTrue()
        ->and($datos['estado_sellos'])->toBe('integros')
        ->and($datos['confirma_visita_tecnico'])->toBe('si')
        ->and($datos['fotos_lectura'])->toHaveCount(1);
});

test('la API rechaza opciones de la verificación que no existen', function () {
    $user = User::factory()->create();
    $orden = OrdenJob::factory()->create([
        'company_id' => $user->company_id,
        'personals_id' => $user->personals_id,
        'tipo_servicio' => TipoServicio::AuditoriaCampo->value,
        'tipo_auditoria_campo' => 'visita_calidad_suspensiones',
        'estado' => EstadoOrden::EnProgreso->value,
    ]);

    $this->withHeader('X-App-Version', '1.1.0')
        ->withToken($user->createToken('test')->plainTextToken)
        ->postJson("/api/tecnico/ordenes/{$orden->id}/reporte", [
            'categoria_campo' => 'residencial',
            'suspension_ejecutada' => false,
            'estado_sellos' => 'inventado',
            'quien_atiende' => 'vecino',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['estado_sellos', 'quien_atiende']);
});
