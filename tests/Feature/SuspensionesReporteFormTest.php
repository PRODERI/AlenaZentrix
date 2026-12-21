<?php

use App\Enums\EstadoOrden;
use App\Enums\TipoServicio;
use App\Livewire\Tecnico\ReporteCreate;
use App\Livewire\Tecnico\ReporteEdit;
use App\Models\Company;
use App\Models\OrdenJob;
use App\Models\personals;
use App\Models\reportes;
use App\Models\SurveyRegistro;
use App\Models\TipoAnomalia;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function suspensionesContexto(EstadoOrden $estado = EstadoOrden::EnProgreso): array
{
    $personal = personals::create([
        'tipo_documento' => 'CC',
        'numero_documento' => fake()->unique()->numerify('##########'),
        'nombres' => 'Ana',
        'apellidos' => 'Prueba',
        'telefono' => '3000000000',
        'cargo' => 'Técnico',
    ]);

    $user = User::create([
        'personals_id' => $personal->id,
        'email' => fake()->unique()->safeEmail(),
        'email_verified_at' => now(),
        'password' => Hash::make('password'),
        'estado' => true,
        'company_id' => Company::factory()->create()->id,
    ]);

    $orden = OrdenJob::factory()->create([
        'personals_id' => $personal->id,
        'tipo_servicio' => TipoServicio::AuditoriaCampo->value,
        'tipo_auditoria_campo' => 'visita_calidad_suspensiones',
        'estado' => $estado->value,
    ]);

    return [$user, $orden];
}

/** Vincula la orden a un registro de Survey123 con lo que reportó el técnico. */
function conRegistroDelTecnico(OrdenJob $orden, array $registro): OrdenJob
{
    $survey = SurveyRegistro::factory()->create($registro + ['company_id' => $orden->company_id]);
    $orden->forceFill(['survey_registro_id' => $survey->id])->save();

    return $orden->fresh();
}

/** @return array<int, string> */
function fotosSuspensiones(string $prefijo, int $cantidad = 1): array
{
    return collect(range(1, $cantidad))->map(fn (int $i) => "reportes/OT/{$prefijo}-{$i}.jpg")->all();
}

/** Predio verificado, servicio suspendido y medidor revisado. @return array<string, mixed> */
function camposSuspendido(array $extra = []): array
{
    return [
        'categoria_campo' => 'residencial',
        'predio_verificado' => 1,
        'suspension_ejecutada' => 1,
        'hay_fuga_gas' => 0,
        'acceso_medidor' => 1,
        'lectura_medidor' => '123.45',
        'estado_sellos' => 'integros',
        'anomalias_medidor' => [],
        'condicion_sellos' => 'Buenos',
        'elementos_rotos' => 'Ninguno',
        'quien_atiende' => 'nadie',
        'fotos_fachada' => fotosSuspensiones('f', 2),
        'fotos_lectura' => fotosSuspensiones('l'),
        'fotos_suspension' => fotosSuspensiones('s'),
        'fotos_medidor' => fotosSuspensiones('m'),
        ...$extra,
    ];
}

/** Predio verificado y servicio sin suspender. @return array<string, mixed> */
function camposNoSuspendido(array $extra = []): array
{
    return [
        'categoria_campo' => 'industrial',
        'predio_verificado' => 1,
        'suspension_ejecutada' => 0,
        'hallazgo_no_suspendido' => 'reconectado',
        'detalle_hallazgo' => 'Retiraron el tapón',
        'hay_fuga_gas' => 0,
        'acceso_medidor' => 1,
        'lectura_medidor' => '123.45',
        'estado_sellos' => 'integros',
        'quien_atiende' => 'nadie',
        'fotos_fachada' => fotosSuspensiones('f'),
        'fotos_lectura' => fotosSuspensiones('l'),
        'fotos_medidor' => fotosSuspensiones('m'),
        'fotos_no_ejecucion' => fotosSuspensiones('n'),
        ...$extra,
    ];
}

/** @return array<string, mixed> */
function camposNoVerificado(array $extra = []): array
{
    return [
        'categoria_campo' => 'comercial',
        'predio_verificado' => 0,
        'motivo_no_verificado' => 'predio_cerrado',
        'detalle_no_verificado' => 'Nadie atendió en dos intentos',
        'fotos_fachada' => fotosSuspensiones('f'),
        ...$extra,
    ];
}

