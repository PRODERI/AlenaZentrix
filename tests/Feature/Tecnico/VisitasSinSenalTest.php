<?php

use App\Enums\EstadoOrden;
use App\Enums\TipoServicio;
use App\Models\Company;
use App\Models\OrdenJob;
use App\Models\personals;
use App\Models\reportes;
use App\Models\SurveyRegistro;
use App\Models\User;
use Database\Seeders\PermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(PermissionsSeeder::class);
    Mail::fake();
});

function sinSenalAuditor(string $rol = 'Lector'): User
{
    $personal = personals::create([
        'tipo_documento' => 'CC',
        'numero_documento' => fake()->unique()->numerify('##########'),
        'nombres' => 'Ana',
        'apellidos' => 'Auditora',
        'telefono' => '3000000000',
        'cargo' => 'Auditor',
    ]);

    $usuario = User::create([
        'personals_id' => $personal->id,
        'email' => fake()->unique()->safeEmail(),
        'email_verified_at' => now(),
        'password' => Hash::make('password'),
        'estado' => true,
        'company_id' => Company::factory()->create()->id,
    ]);
    $usuario->assignRole($rol);

    return $usuario;
}

function sinSenalVisita(User $auditor, array $atributos = []): OrdenJob
{
    return OrdenJob::factory()->create([
        'company_id' => $auditor->company_id,
        'personals_id' => $auditor->personals_id,
        'tipo_servicio' => TipoServicio::AuditoriaCampo->value,
        'tipo_auditoria_campo' => 'visita_calidad_suspensiones',
        'estado' => EstadoOrden::Asignada->value,
        ...$atributos,
    ]);
}

/** Respuestas de una visita con el predio verificado, el servicio suspendido y acceso al medidor. */
function sinSenalDatosSuspendido(OrdenJob $orden, array $extra = []): array
{
    $foto = fn (string $nombre): string => "reportes/{$orden->numero_orden}/{$nombre}.jpg";

    return [
        'categoria_campo' => 'residencial',
        'predio_verificado' => true,
        'suspension_ejecutada' => true,
        'metodo_suspension' => 'taponamiento_acometida',
        'hay_fuga_gas' => false,
        'acceso_medidor' => true,
        'lectura_medidor' => '123.45',
        'estado_sellos' => 'integros',
        'quien_atiende' => 'nadie',
        'observaciones' => 'Sin novedad',
        'fotos_fachada' => [$foto('fachada')],
        'fotos_lectura' => [$foto('lectura')],
        'fotos_suspension' => [$foto('suspension')],
        'fotos_medidor' => [$foto('medidor')],
        ...$extra,
    ];
}

function sinSenalEnviar(User $auditor, OrdenJob $orden, array $datos, ?string $envioId = null): TestResponse
{
    return test()->actingAs($auditor)->postJson(route('tecnico.sin-senal.enviar', $orden), [
        'envio_id' => $envioId ?? (string) Str::uuid(),
        'datos' => $datos,
        'latitud' => '10.391',
        'longitud' => '-75.479',
    ]);
}

test('el auditor abre la página sin señal y la página no trae datos de clientes', function () {
    $auditor = sinSenalAuditor();
    sinSenalVisita($auditor, ['cliente' => 'ERICA PATRICIA JIMENEZ']);

    $this->actingAs($auditor)->get(route('tecnico.sin-senal.pagina'))
        ->assertOk()
        ->assertSee('data-test="sin-senal"', false)
        ->assertDontSee('ERICA PATRICIA JIMENEZ');
});

test('quien no reporta visitas no puede usar el modo sin señal', function () {
    $coordinador = sinSenalAuditor('Coordinador');

    $this->actingAs($coordinador)->get(route('tecnico.sin-senal.pagina'))->assertForbidden();
    $this->actingAs($coordinador)->getJson(route('tecnico.sin-senal.visitas'))->assertForbidden();
});

