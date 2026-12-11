<?php

use App\Enums\ConclusionAuditoria;
use App\Enums\EstadoOrden;
use App\Models\Company;
use App\Models\OrdenJob;
use App\Models\reportes;
use App\Models\RevisionFotosIA;
use App\Models\SurveyAdjunto;
use App\Models\SurveyRegistro;
use App\Models\User;
use App\Services\survey123\AuditoriaSurveyRegistro;
use App\Services\survey123\DatosPdfAuditoria;
use App\Services\survey123\RegistradorDeDecision;
use Database\Seeders\PermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    ini_set('memory_limit', '512M');
    $this->seed(PermissionsSeeder::class);
    Storage::fake('s3');
});

/** @return array{0: User, 1: SurveyRegistro} */
function auditorConRegistroParaPdf(string $rol = 'Coordinador'): array
{
    $usuario = User::factory()->create();
    $usuario->assignRole($rol);

    $registro = SurveyRegistro::factory()->create(['company_id' => $usuario->company_id, 'orden_trabajo' => '4512']);
    app(AuditoriaSurveyRegistro::class)->auditarYGuardar($registro);

    return [$usuario, $registro->fresh()];
}

function fotoRealDelRegistro(SurveyRegistro $registro, string $campo, string $nombre, int $lado = 1600): SurveyAdjunto
{
    $imagen = imagecreatetruecolor($lado, (int) ($lado * 0.75));
    imagefilledrectangle($imagen, 0, 0, $lado, $lado, imagecolorallocate($imagen, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
    ob_start();
    imagejpeg($imagen);
    $contenido = ob_get_clean();
    imagedestroy($imagen);

    $ruta = "survey123/{$registro->id}/{$nombre}";
    Storage::disk('s3')->put($ruta, $contenido);

    return SurveyAdjunto::query()->create([
        'survey_registro_id' => $registro->id, 'attachment_id' => random_int(1, 10_000_000), 'campo' => $campo,
        'nombre' => $nombre, 'content_type' => 'image/jpeg', 'ruta' => $ruta, 'hash' => sha1($contenido.$nombre),
    ]);
}

test('descarga el PDF del registro', function () {
    [$usuario, $registro] = auditorConRegistroParaPdf();

    $respuesta = $this->actingAs($usuario)->get(route('operaciones.survey-auditoria.pdf', $registro));

    $respuesta->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($respuesta->headers->get('content-disposition'))->toContain('auditoria-suspension-4512.pdf')
        ->and(str_starts_with($respuesta->getContent(), '%PDF'))->toBeTrue();
});

test('sin el permiso para ver órdenes no se descarga', function () {
    [$usuario, $registro] = auditorConRegistroParaPdf('Lector');

    $this->actingAs($usuario)->get(route('operaciones.survey-auditoria.pdf', $registro))->assertForbidden();
});

test('un invitado va al inicio de sesión', function () {
    [, $registro] = auditorConRegistroParaPdf();
    auth()->logout();

    $this->get(route('operaciones.survey-auditoria.pdf', $registro))->assertRedirect(route('login'));
});

test('el registro de otra empresa no se puede descargar', function () {
    [$usuario] = auditorConRegistroParaPdf();
    $ajeno = SurveyRegistro::factory()->create(['company_id' => Company::factory()->create()->id]);

    $this->actingAs($usuario)->get(route('operaciones.survey-auditoria.pdf', $ajeno))->assertNotFound();
});

test('incluye las fotos del disco y omite en silencio la que falta', function () {
    [$usuario, $registro] = auditorConRegistroParaPdf();
    fotoRealDelRegistro($registro, 'foto_fachada', 'fachada.jpg');
    fotoRealDelRegistro($registro, 'foto_medidor', 'medidor.jpg', 400);
    $perdida = fotoRealDelRegistro($registro, 'foto_ivt', 'ivt.jpg');
    Storage::disk('s3')->delete($perdida->ruta);

    $datos = app(DatosPdfAuditoria::class)->armar($registro);

    expect($datos['grupos'])->toHaveCount(2)
        ->and(collect($datos['grupos'])->pluck('titulo')->all())->not->toContain('IVT')
        ->and($datos['grupos'][0]['fotos'][0]['src'])->toStartWith('data:image/jpeg;base64,');

    $tamano = getimagesizefromstring(base64_decode(substr($datos['grupos'][0]['fotos'][0]['src'], strlen('data:image/jpeg;base64,'))));
    expect(max($tamano[0], $tamano[1]))->toBe(700);

    $this->actingAs($usuario)->get(route('operaciones.survey-auditoria.pdf', $registro))->assertOk();
});

test('sin decisión no hay firma ni decisión vigente y el PDF se descarga', function () {
    [$usuario, $registro] = auditorConRegistroParaPdf();

    $datos = app(DatosPdfAuditoria::class)->armar($registro);

    expect($datos['firma'])->toBeNull()->and($datos['ultimaDecision'])->toBeNull()->and($datos['decisiones'])->toBe([]);
    $this->actingAs($usuario)->get(route('operaciones.survey-auditoria.pdf', $registro))->assertOk();
});

test('con varias rondas lista el historial en orden y la vigente es la última', function () {
    [$usuario, $registro] = auditorConRegistroParaPdf();
    $servicio = app(RegistradorDeDecision::class);
    $servicio->registrar($registro, ConclusionAuditoria::AprobadaConCorrecciones, [['mensaje' => 'Subir la foto del medidor']], 'Revisar', $usuario->id);
    $servicio->registrar($registro->fresh(), ConclusionAuditoria::AprobadaTrasCorreccion, [], 'Quedó corregida', $usuario->id);

    $datos = app(DatosPdfAuditoria::class)->armar($registro->fresh());

    expect(collect($datos['decisiones'])->pluck('ronda')->all())->toBe([1, 2])
        ->and($datos['decisiones'][0]['correcciones'])->toBe(['Subir la foto del medidor'])
        ->and($datos['ultimaDecision']['conclusion'])->toBe('Se aprueba tras la corrección')
        ->and($datos['ultimaDecision']['color'])->toBe('success');

    $this->actingAs($usuario)->get(route('operaciones.survey-auditoria.pdf', $registro))->assertOk();
});

test('el firmante es quien guardó la decisión y no quien descarga', function () {
    [$auditor, $registro] = auditorConRegistroParaPdf();
    app(RegistradorDeDecision::class)->registrar($registro, ConclusionAuditoria::Aprobada, [], null, $auditor->id);

    $otro = User::factory()->create(['company_id' => $auditor->company_id]);
    $otro->assignRole('Coordinador');
    $this->actingAs($otro);

    $firma = app(DatosPdfAuditoria::class)->armar($registro->fresh())['firma'];

    expect($firma['nombre'])->toBe(mb_convert_case($auditor->fullName(), MB_CASE_TITLE, 'UTF-8'))
        ->and($firma['email'])->toBe($auditor->email)
        ->and($firma['email'])->not->toBe($otro->email);
});

test('en la firma el nombre va con la inicial de cada palabra en mayúscula', function () {
    [$auditor, $registro] = auditorConRegistroParaPdf();
    $auditor->personal->forceFill(['nombres' => 'breyner josé', 'apellidos' => 'ángel ANGARITA'])->save();
    app(RegistradorDeDecision::class)->registrar($registro, ConclusionAuditoria::Aprobada, [], null, $auditor->id);

    $datos = app(DatosPdfAuditoria::class)->armar($registro->fresh());

    expect($datos['firma']['nombre'])->toBe('Breyner José Ángel Angarita')
        ->and($datos['ultimaDecision']['auditor'])->toBe('Breyner José Ángel Angarita')
        ->and($datos['decisiones'][0]['auditor'])->toBe('Breyner José Ángel Angarita')
        ->and(view('pdf.auditoria-suspension', $datos)->render())->toContain('Breyner José Ángel Angarita');
});

test('si el firmante no tiene datos personales se muestra su correo tal cual', function () {
    [$auditor, $registro] = auditorConRegistroParaPdf();
    $auditor->forceFill(['personals_id' => null])->save();
    app(RegistradorDeDecision::class)->registrar($registro, ConclusionAuditoria::Aprobada, [], null, $auditor->id);

    expect(app(DatosPdfAuditoria::class)->armar($registro->fresh())['firma']['nombre'])->toBe($auditor->email);
});

test('las alertas de la revisión de fotos se listan con los hallazgos y suman en los contadores', function () {
    [$usuario, $registro] = auditorConRegistroParaPdf();
    RevisionFotosIA::query()->forceCreate([
        'survey_registro_id' => $registro->id, 'modelo' => 'gpt-prueba', 'detalle_imagen' => 'low', 'instrucciones_hash' => sha1('x'),
        'veredicto' => ['resumen' => 'Todo coincide.', 'hallazgos' => [['severidad' => 'alerta', 'detalle' => 'Foto 3 repite la Foto 1.']]],
        'con_observaciones' => false, 'fotos' => 3, 'tokens_entrada' => 10, 'tokens_salida' => 5,
    ]);

    $datos = app(DatosPdfAuditoria::class)->armar($registro->fresh());

    expect(collect($datos['hallazgos'])->last())->toBe(['severidad' => 'alerta', 'mensaje' => 'Foto 3 repite la Foto 1.', 'origen' => 'Revisión de fotos'])
        ->and($datos['totalAlertas'])->toBe((int) $registro->total_alertas + 1)
        ->and($datos['totalErrores'])->toBe((int) $registro->total_errores);

    $html = view('pdf.auditoria-suspension', $datos)->render();
    $seccionFotos = substr($html, strpos($html, 'REVISIÓN DE FOTOS'));
    expect(substr_count($html, 'Foto 3 repite la Foto 1.'))->toBe(1)
        ->and($seccionFotos)->not->toContain('Foto 3 repite la Foto 1.')
        ->and($seccionFotos)->toContain('Todo coincide.');

    $this->actingAs($usuario)->get(route('operaciones.survey-auditoria.pdf', $registro))->assertOk();
});

test('la revisión de fotos nombra cada foto por su campo y no por el número que le dio la IA', function () {
    [, $registro] = auditorConRegistroParaPdf();
    $adjunto = fn (string $campo) => SurveyAdjunto::query()->create([
        'survey_registro_id' => $registro->id, 'attachment_id' => random_int(1, 1_000_000_000), 'campo' => $campo, 'nombre' => "{$campo}.jpg",
    ]);
    $antes = $adjunto('foto_actividad1');
    $despues = $adjunto('foto_actividad3');
    $fachada1 = $adjunto('foto_fachada');
    $fachada2 = $adjunto('foto_fachada');

    RevisionFotosIA::query()->forceCreate([
        'survey_registro_id' => $registro->id, 'modelo' => 'gpt-prueba', 'detalle_imagen' => 'low', 'instrucciones_hash' => sha1('x'),
        'veredicto' => [
            'resumen' => 'Las fotos 1 y 2 se parecen.',
            'hallazgos' => [
                ['severidad' => 'alerta', 'detalle' => 'Foto 2 es una repetición de la Foto 1, ambas son actividad antes de la suspensión.'],
                ['severidad' => 'alerta', 'detalle' => 'Foto 4 (foto_fachada): está borrosa; la foto 3 se ve bien. Foto 9 no existe.'],
            ],
            'mapa_de_fotos' => [1 => $antes->id, 2 => $despues->id, 3 => $fachada1->id, 4 => $fachada2->id],
        ],
        'con_observaciones' => true, 'fotos' => 4, 'tokens_entrada' => 10, 'tokens_salida' => 5,
    ]);

    $datos = app(DatosPdfAuditoria::class)->armar($registro->fresh());
    $mensajes = collect($datos['hallazgos'])->where('origen', 'Revisión de fotos')->pluck('mensaje')->all();

    expect($mensajes)->toBe([
        'La foto «Actividad · después» es una repetición de la foto «Actividad · antes», ambas son actividad antes de la suspensión.',
        'La foto «Fachada 2»: está borrosa; la foto «Fachada 1» se ve bien. Foto 9 no existe.',
    ])->and($datos['revisionFotos']['resumen'])->toBe('Las fotos «Actividad · antes» y «Actividad · después» se parecen.');
});

test('el PDF no muestra el estado interno del registro', function () {
    [, $registro] = auditorConRegistroParaPdf();

    $html = view('pdf.auditoria-suspension', app(DatosPdfAuditoria::class)->armar($registro->fresh()))->render();

    expect($html)->toContain('ALERTAS')->not->toContain('>ESTADO<');
});

test('con más de 3 hallazgos el recuadro se compacta; con pocos se ve normal', function (int $cantidad, bool $compacto) {
    [, $registro] = auditorConRegistroParaPdf();
    $registro->forceFill(['hallazgos' => []])->save();
    RevisionFotosIA::query()->forceCreate([
        'survey_registro_id' => $registro->id, 'modelo' => 'gpt-prueba', 'detalle_imagen' => 'low', 'instrucciones_hash' => sha1('x'),
        'veredicto' => ['resumen' => 'R.', 'hallazgos' => collect(range(1, $cantidad))->map(fn (int $n): array => ['severidad' => 'alerta', 'detalle' => "Observación {$n}."])->all()],
        'con_observaciones' => true, 'fotos' => 1, 'tokens_entrada' => 10, 'tokens_salida' => 5,
    ]);

    $datos = app(DatosPdfAuditoria::class)->armar($registro->fresh());
    $html = view('pdf.auditoria-suspension', $datos)->render();

    expect($datos['hallazgos'])->toHaveCount($cantidad)
        ->and(str_contains($html, 'hallazgos-box hallazgos-compacto'))->toBe($compacto)
        ->and($html)->toContain("Observación {$cantidad}.");
})->with([
    'pocos' => [3, false],
    'muchos' => [4, true],
]);

test('la primera sección del PDF dice que son los datos registrados por el técnico', function () {
    [, $registro] = auditorConRegistroParaPdf();

    $html = view('pdf.auditoria-suspension', app(DatosPdfAuditoria::class)->armar($registro->fresh()))->render();

    expect($html)->toContain('1. DATOS REGISTRADOS POR EL TÉCNICO')->not->toContain('DATOS DEL REGISTRO');
});

test('arma la comparación del auditor desde el reporte de la visita', function () {
    [$usuario, $registro] = auditorConRegistroParaPdf();
    $orden = OrdenJob::factory()->create(['company_id' => $usuario->company_id, 'survey_registro_id' => $registro->id]);
    reportes::factory()->create([
        'orden_job_id' => $orden->id,
        'company_id' => $usuario->company_id,
        'resultado_comparacion' => 'no_conforme',
        'comparacion' => ['filas' => [
            ['campo' => 'serie', 'etiqueta' => 'Serie del medidor', 'critico' => true, 'reportado' => 'A1', 'encontrado' => 'B2', 'resultado' => 'no_coincide'],
            ['campo' => 'lectura', 'etiqueta' => 'Lectura', 'critico' => false, 'reportado' => '10', 'encontrado' => null, 'resultado' => 'sin_dato'],
        ]],
    ]);

    $visita = app(DatosPdfAuditoria::class)->armar($registro->fresh())['visita'];

    expect($visita['resultado'])->toBe('No conforme')
        ->and($visita['filas'][0])->toMatchArray(['variable' => 'Serie del medidor', 'coincide' => false])
        ->and($visita['filas'][1]['coincide'])->toBeNull();
});

test('muestra la conclusión final de la visita de campo cuando la orden se completó', function () {
    [$usuario, $registro] = auditorConRegistroParaPdf();
    $orden = OrdenJob::factory()->create([
        'company_id' => $usuario->company_id,
        'survey_registro_id' => $registro->id,
        'estado' => EstadoOrden::EnRevision,
    ]);
    reportes::factory()->create([
        'orden_job_id' => $orden->id,
        'company_id' => $usuario->company_id,
        'conclusion' => 'Se confirma la suspensión; la serie difiere por un error de digitación.',
    ]);
    $orden->update(['estado' => EstadoOrden::Completada, 'resultado' => 'positivo']);

    $datos = app(DatosPdfAuditoria::class)->armar($registro->fresh());
    $html = view('pdf.auditoria-suspension', $datos)->render();

    expect($datos['cierreVisita'])->toMatchArray([
        'resultado' => 'Positivo',
        'conclusion' => 'Se confirma la suspensión; la serie difiere por un error de digitación.',
    ])
        ->and($datos['cierreVisita']['fecha'])->not->toBeNull()
        ->and($html)->toContain('CONCLUSIÓN FINAL DE LA VISITA DE CAMPO')
        ->toContain('Resultado: Positivo')
        ->toContain('error de digitación');
});

test('sin completar la orden no aparece la conclusión final de la visita', function () {
    [$usuario, $registro] = auditorConRegistroParaPdf();
    $orden = OrdenJob::factory()->create([
        'company_id' => $usuario->company_id,
        'survey_registro_id' => $registro->id,
        'estado' => EstadoOrden::EnRevision,
    ]);
    reportes::factory()->create([
        'orden_job_id' => $orden->id,
        'company_id' => $usuario->company_id,
        'conclusion' => 'Borrador que todavía no se confirma.',
    ]);

    $datos = app(DatosPdfAuditoria::class)->armar($registro->fresh());

    expect($datos['cierreVisita'])->toBeNull()
        ->and(view('pdf.auditoria-suspension', $datos)->render())->not->toContain('CONCLUSIÓN FINAL DE LA VISITA DE CAMPO');
});

test('cada dato lleva el check de sus hallazgos: error, alerta, sin hallazgos o sin auditar', function () {
    [, $registro] = auditorConRegistroParaPdf();
    $registro->forceFill(['hallazgos' => [
        ['regla' => 'serie_medidor', 'severidad' => 'error', 'campo' => 'serie_medidor', 'mensaje' => 'Serie inválida.'],
        ['regla' => 'lectura', 'severidad' => 'alerta', 'campo' => 'lectura_medidor', 'mensaje' => 'Lectura rara.'],
        ['regla' => 'lectura', 'severidad' => 'error', 'campo' => 'lectura_medidor', 'mensaje' => 'Lectura en cero.'],
        ['regla' => 'ubicacion', 'severidad' => 'alerta', 'campo' => 'ubicacion', 'mensaje' => 'Punto repetido.'],
    ]])->save();

    $checks = app(DatosPdfAuditoria::class)->armar($registro->fresh())['checks'];

    expect($checks->dato('serie_medidor'))->toBe('error')
        ->and($checks->dato('lectura_medidor'))->toBe('error')
        ->and($checks->dato('ubicacion'))->toBe('alerta')
        ->and($checks->dato('tecnico'))->toBe('ok');

    $registro->forceFill(['auditado_en' => null])->save();
    expect(app(DatosPdfAuditoria::class)->armar($registro->fresh())['checks']->dato('serie_medidor'))->toBe('na');
});

test('las fotos repetidas, las reutilizadas y las que señala la revisión con IA marcan solo las fotos que nombran', function () {
    [, $registro] = auditorConRegistroParaPdf();
    $registro->forceFill(['suspension_ejecutada' => true])->save();
    $adjunto = fn (string $campo, ?string $hash = null) => SurveyAdjunto::query()->create([
        'survey_registro_id' => $registro->id, 'attachment_id' => random_int(1, 1_000_000_000), 'campo' => $campo,
        'nombre' => "{$campo}.jpg", 'hash' => $hash ?? sha1($campo),
    ]);
    $adjunto('foto_fachada');
    $adjunto('foto_medidor', 'misma');
    $adjunto('foto_ivt');
    $adjunto('foto_actividad1', 'misma');
    $adjunto('foto_actividad2');
    $adjunto('foto_actividad3', 'otra-visita');
    $otra = SurveyRegistro::factory()->create(['company_id' => $registro->company_id, 'orden_trabajo' => '7788']);
    SurveyAdjunto::query()->create(['survey_registro_id' => $otra->id, 'attachment_id' => 1, 'campo' => 'foto_fachada', 'nombre' => 'x.jpg', 'hash' => 'otra-visita']);

    $registro->forceFill(['hallazgos' => [
        ['regla' => 'fotos_repetidas', 'severidad' => 'error', 'campo' => 'fotos', 'mensaje' => 'La misma foto se usó en: Medidor y Actividad · antes.'],
        ['regla' => 'fotos_repetidas', 'severidad' => 'alerta', 'campo' => 'fotos', 'mensaje' => 'Se reutilizó una foto de la visita OT 7788.'],
    ]])->save();
    RevisionFotosIA::query()->forceCreate([
        'survey_registro_id' => $registro->id, 'modelo' => 'gpt-prueba', 'detalle_imagen' => 'low', 'instrucciones_hash' => sha1('x'),
        'veredicto' => ['resumen' => 'R.', 'hallazgos' => [['severidad' => 'alerta', 'detalle' => 'Foto 1 está borrosa.']], 'mapa_de_fotos' => [1 => SurveyAdjunto::query()->where('campo', 'foto_ivt')->value('id')]],
        'con_observaciones' => true, 'fotos' => 1, 'tokens_entrada' => 10, 'tokens_salida' => 5,
    ]);

    $datos = app(DatosPdfAuditoria::class)->armar($registro->fresh());
    $estados = collect($datos['checksDeFotos'])->pluck('estado', 'etiqueta')->all();

    expect($estados)->toMatchArray([
        'Fachada' => 'ok',
        'Medidor' => 'error',
        'IVT' => 'alerta',
        'Actividad · antes' => 'error',
        'Actividad · durante' => 'ok',
        'Actividad · después' => 'alerta',
    ])->and(collect($datos['checksDeFotos'])->firstWhere('etiqueta', 'Medidor')['cantidad'])->toBe(1);
});

test('el PDF ya no trae la tabla de fotos requeridas: las fotos van con su check en los datos del técnico', function () {
    [, $registro] = auditorConRegistroParaPdf();
    $registro->forceFill(['suspension_ejecutada' => true])->save();

    $html = view('pdf.auditoria-suspension', app(DatosPdfAuditoria::class)->armar($registro->fresh()))->render();

    expect($html)->not->toContain('FOTOS REQUERIDAS')
        ->toContain('<td class="subtitulo" colspan="6">FOTOS</td>')
        ->toContain('class="chk chk-')
        ->toContain('No aplica o sin auditar');
});

/** Guarda en el disco una foto JPEG de la visita de campo y devuelve su ruta. */
function fotoDeLaVisita(string $nombre, int $lado = 1600): string
{
    $imagen = imagecreatetruecolor($lado, (int) ($lado * 0.75));
    ob_start();
    imagejpeg($imagen);
    $contenido = ob_get_clean();
    imagedestroy($imagen);

    $ruta = "reportes/ODT-000001/{$nombre}";
    Storage::disk('s3')->put($ruta, $contenido);

    return $ruta;
}

test('incluye las fotos que tomó el auditor en la visita, agrupadas por tipo y reducidas', function () {
    [$usuario, $registro] = auditorConRegistroParaPdf();
    $orden = OrdenJob::factory()->create(['company_id' => $usuario->company_id, 'survey_registro_id' => $registro->id]);
    reportes::factory()->create([
        'orden_job_id' => $orden->id,
        'company_id' => $usuario->company_id,
        'datos_servicio' => [
            'fotos_fachada' => [fotoDeLaVisita('fachada.jpg')],
            'fotos_medidor' => [fotoDeLaVisita('medidor-1.jpg', 400), fotoDeLaVisita('medidor-2.jpg', 400)],
            'fotos_lectura' => ['reportes/ODT-000001/no-existe.jpg'],
        ],
        'imagenes' => [fotoDeLaVisita('extra.jpg', 400)],
    ]);

    $datos = app(DatosPdfAuditoria::class)->armar($registro->fresh());
    $fotos = collect($datos['fotosVisita']);

    expect($fotos->pluck('titulo')->all())->toBe(['Fachada', 'Medidor', 'Adicionales'])
        ->and(collect($fotos[1]['fotos'])->pluck('etiqueta')->all())->toBe(['Foto 1', 'Foto 2'])
        ->and($fotos[0]['fotos'][0]['src'])->toStartWith('data:image/jpeg;base64,');

    $tamano = getimagesizefromstring(base64_decode(substr($fotos[0]['fotos'][0]['src'], strlen('data:image/jpeg;base64,'))));
    expect(max($tamano[0], $tamano[1]))->toBe(700);

    $html = view('pdf.auditoria-suspension', $datos)->render();
    expect($html)->toContain('FOTOS DE LA VISITA DEL AUDITOR')
        ->and(substr_count($html, 'class="evidencia-tipo">Medidor<'))->toBe(2);

    $this->actingAs($usuario)->get(route('operaciones.survey-auditoria.pdf', $registro))->assertOk();
});

test('sin visita de campo o sin fotos del auditor no aparece la sección de fotos de la visita', function () {
    [$usuario, $registro] = auditorConRegistroParaPdf();

    $datos = app(DatosPdfAuditoria::class)->armar($registro->fresh());
    expect($datos['fotosVisita'])->toBe([])
        ->and(view('pdf.auditoria-suspension', $datos)->render())->not->toContain('FOTOS DE LA VISITA DEL AUDITOR');

    $orden = OrdenJob::factory()->create(['company_id' => $usuario->company_id, 'survey_registro_id' => $registro->id]);
    reportes::factory()->create(['orden_job_id' => $orden->id, 'company_id' => $usuario->company_id, 'datos_servicio' => [], 'imagenes' => null]);

    $datos = app(DatosPdfAuditoria::class)->armar($registro->fresh());
    expect($datos['fotosVisita'])->toBe([])
        ->and(view('pdf.auditoria-suspension', $datos)->render())->not->toContain('FOTOS DE LA VISITA DEL AUDITOR');
});