function crearSuspension(User $user, OrdenJob $orden, array $estado): void
{
    Livewire::actingAs($user)
        ->test(ReporteCreate::class, ['orden' => $orden])
        ->fillForm($estado)
        ->call('submit')
        ->assertHasNoFormErrors();
}

function datosDelReporte(OrdenJob $orden): array
{
    return reportes::where('orden_job_id', $orden->id)->firstOrFail()->datos_servicio;
}

it('crea un reporte con el servicio suspendido con sonda y guarda las series y su foto', function () {
    Mail::fake();
    [$user, $orden] = suspensionesContexto();
    $base = camposSuspendido(['metodo_suspension' => 'sonda_ips', 'observaciones' => 'Sin novedad']);

    crearSuspension($user, $orden, [...$base, 'serie_sonda' => '12345', 'serie_caps' => '67890', 'fotos_dispositivo' => fotosSuspensiones('d')]);

    $reporte = reportes::where('orden_job_id', $orden->id)->firstOrFail();
    $datos = $reporte->datos_servicio;

    expect($datos['predio_verificado'])->toBeTrue()
        ->and($datos['suspension_ejecutada'])->toBeTrue()
        ->and($datos['metodo_suspension'])->toBe('sonda_ips')
        ->and($datos['serie_sonda'])->toBe('12345')
        ->and($datos['serie_caps'])->toBe('67890')
        ->and($datos['lectura_medidor'])->toBe('123.45')
        ->and($datos['estado_sellos'])->toBe('integros')
        ->and($datos['hay_fuga_gas'])->toBeFalse()
        ->and($datos['fotos_fachada'])->toHaveCount(2)
        ->and($datos['fotos_lectura'])->toHaveCount(1)
        ->and($datos['fotos_dispositivo'])->toHaveCount(1)
        ->and($datos)->not->toHaveKey('hallazgo_no_suspendido')
        ->and($datos)->not->toHaveKey('motivo_no_verificado')
        ->and($datos)->not->toHaveKey('fotos_no_ejecucion')
        ->and($datos)->not->toHaveKey('hablo_con_usuario')
        ->and($reporte->observaciones)->toBe('Sin novedad')
        ->and($orden->fresh()->estado)->toBe(EstadoOrden::EnRevision);
});

it('con sonda las series y la foto de la sonda y del CAPS son opcionales', function () {
    Mail::fake();
    [$user, $orden] = suspensionesContexto();

    crearSuspension($user, $orden, camposSuspendido(['metodo_suspension' => 'sonda_cts']));

    $datos = datosDelReporte($orden);

    expect($datos['metodo_suspension'])->toBe('sonda_cts')
        ->and($datos['serie_sonda'] ?? null)->toBeNull()
        ->and($datos['serie_caps'] ?? null)->toBeNull()
        ->and($datos['fotos_dispositivo'] ?? [])->toBeEmpty()
        ->and($orden->fresh()->estado)->toBe(EstadoOrden::EnRevision);
});

it('con taponamiento no pide series ni fotos de la sonda', function () {
    Mail::fake();
    [$user, $orden] = suspensionesContexto();

    crearSuspension($user, $orden, camposSuspendido(['metodo_suspension' => 'taponamiento_acometida']));

    $datos = datosDelReporte($orden);

    expect($datos['metodo_suspension'])->toBe('taponamiento_acometida')
        ->and($datos)->not->toHaveKey('serie_sonda')
        ->and($datos)->not->toHaveKey('fotos_dispositivo');
});

it('con acceso al medidor exige la lectura, los sellos y la foto de la lectura', function () {
    Mail::fake();
    [$user, $orden] = suspensionesContexto();

    Livewire::actingAs($user)
        ->test(ReporteCreate::class, ['orden' => $orden])
        ->fillForm([
            'categoria_campo' => 'comercial',
            'predio_verificado' => 1,
            'suspension_ejecutada' => 1,
            'metodo_suspension' => 'taponamiento_acometida',
            'hay_fuga_gas' => 0,
            'acceso_medidor' => 1,
            'quien_atiende' => 'nadie',
            'fotos_fachada' => fotosSuspensiones('f'),
        ])
        ->call('submit')
        ->assertHasFormErrors([
            'lectura_medidor' => 'required',
            'estado_sellos' => 'required',
            'fotos_lectura' => 'required',
            'fotos_suspension' => 'required',
        ]);
});