test('el menú y la etiqueta del modo sin señal solo aparecen para quien reporta visitas', function () {
    $auditor = sinSenalAuditor();

    $this->actingAs($auditor)->get(route('tecnico.mis-ordenes'))
        ->assertSee('data-test="enlace-sin-senal"', false)
        ->assertSee('<meta name="alena-sin-senal" content="'.$auditor->id.'">', false);
});

test('descarga solo las visitas de suspensiones pendientes del auditor, sin lo que reportó el técnico', function () {
    $auditor = sinSenalAuditor();
    $pendiente = sinSenalVisita($auditor, ['cliente' => 'ROSA PAJARO', 'direccion' => 'CL 30 KR 42', 'serie_medidor_referencia' => '998877']);
    $registro = SurveyRegistro::factory()->create([
        'company_id' => $auditor->company_id,
        'suspension_ejecutada' => true,
        'serie_medidor' => '554433',
        'lectura_medidor' => '7788',
        'metodo_suspension' => 'sonda_ips',
    ]);
    $pendiente->forceFill(['survey_registro_id' => $registro->id])->save();

    $completada = sinSenalVisita($auditor, ['estado' => EstadoOrden::Completada->value]);
    $otroSubtipo = sinSenalVisita($auditor, ['tipo_auditoria_campo' => 'visita_calidad_emergencia']);
    $deOtro = sinSenalVisita(sinSenalAuditor());
    $conReporte = sinSenalVisita($auditor, ['estado' => EstadoOrden::EnProgreso->value]);
    reportes::create(['orden_job_id' => $conReporte->id, 'numero_orden' => $conReporte->numero_orden, 'company_id' => $auditor->company_id]);

    $respuesta = $this->actingAs($auditor)->getJson(route('tecnico.sin-senal.visitas'))->assertOk();

    expect($respuesta->json('visitas'))->toHaveCount(1)
        ->and($respuesta->json('visitas.0.id'))->toBe((string) $pendiente->id)
        ->and($respuesta->json('visitas.0.cliente'))->toBe('ROSA PAJARO')
        ->and($respuesta->json('visitas.0.tecnico_ejecuto'))->toBeTrue()
        ->and($respuesta->json('visitas.0.exige_serie_medidor'))->toBeTrue()
        ->and($respuesta->json('catalogos.metodos'))->toHaveKey('sonda_ips');

    $json = $respuesta->getContent();
    expect($json)->not->toContain('998877')
        ->and($json)->not->toContain('554433')
        ->and($json)->not->toContain('7788')
        ->and($json)->not->toContain($completada->numero_orden)
        ->and($json)->not->toContain($otroSubtipo->numero_orden)
        ->and($json)->not->toContain($conReporte->numero_orden);
});

test('sube una foto a la carpeta de la orden', function () {
    Storage::fake('s3');
    $auditor = sinSenalAuditor();
    $orden = sinSenalVisita($auditor);

    $path = $this->actingAs($auditor)
        ->post(route('tecnico.sin-senal.fotos', $orden), ['foto' => UploadedFile::fake()->image('fachada.jpg')], ['Accept' => 'application/json'])
        ->assertCreated()
        ->json('path');

    expect($path)->toStartWith("reportes/{$orden->numero_orden}/");
    Storage::disk('s3')->assertExists($path);
});

test('no deja subir fotos ni enviar reportes a una orden de otro auditor', function () {
    Storage::fake('s3');
    $auditor = sinSenalAuditor();
    $ajena = sinSenalVisita(sinSenalAuditor());
    $ajena->forceFill(['company_id' => $auditor->company_id])->save();

    $this->actingAs($auditor)
        ->post(route('tecnico.sin-senal.fotos', $ajena), ['foto' => UploadedFile::fake()->image('f.jpg')], ['Accept' => 'application/json'])
        ->assertForbidden();

    sinSenalEnviar($auditor, $ajena, sinSenalDatosSuspendido($ajena))->assertForbidden();
});

