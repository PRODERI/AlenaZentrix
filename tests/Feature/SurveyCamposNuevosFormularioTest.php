<?php

use App\Models\SurveyAdjunto;
use App\Models\SurveyRegistro;
use App\Services\survey123\AuditoriaSurveyRegistro;
use App\Services\survey123\Survey123Mapeador;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/** Campos del formulario actualizado el 24/11/2026: técnico en tres campos, método y series con alias nuevos. */
function metadatosFormularioNuevo(): array
{
    return [
        'objectIdField' => 'objectid',
        'globalIdField' => 'globalid',
        'editFieldsInfo' => ['editDateField' => 'EditDate', 'creationDateField' => 'CreationDate'],
        'fields' => [
            ['name' => 'objectid', 'alias' => 'ObjectID'],
            ['name' => 'globalid', 'alias' => 'GlobalID'],
            ['name' => 'nombre_tecnico', 'alias' => 'Nombre del Técnico'],
            ['name' => 'metodo_suspension', 'alias' => '¿Método de suspensión?', 'domain' => ['codedValues' => [
                ['code' => 'sonda_cts', 'name' => 'Sonda (Dispositivo CTS)'],
                ['code' => 'tapon_acometida', 'name' => 'Taponamiento de acometida'],
            ]]],
            ['name' => 'serie_sonda_reconexion', 'alias' => 'Serie de la sonda utilizada'],
            ['name' => 'serie_sonda_suspension', 'alias' => 'Serie de la sonda utilizada'],
            ['name' => 'serie_caps_suspension', 'alias' => 'Serie del Caps'],
            ['name' => 'tecnico_seleccionado', 'alias' => 'Nombre del técnico', 'domain' => ['codedValues' => [
                ['code' => 'edgar_carmona', 'name' => 'EDGAR CARMONA'],
                ['code' => 'otro', 'name' => 'Otro técnico'],
            ]]],
            ['name' => 'tecnico_nuevo', 'alias' => 'Escriba el nombre del técnico'],
            ['name' => 'serie_sonda_suspension_txt', 'alias' => 'Serie de la sonda suspensión'],
            ['name' => 'serie_caps_suspension_txt', 'alias' => 'Serie del CAPS suspensión'],
        ],
    ];
}

function mapearFormularioNuevo(array $atributos): array
{
    return (new Survey123Mapeador(metadatosFormularioNuevo()))->mapear(['attributes' => $atributos, 'geometry' => []]);
}

test('el técnico elegido en la lista se guarda con su nombre y no con el código', function () {
    expect(mapearFormularioNuevo(['tecnico_seleccionado' => 'edgar_carmona'])['tecnico'])->toBe('EDGAR CARMONA');
});

test('si elige «Otro técnico» se toma el nombre escrito, sin el celular', function () {
    $datos = mapearFormularioNuevo(['tecnico_seleccionado' => 'otro', 'tecnico_nuevo' => 'Carlos chica 320779392']);

    expect($datos['tecnico'])->toBe('Carlos chica');
});

test('un registro del formulario anterior conserva el técnico del campo anterior', function () {
    expect(mapearFormularioNuevo(['nombre_tecnico' => 'Jhonny macea'])['tecnico'])->toBe('Jhonny macea');
});

test('elegir «Otro técnico» sin escribir el nombre deja el técnico vacío', function () {
    expect(mapearFormularioNuevo(['tecnico_seleccionado' => 'otro'])['tecnico'])->toBeNull();
});

test('el método de suspensión se lee con el alias nuevo', function () {
    expect(mapearFormularioNuevo(['metodo_suspension' => 'sonda_cts'])['metodo_suspension'])->toBe('sonda_cts')
        ->and(mapearFormularioNuevo(['metodo_suspension' => 'tapon_acometida'])['metodo_suspension'])->toBe('taponamiento_acometida');
});

test('la serie de sonda y Caps usa el campo de texto y, si no, el numérico', function () {
    $conTexto = mapearFormularioNuevo(['serie_sonda_suspension' => 12345.0, 'serie_sonda_suspension_txt' => '0012345', 'serie_caps_suspension_txt' => '00987']);
    $soloNumero = mapearFormularioNuevo(['serie_sonda_suspension' => 12345.0, 'serie_caps_suspension' => 987.0]);

    expect($conTexto['serie_sonda'])->toBe('0012345')
        ->and($conTexto['serie_caps'])->toBe('00987')
        ->and($soloNumero['serie_sonda'])->toBe('12345')
        ->and($soloNumero['serie_caps'])->toBe('987');
});

function registroConSonda(string $fecha, array $fotos): SurveyRegistro
{
    $registro = SurveyRegistro::factory()->create([
        'fecha_registro' => $fecha, 'suspension_ejecutada' => true, 'metodo_suspension' => 'sonda_cts',
    ]);

    foreach ($fotos as $campo) {
        SurveyAdjunto::query()->create([
            'survey_registro_id' => $registro->id, 'attachment_id' => random_int(1, 10_000_000),
            'campo' => $campo, 'nombre' => "{$campo}.jpg", 'hash' => sha1($registro->id.$campo),
        ]);
    }

    return $registro->fresh();
}

function mensajesDeSonda(SurveyRegistro $registro): array
{
    return collect(app(AuditoriaSurveyRegistro::class)->auditar($registro))
        ->where('regla', 'fotos_minimas')->pluck('mensaje')
        ->filter(fn (string $m): bool => str_contains($m, 'sonda') || str_contains($m, 'Caps'))->values()->all();
}

test('un registro posterior al cambio con método de sonda debe traer la foto de la sonda y la del Caps', function () {
    expect(mensajesDeSonda(registroConSonda('2026-11-24 15:00:00', [])))
        ->toBe(['Falta la foto de la sonda.', 'Falta la foto del Caps.'])
        ->and(mensajesDeSonda(registroConSonda('2026-11-24 15:00:00', ['foto_sonda_suspension', 'foto_caps_suspension'])))->toBe([]);
});

test('un registro anterior al cambio sin esas fotos no se castiga, pero con una sola se exige la otra', function () {
    expect(mensajesDeSonda(registroConSonda('2026-11-20 15:00:00', [])))->toBe([])
        ->and(mensajesDeSonda(registroConSonda('2026-11-20 15:00:00', ['foto_sonda_suspension'])))->toBe(['Falta la foto del Caps.']);
});

test('con taponamiento no se piden las fotos de sonda y Caps', function () {
    $registro = registroConSonda('2026-11-24 15:00:00', []);
    $registro->forceFill(['metodo_suspension' => 'taponamiento_acometida'])->save();

    expect(mensajesDeSonda($registro->fresh()))->toBe([]);
});