it('sin acceso al medidor exige el motivo, no pregunta por la suspensión y no guarda datos del medidor', function () {
    Mail::fake();
    [$user, $orden] = suspensionesContexto();
    $sinAcceso = [
        'categoria_campo' => 'residencial',
        'predio_verificado' => 1,
        'acceso_medidor' => 0,
        'hay_fuga_gas' => 0,
        'quien_atiende' => 'nadie',
        'fotos_fachada' => fotosSuspensiones('f'),
    ];

    Livewire::actingAs($user)
        ->test(ReporteCreate::class, ['orden' => $orden])
        ->fillForm($sinAcceso)
        ->assertSee('¿Por qué no tuviste acceso?')
        ->assertDontSee('¿El servicio está suspendido al momento de la visita?')
        ->call('submit')
        ->assertHasFormErrors(['motivo_sin_acceso' => 'required'])
        ->assertHasNoFormErrors(['suspension_ejecutada', 'lectura_medidor', 'fotos_lectura', 'fotos_medidor', 'fotos_suspension', 'fotos_no_ejecucion']);

    crearSuspension($user, $orden, [...$sinAcceso, 'motivo_sin_acceso' => 'rejas_nadie_atendio']);

    $datos = datosDelReporte($orden);

    expect($datos['acceso_medidor'])->toBeFalse()
        ->and($datos['motivo_sin_acceso'])->toBe('rejas_nadie_atendio')
        ->and($datos['hay_fuga_gas'])->toBeFalse()
        ->and($datos)->not->toHaveKey('suspension_ejecutada')
        ->and($datos)->not->toHaveKey('lectura_medidor')
        ->and($datos)->not->toHaveKey('estado_sellos')
        ->and($datos)->not->toHaveKey('fotos_lectura')
        ->and($datos)->not->toHaveKey('fotos_medidor');
});

it('una respuesta de suspensión no sobrevive si el auditor cambia a sin acceso al medidor', function () {
    Mail::fake();
    [$user, $orden] = suspensionesContexto();

    crearSuspension($user, $orden, camposSuspendido([
        'metodo_suspension' => 'taponamiento_acometida',
        'acceso_medidor' => 0,
        'motivo_sin_acceso' => 'medidor_dentro_predio',
    ]));

    $datos = datosDelReporte($orden);

    expect($datos)->not->toHaveKey('suspension_ejecutada')
        ->and($datos)->not->toHaveKey('metodo_suspension')
        ->and($datos)->not->toHaveKey('fotos_suspension')
        ->and($datos['motivo_sin_acceso'])->toBe('medidor_dentro_predio');
});

it('si no pudo verificar el predio exige motivo, detalle y una sola foto del lugar, y no guarda las demás respuestas', function () {
    Mail::fake();
    [$user, $orden] = suspensionesContexto();

    Livewire::actingAs($user)
        ->test(ReporteCreate::class, ['orden' => $orden])
        ->fillForm(['categoria_campo' => 'comercial', 'predio_verificado' => 0, 'motivo_no_verificado' => 'predio_cerrado'])
        ->assertSee('Foto de la fachada cerrada')
        ->assertDontSee('Evidencia fotográfica de lo encontrado')
        ->fillForm(['motivo_no_verificado' => null])
        ->call('submit')
        ->assertHasFormErrors([
            'motivo_no_verificado' => 'required',
            'detalle_no_verificado' => 'required',
            'fotos_fachada' => 'required',
        ])
        ->assertHasNoFormErrors(['fotos_no_ejecucion']);

    crearSuspension($user, $orden, [
        ...camposSuspendido(['metodo_suspension' => 'taponamiento_acometida', 'fotos_no_ejecucion' => fotosSuspensiones('n')]),
        ...camposNoVerificado(),
    ]);

    $datos = datosDelReporte($orden);

    expect($datos['predio_verificado'])->toBeFalse()
        ->and($datos['motivo_no_verificado'])->toBe('predio_cerrado')
        ->and($datos['fotos_fachada'])->toHaveCount(1)
        ->and($datos)->not->toHaveKey('fotos_no_ejecucion')
        ->and($datos)->not->toHaveKey('suspension_ejecutada')
        ->and($datos)->not->toHaveKey('lectura_medidor')
        ->and($datos)->not->toHaveKey('quien_atiende')
        ->and($datos)->not->toHaveKey('fotos_suspension');
});