test('recibe el reporte llenado sin señal, lo guarda como el formulario web y pasa la orden a revisión', function () {
    $auditor = sinSenalAuditor();
    $orden = sinSenalVisita($auditor);
    $envioId = (string) Str::uuid();

    sinSenalEnviar($auditor, $orden, sinSenalDatosSuspendido($orden, [
        'hallazgo_no_suspendido' => 'reconectado',
        'campo_inventado' => 'x',
    ]), $envioId)->assertCreated()->assertJson(['ya_recibido' => false]);

    $reporte = reportes::where('orden_job_id', $orden->id)->sole();
    $datos = $reporte->datos_servicio;

    expect($orden->fresh()->estado)->toBe(EstadoOrden::EnRevision)
        ->and($reporte->observaciones)->toBe('Sin novedad')
        ->and($reporte->personals_id)->toBe($auditor->personals_id)
        ->and($reporte->ubicacion?->latitud)->toBe('10.391')
        ->and($datos['predio_verificado'])->toBeTrue()
        ->and($datos['suspension_ejecutada'])->toBeTrue()
        ->and($datos['metodo_suspension'])->toBe('taponamiento_acometida')
        ->and($datos['lectura_medidor'])->toBe('123.45')
        ->and($datos['fotos_fachada'])->toBe(["reportes/{$orden->numero_orden}/fachada.jpg"])
        ->and($datos['envio_sin_senal_id'])->toBe($envioId)
        ->and($datos)->not->toHaveKey('hallazgo_no_suspendido')
        ->and($datos)->not->toHaveKey('campo_inventado')
        ->and($datos)->not->toHaveKey('observaciones');
});

test('reenviar el mismo envío no duplica el reporte', function () {
    $auditor = sinSenalAuditor();
    $orden = sinSenalVisita($auditor);
    $envioId = (string) Str::uuid();

    sinSenalEnviar($auditor, $orden, sinSenalDatosSuspendido($orden), $envioId)->assertCreated();
    sinSenalEnviar($auditor, $orden, sinSenalDatosSuspendido($orden), $envioId)->assertOk()->assertJson(['ya_recibido' => true]);

    expect(reportes::where('orden_job_id', $orden->id)->count())->toBe(1);
});

test('rechaza un envío distinto si la orden ya tiene reporte o ya no está pendiente', function () {
    $auditor = sinSenalAuditor();
    $orden = sinSenalVisita($auditor);
    sinSenalEnviar($auditor, $orden, sinSenalDatosSuspendido($orden))->assertCreated();

    sinSenalEnviar($auditor, $orden, sinSenalDatosSuspendido($orden))->assertStatus(409);

    $completada = sinSenalVisita($auditor, ['estado' => EstadoOrden::Completada->value]);
    sinSenalEnviar($auditor, $completada, sinSenalDatosSuspendido($completada))->assertStatus(409);
});

test('exige lo mismo que el formulario web según las respuestas', function (array $cambios, array $errores) {
    $auditor = sinSenalAuditor();
    $orden = sinSenalVisita($auditor, ['serie_medidor_referencia' => '998877']);

    $datos = array_filter(
        array_merge(sinSenalDatosSuspendido($orden, ['serie_medidor' => '998877']), $cambios),
        fn (mixed $valor): bool => $valor !== null,
    );

    sinSenalEnviar($auditor, $orden, $datos)->assertStatus(422)->assertJsonValidationErrors($errores);

    expect(reportes::where('orden_job_id', $orden->id)->exists())->toBeFalse();
})->with([
    'suspendido sin método ni fotos de la suspensión' => [['metodo_suspension' => null, 'fotos_suspension' => null], ['metodo_suspension', 'fotos_suspension']],
    'con acceso al medidor sin lectura, serie ni foto de la lectura' => [['lectura_medidor' => null, 'serie_medidor' => null, 'fotos_lectura' => null], ['lectura_medidor', 'serie_medidor', 'fotos_lectura']],
    'no suspendido sin hallazgo ni evidencia' => [['suspension_ejecutada' => false, 'metodo_suspension' => null], ['hallazgo_no_suspendido', 'detalle_hallazgo', 'fotos_no_ejecucion']],
    'alguien atendió y no se dice si se habló' => [['quien_atiende' => 'titular'], ['hablo_con_usuario']],
    'sin foto de la fachada' => [['fotos_fachada' => null], ['fotos_fachada']],
    'foto de otra orden' => [['fotos_fachada' => ['reportes/ODT-999999/x.jpg']], ['fotos_fachada.0']],
    'serie de la sonda con letras' => [['metodo_suspension' => 'sonda_cts', 'serie_sonda' => 'ABC'], ['serie_sonda']],
]);

