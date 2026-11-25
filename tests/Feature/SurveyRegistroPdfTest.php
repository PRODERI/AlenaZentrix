<?php

use App\Enums\ConclusionAuditoria;
use App\Models\Company;
use App\Models\OrdenJob;
use App\Models\reportes;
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
    expect(max($tamano[0], $tamano[1]))->toBeLessThanOrEqual(1200);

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

    expect($firma['nombre'])->toBe($auditor->fullName())
        ->and($firma['email'])->toBe($auditor->email)
        ->and($firma['email'])->not->toBe($otro->email);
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