it('el título de la foto cambia al elegir el motivo y la foto siempre es obligatoria', function () {
    [$user, $orden] = suspensionesContexto();

    Livewire::actingAs($user)
        ->test(ReporteCreate::class, ['orden' => $orden])
        ->fillForm(['predio_verificado' => 0])
        ->assertSee('Foto del lugar visitado')
        ->assertDontSee('Fotos de la fachada')
        ->assertSeeHtml('wire:model.live="data.motivo_no_verificado"')
        ->fillForm(['motivo_no_verificado' => 'no_ubico_direccion'])
        ->assertSee('Foto de la calle o del punto donde debería estar el predio')
        ->fillForm(['motivo_no_verificado' => 'riesgo_sitio', 'detalle_no_verificado' => 'Riña en la cuadra'])
        ->assertSee('Foto del sitio')
        ->call('submit')
        ->assertHasFormErrors(['fotos_fachada' => 'required']);
});

it('con acceso al medidor exige las fotos de los sellos y del estado del medidor', function () {
    [$user, $orden] = suspensionesContexto();

    Livewire::actingAs($user)
        ->test(ReporteCreate::class, ['orden' => $orden])
        ->fillForm(camposSuspendido(['metodo_suspension' => 'taponamiento_acometida', 'fotos_medidor' => []]))
        ->call('submit')
        ->assertHasFormErrors(['fotos_medidor' => 'required']);
});

it('si el servicio no está suspendido exige qué encontró y la evidencia', function () {
    Mail::fake();
    [$user, $orden] = suspensionesContexto();

    Livewire::actingAs($user)
        ->test(ReporteCreate::class, ['orden' => $orden])
        ->fillForm(camposNoSuspendido(['hallazgo_no_suspendido' => null, 'detalle_hallazgo' => null, 'fotos_no_ejecucion' => []]))
        ->call('submit')
        ->assertHasFormErrors([
            'hallazgo_no_suspendido' => 'required',
            'detalle_hallazgo' => 'required',
            'fotos_no_ejecucion' => 'required',
        ]);

    crearSuspension($user, $orden, camposNoSuspendido());

    $datos = datosDelReporte($orden);

    expect($datos['suspension_ejecutada'])->toBeFalse()
        ->and($datos['hallazgo_no_suspendido'])->toBe('reconectado')
        ->and($datos)->not->toHaveKey('metodo_suspension')
        ->and($datos)->not->toHaveKey('fotos_suspension')
        ->and($datos)->not->toHaveKey('era_posible_ejecutar');
});

it('cuando el técnico reportó que no ejecutó, muestra su motivo y pregunta si era posible ejecutarla', function () {
    Mail::fake();
    [$user, $orden] = suspensionesContexto();
    $orden = conRegistroDelTecnico($orden, [
        'suspension_ejecutada' => false,
        'motivo_no_ejecucion' => 'redes_terraza',
        'justificacion' => 'Las redes van por la terraza',
    ]);

    Livewire::actingAs($user)
        ->test(ReporteCreate::class, ['orden' => $orden])
        ->assertSee('Redes por terraza')
        ->assertSee('Las redes van por la terraza')
        ->fillForm(camposNoSuspendido(['hallazgo_no_suspendido' => null, 'detalle_hallazgo' => null]))
        ->call('submit')
        ->assertHasFormErrors(['era_posible_ejecutar' => 'required', 'detalle_posible_ejecutar' => 'required'])
        ->assertHasNoFormErrors(['hallazgo_no_suspendido']);

    crearSuspension($user, $orden, camposNoSuspendido([
        'era_posible_ejecutar' => 1,
        'detalle_posible_ejecutar' => 'El medidor está en la fachada',
    ]));

    $datos = datosDelReporte($orden);

    expect($datos['era_posible_ejecutar'])->toBeTrue()
        ->and($datos['detalle_posible_ejecutar'])->toBe('El medidor está en la fachada')
        ->and($datos)->not->toHaveKey('hallazgo_no_suspendido');
});