test('con sonda acepta el reporte sin series ni fotos de la sonda', function () {
    $auditor = sinSenalAuditor();
    $orden = sinSenalVisita($auditor);

    sinSenalEnviar($auditor, $orden, sinSenalDatosSuspendido($orden, ['metodo_suspension' => 'sonda_ips']))->assertCreated();

    expect(reportes::where('orden_job_id', $orden->id)->sole()->datos_servicio['metodo_suspension'])->toBe('sonda_ips');
});

test('predio no verificado solo pide el motivo, la explicación y la foto del lugar', function () {
    $auditor = sinSenalAuditor();
    $orden = sinSenalVisita($auditor);
    $datos = [
        'categoria_campo' => 'comercial',
        'predio_verificado' => false,
        'motivo_no_verificado' => 'predio_cerrado',
        'detalle_no_verificado' => 'Nadie atendió',
        'fotos_fachada' => ["reportes/{$orden->numero_orden}/f.jpg"],
        'acceso_medidor' => true,
        'lectura_medidor' => '1',
    ];

    sinSenalEnviar($auditor, $orden, $datos)->assertCreated();

    $guardado = reportes::where('orden_job_id', $orden->id)->sole()->datos_servicio;

    expect($guardado['predio_verificado'])->toBeFalse()
        ->and($guardado['motivo_no_verificado'])->toBe('predio_cerrado')
        ->and($guardado)->not->toHaveKey('acceso_medidor')
        ->and($guardado)->not->toHaveKey('lectura_medidor');
});

test('cuando el técnico no ejecutó pide si era posible ejecutar y guarda las actividades de la orden', function () {
    $auditor = sinSenalAuditor();
    $orden = sinSenalVisita($auditor, ['actividades' => [['descripcion' => 'Revisar tapón']]]);
    $registro = SurveyRegistro::factory()->create(['company_id' => $auditor->company_id, 'suspension_ejecutada' => false]);
    $orden->forceFill(['survey_registro_id' => $registro->id])->save();

    $datos = sinSenalDatosSuspendido($orden, ['actividades' => [['descripcion_orden' => 'Cambiada', 'actividades' => 'Revisado']]]);

    sinSenalEnviar($auditor, $orden, $datos)->assertStatus(422)->assertJsonValidationErrors(['era_posible_ejecutar', 'detalle_posible_ejecutar']);

    sinSenalEnviar($auditor, $orden, [...$datos, 'era_posible_ejecutar' => true, 'detalle_posible_ejecutar' => 'Había acceso'])->assertCreated();

    $reporte = reportes::where('orden_job_id', $orden->id)->sole();

    expect($reporte->actividades)->toEqual([['descripcion_orden' => 'Revisar tapón', 'actividades' => 'Revisado']])
        ->and($reporte->datos_servicio['era_posible_ejecutar'])->toBeTrue();
});

test('el service worker abre la página sin señal guardada y la pantalla sin conexión la ofrece', function () {
    $sw = file_get_contents(public_path('sw.js'));
    $sinConexion = file_get_contents(public_path('offline.html'));

    expect($sw)->toContain("const PAGINA_SIN_SENAL = '/tecnico/sin-senal'")
        ->and($sw)->toContain("const CACHE_SIN_SENAL = 'alena-sin-senal-pagina'")
        ->and($sinConexion)->toContain('href="/tecnico/sin-senal"')
        ->and(route('tecnico.sin-senal.pagina', absolute: false))->toBe('/tecnico/sin-senal');
});