it('la entrevista al usuario es opcional y respeta cuando no fue posible hablar', function () {
    Mail::fake();
    [$user, $orden] = suspensionesContexto();

    Livewire::actingAs($user)
        ->test(ReporteCreate::class, ['orden' => $orden])
        ->fillForm(camposSuspendido(['metodo_suspension' => 'taponamiento_acometida', 'quien_atiende' => 'titular', 'hablo_con_usuario' => 0]))
        ->call('submit')
        ->assertHasFormErrors(['motivo_sin_entrevista' => 'required']);

    crearSuspension($user, $orden, camposSuspendido([
        'metodo_suspension' => 'taponamiento_acometida',
        'quien_atiende' => 'titular',
        'hablo_con_usuario' => 0,
        'motivo_sin_entrevista' => 'hostil',
        'confirma_visita_tecnico' => 'si',
    ]));

    $datos = datosDelReporte($orden);

    expect($datos['motivo_sin_entrevista'])->toBe('hostil')
        ->and($datos)->not->toHaveKey('confirma_visita_tecnico');

    [$user2, $orden2] = suspensionesContexto();
    crearSuspension($user2, $orden2, camposSuspendido([
        'metodo_suspension' => 'taponamiento_acometida',
        'quien_atiende' => 'familiar',
        'hablo_con_usuario' => 1,
        'confirma_visita_tecnico' => 'no',
    ]));

    $datos2 = datosDelReporte($orden2);

    expect($datos2['confirma_visita_tecnico'])->toBe('no')
        ->and($datos2['dejaron_aviso'] ?? null)->toBeNull()
        ->and($datos2)->not->toHaveKey('motivo_sin_entrevista');
});

it('guarda la medición de la fuga solo si hay fuga', function () {
    Mail::fake();
    [$user, $orden] = suspensionesContexto();

    crearSuspension($user, $orden, camposSuspendido([
        'metodo_suspension' => 'taponamiento_acometida',
        'hay_fuga_gas' => 1,
        'medicion_fuga' => '40 ppm',
    ]));

    expect(datosDelReporte($orden)['medicion_fuga'])->toBe('40 ppm');

    [$user2, $orden2] = suspensionesContexto();
    crearSuspension($user2, $orden2, camposSuspendido(['metodo_suspension' => 'taponamiento_acometida', 'medicion_fuga' => '40 ppm']));

    expect(datosDelReporte($orden2))->not->toHaveKey('medicion_fuga');
});

it('pide al menos una foto de la fachada', function () {
    Mail::fake();
    [$user, $orden] = suspensionesContexto();

    Livewire::actingAs($user)
        ->test(ReporteCreate::class, ['orden' => $orden])
        ->fillForm(camposSuspendido(['metodo_suspension' => 'taponamiento_multifamiliar', 'fotos_fachada' => []]))
        ->call('submit')
        ->assertHasFormErrors(['fotos_fachada' => 'required']);

    expect(reportes::where('orden_job_id', $orden->id)->exists())->toBeFalse();
});

it('descarta referencias temporales de livewire en todos los grupos de fotos', function () {
    Mail::fake();
    [$user, $orden] = suspensionesContexto();

    crearSuspension($user, $orden, camposSuspendido([
        'metodo_suspension' => 'taponamiento_acometida',
        'fotos_fachada' => [...fotosSuspensiones('f', 2), 'livewire-file:abc'],
        'fotos_lectura' => [...fotosSuspensiones('l'), 'livewire-file:ghi'],
        'fotos_medidor' => [...fotosSuspensiones('m'), 'livewire-file:def'],
    ]));

    $datos = datosDelReporte($orden);

    expect($datos['fotos_fachada'])->toBe(fotosSuspensiones('f', 2))
        ->and($datos['fotos_lectura'])->toBe(fotosSuspensiones('l'))
        ->and($datos['fotos_medidor'])->toBe(fotosSuspensiones('m'));
});

it('edita un reporte cargando el estado guardado y limpia lo que deja de aplicar', function () {
    Mail::fake();
    [$user, $orden] = suspensionesContexto(EstadoOrden::Rechazada);

    $reporte = reportes::create([
        'orden_job_id' => $orden->id,
        'personals_id' => $user->personals_id,
        'numero_orden' => $orden->numero_orden,
        'requiere_correccion' => true,
        'datos_servicio' => camposSuspendido(['predio_verificado' => true, 'suspension_ejecutada' => true, 'metodo_suspension' => 'sonda_cts', 'serie_sonda' => '111', 'serie_caps' => '222']),
    ]);

    Livewire::actingAs($user)
        ->test(ReporteEdit::class, ['orden' => $orden])
        ->assertSet('data.categoria_campo', 'residencial')
        ->assertSet('data.metodo_suspension', 'sonda_cts')
        ->assertSet('data.serie_sonda', '111')
        ->assertSet('data.lectura_medidor', '123.45')
        ->fillForm([
            'suspension_ejecutada' => 0,
            'hallazgo_no_suspendido' => 'nunca_suspendido',
            'detalle_hallazgo' => 'No hay sonda',
            'fotos_no_ejecucion' => fotosSuspensiones('n', 2),
            'observaciones' => 'Corregido',
        ])
        ->call('submit')
        ->assertHasNoFormErrors();

    $reporte->refresh();
    $datos = $reporte->datos_servicio;

    expect($reporte->requiere_correccion)->toBeFalse()
        ->and($datos['suspension_ejecutada'])->toBeFalse()
        ->and($datos['hallazgo_no_suspendido'])->toBe('nunca_suspendido')
        ->and($datos['fotos_no_ejecucion'])->toHaveCount(2)
        ->and($datos['lectura_medidor'])->toBe('123.45')
        ->and($datos)->not->toHaveKey('metodo_suspension')
        ->and($datos)->not->toHaveKey('serie_sonda')
        ->and($datos)->not->toHaveKey('fotos_suspension')
        ->and($reporte->observaciones)->toBe('Corregido')
        ->and($orden->fresh()->estado)->toBe(EstadoOrden::EnRevision);
});

it('no muestra la lectura de referencia al auditor y guarda aunque la lectura registrada no coincida', function () {
    Mail::fake();
    [$user, $orden] = suspensionesContexto();
    $orden->forceFill(['lectura_referencia' => '987.65'])->save();

    Livewire::actingAs($user)
        ->test(ReporteCreate::class, ['orden' => $orden->fresh()])
        ->fillForm(camposSuspendido(['metodo_suspension' => 'taponamiento_acometida']))
        ->assertDontSee('Lectura de referencia')
        ->assertDontSee('987.65')
        ->call('submit')
        ->assertHasNoFormErrors();

    expect(datosDelReporte($orden)['lectura_medidor'])->toBe('123.45');
});

it('no muestra la serie de referencia del medidor al auditor', function () {
    [$user, $orden] = suspensionesContexto();
    $orden->forceFill(['serie_medidor_referencia' => '981797'])->save();

    Livewire::actingAs($user)
        ->test(ReporteCreate::class, ['orden' => $orden->fresh()])
        ->fillForm(['predio_verificado' => 1, 'acceso_medidor' => 1])
        ->assertSee('Serie del medidor encontrado')
        ->assertDontSee('981797');
});

it('muestra los datos y comentarios de la orden en crear y editar', function () {
    [$user, $orden] = suspensionesContexto(EstadoOrden::Rechazada);
    $orden->forceFill([
        'cliente' => 'Maria Perez',
        'direccion' => 'Calle 10 # 5-20',
        'barrio' => 'Villa Sol',
        'comentario_usuario' => 'Suspender por mora acumulada',
        'comentario_tecnico' => 'Medidor en patio trasero',
    ])->save();

    Livewire::actingAs($user)
        ->test(ReporteCreate::class, ['orden' => $orden->fresh()])
        ->assertSee('Maria Perez')
        ->assertSee('Calle 10 # 5-20')
        ->assertSee('Villa Sol')
        ->assertSee('Observaciones / indicaciones del coordinador')
        ->assertSee('Suspender por mora acumulada')
        ->assertSee('Medidor en patio trasero')
        ->assertSeeHtml('data-test="info-orden-suspension"')
        ->assertSeeHtml('<span class="block sm:inline" data-test="cliente-encabezado">Maria Perez</span>')
        ->assertSeeInOrder(['Contrato', 'Nombre del Técnico', 'Nombre del Usuario', 'Dirección', 'Barrio / Municipio']);

    reportes::create([
        'orden_job_id' => $orden->id,
        'personals_id' => $user->personals_id,
        'numero_orden' => $orden->numero_orden,
        'requiere_correccion' => true,
        'datos_servicio' => ['categoria_campo' => 'residencial', 'predio_verificado' => false],
    ]);

    Livewire::actingAs($user)
        ->test(ReporteEdit::class, ['orden' => $orden->fresh()])
        ->assertSee('Maria Perez')
        ->assertSeeHtml('<span class="block sm:inline" data-test="cliente-encabezado">Maria Perez</span>')
        ->assertSee('Suspender por mora acumulada')
        ->assertSee('Medidor en patio trasero');
});

it('muestra las actividades asignadas y guarda lo que respondió el auditor', function () {
    Mail::fake();
    [$user, $orden] = suspensionesContexto();
    $orden->forceFill(['actividades' => [['descripcion' => 'Verificar el sello del medidor']]])->save();

    $formulario = Livewire::actingAs($user)
        ->test(ReporteCreate::class, ['orden' => $orden->fresh()])
        ->assertSee('Actividades asignadas')
        ->assertSee('Lo que hiciste o encontraste');

    expect(collect($formulario->get('data.actividades'))->first()['descripcion_orden'])->toBe('Verificar el sello del medidor');

    $formulario
        ->fillForm([
            ...camposSuspendido(['metodo_suspension' => 'taponamiento_acometida']),
            'actividades' => [['descripcion_orden' => 'Verificar el sello del medidor', 'actividades' => 'El sello está completo']],
        ])
        ->call('submit')
        ->assertHasNoFormErrors();

    $actividad = collect(reportes::where('orden_job_id', $orden->id)->firstOrFail()->actividades)->first();

    expect($actividad['actividades'])->toBe('El sello está completo')
        ->and($actividad['descripcion_orden'])->toBe('Verificar el sello del medidor');
});

it('sin actividades asignadas no muestra esa sección', function () {
    [$user, $orden] = suspensionesContexto();

    Livewire::actingAs($user)
        ->test(ReporteCreate::class, ['orden' => $orden])
        ->assertDontSee('Actividades asignadas')
        ->assertSee('2. Verificación del predio')
        ->assertDontSee('3. Verificación del predio');
});

it('en el celular el formulario usa todo el ancho y los botones de enviar y cancelar son anchos', function () {
    [$user, $orden] = suspensionesContexto();

    Livewire::actingAs($user)
        ->test(ReporteCreate::class, ['orden' => $orden])
        ->assertSeeHtml('data-test="contenedor-formulario"')
        ->assertSeeHtml('data-test="acciones-formulario"')
        ->assertSeeHtml('w-full sm:w-auto');
});

it('conserva anomalías, sellos y elementos rotos con acceso al medidor', function () {
    Mail::fake();
    [$user, $orden] = suspensionesContexto();

    $anomalias = [
        TipoAnomalia::create(['nombre' => 'Vidrio roto', 'activo' => true, 'company_id' => $user->company_id])->id,
        TipoAnomalia::create(['nombre' => 'Sello violado', 'activo' => true, 'company_id' => $user->company_id])->id,
    ];

    crearSuspension($user, $orden, camposNoSuspendido([
        'acceso_medidor' => 1,
        'lectura_medidor' => '55',
        'estado_sellos' => 'rotos',
        'anomalias_medidor' => $anomalias,
        'condicion_sellos' => 'Violados',
        'elementos_rotos' => 'Regulador',
        'fotos_lectura' => fotosSuspensiones('l'),
        'fotos_medidor' => fotosSuspensiones('m'),
    ]));

    $datos = datosDelReporte($orden);

    expect($datos['anomalias_medidor'])->toBe($anomalias)
        ->and($datos['estado_sellos'])->toBe('rotos')
        ->and($datos['condicion_sellos'])->toBe('Violados')
        ->and($datos['elementos_rotos'])->toBe('Regulador')
        ->and($datos['lectura_medidor'])->toBe('55');
});

it('el select de anomalías solo ofrece las del catálogo activas', function () {
    [$user, $orden] = suspensionesContexto();
    TipoAnomalia::create(['nombre' => 'Activa X', 'activo' => true, 'company_id' => $user->company_id]);
    TipoAnomalia::create(['nombre' => 'Inactiva X', 'activo' => false, 'company_id' => $user->company_id]);

    Livewire::actingAs($user)
        ->test(ReporteCreate::class, ['orden' => $orden])
        ->fillForm(['predio_verificado' => 1, 'acceso_medidor' => 1])
        ->assertSee('Activa X')
        ->assertDontSee('Inactiva X');
});

it('edita guardando y cargando el array de anomalías', function () {
    Mail::fake();
    [$user, $orden] = suspensionesContexto(EstadoOrden::Rechazada);
    $a = TipoAnomalia::create(['nombre' => 'Anom A', 'activo' => true, 'company_id' => $user->company_id])->id;
    $b = TipoAnomalia::create(['nombre' => 'Anom B', 'activo' => true, 'company_id' => $user->company_id])->id;

    $reporte = reportes::create([
        'orden_job_id' => $orden->id,
        'personals_id' => $user->personals_id,
        'numero_orden' => $orden->numero_orden,
        'requiere_correccion' => true,
        'datos_servicio' => camposSuspendido(['predio_verificado' => true, 'suspension_ejecutada' => true, 'acceso_medidor' => true, 'metodo_suspension' => 'taponamiento_acometida', 'anomalias_medidor' => [$a]]),
    ]);

    Livewire::actingAs($user)
        ->test(ReporteEdit::class, ['orden' => $orden])
        ->assertSet('data.anomalias_medidor', [$a])
        ->fillForm(['anomalias_medidor' => [$a, $b]])
        ->call('submit')
        ->assertHasNoFormErrors();

    expect($reporte->fresh()->datos_servicio['anomalias_medidor'])->toBe([$a, $b]);
});

it('en una orden de Survey123 muestra la OT original y oculta los datos que no vienen', function () {
    [$user, $orden] = suspensionesContexto();
    $registro = SurveyRegistro::factory()->create([
        'company_id' => $orden->company_id,
        'orden_trabajo' => '319898201',
    ]);
    $orden->forceFill([
        'survey_registro_id' => $registro->id,
        'cliente' => null, 'barrio' => null, 'direccion' => null,
        'comentario_usuario' => null, 'comentario_tecnico' => null,
    ])->save();

    Livewire::actingAs($user)
        ->test(ReporteCreate::class, ['orden' => $orden->fresh()])
        ->assertSee('OT original')
        ->assertDontSee('técnico de la visita')
        ->assertDontSee('Número de orden')
        ->assertSee('319898201')
        ->assertDontSee('Nombre del Usuario')
        ->assertDontSee('Barrio / Municipio')
        ->assertDontSee('Observaciones / indicaciones del coordinador')
        ->assertSee('Contrato');
});

it('en una orden normal sigue mostrando un guion cuando no hay dato', function () {
    [$user, $orden] = suspensionesContexto();
    $orden->forceFill(['cliente' => null, 'barrio' => null])->save();

    Livewire::actingAs($user)
        ->test(ReporteCreate::class, ['orden' => $orden->fresh()])
        ->assertSee('Nombre del Usuario')
        ->assertDontSee('OT original');
});

it('el formulario del auditor no pide la foto del IVT', function () {
    [$user, $orden] = suspensionesContexto();

    Livewire::actingAs($user)
        ->test(ReporteCreate::class, ['orden' => $orden->fresh()])
        ->fillForm(['predio_verificado' => 1, 'suspension_ejecutada' => 1])
        ->assertDontSee('IVT');
});

it('el formulario del auditor no pide URLs de evidencia', function () {
    [$user, $orden] = suspensionesContexto();

    Livewire::actingAs($user)
        ->test(ReporteCreate::class, ['orden' => $orden->fresh()])
        ->assertDontSee('URLs de evidencia');
});
