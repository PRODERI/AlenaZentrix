<?php

use App\Enums\TipoServicio;
use App\Models\Company;
use App\Models\OrdenJob;
use App\Models\reportes;
use App\Models\SurveyRegistro;
use App\Models\ubicacion;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/**
 * Reporte de auditoría de suspensiones cuya serie encontrada trae dos dígitos de más,
 * guardado con la comparación anterior (serie "no coincide" y orden "no conforme").
 */
function reporteConComparacionAntigua(): reportes
{
    $empresa = Company::factory()->create();

    $survey = SurveyRegistro::factory()->create([
        'company_id' => $empresa->id,
        'categoria' => 'residencial',
        'suspension_ejecutada' => true,
        'metodo_suspension' => 'taponamiento_acometida',
        'serie_medidor' => '124628664',
        'lectura_medidor' => '6972',
        'latitud' => 10.407333,
        'longitud' => -75.488048,
    ]);

    $orden = OrdenJob::factory()->create([
        'company_id' => $empresa->id,
        'tipo_servicio' => TipoServicio::AuditoriaCampo,
        'tipo_auditoria_campo' => 'visita_calidad_suspensiones',
        'survey_registro_id' => $survey->id,
        'lectura_referencia' => $survey->lectura_medidor,
        'serie_medidor_referencia' => $survey->serie_medidor,
        'latitud_referencia' => $survey->latitud,
        'longitud_referencia' => $survey->longitud,
    ]);

    $reporte = reportes::create([
        'orden_job_id' => $orden->id,
        'numero_orden' => $orden->numero_orden,
        'ubicacions_id' => ubicacion::create(['latitud' => '10.4074', 'longitud' => '-75.488048'])->id,
        'datos_servicio' => [
            'categoria_campo' => 'residencial',
            'suspension_ejecutada' => true,
            'metodo_suspension' => 'taponamiento_acometida',
            'serie_medidor' => '12462866422',
            'lectura_medidor' => '6972',
        ],
    ])->fresh();

    $comparacion = $reporte->comparacion;
    $comparacion['filas'] = collect($comparacion['filas'])
        ->map(fn (array $fila): array => $fila['campo'] === 'serie_medidor' ? ['resultado' => 'no_coincide', 'detalle' => null] + $fila : $fila)
        ->all();
    $comparacion['resultado'] = 'no_conforme';
    $comparacion['alertas'] = 0;

    $reporte->forceFill(['comparacion' => $comparacion, 'resultado_comparacion' => 'no_conforme'])->saveQuietly();

    return $reporte->fresh();
}

test('sin --force solo informa los cambios y no modifica nada', function () {
    $reporte = reporteConComparacionAntigua();

    $this->artisan('survey123:recalcular-comparaciones')
        ->expectsOutputToContain('Comparaciones que cambiarían: 1')
        ->assertSuccessful();

    expect($reporte->fresh()->resultado_comparacion)->toBe('no_conforme');
});

test('con --force recalcula y guarda la comparación con las reglas vigentes', function () {
    $reporte = reporteConComparacionAntigua();

    $this->artisan('survey123:recalcular-comparaciones', ['--force' => true])
        ->expectsOutputToContain('Comparaciones actualizadas: 1')
        ->assertSuccessful();

    $reporte = $reporte->fresh();
    $serie = collect($reporte->comparacion['filas'])->firstWhere('campo', 'serie_medidor');

    expect($reporte->resultado_comparacion)->toBe('conforme')
        ->and($serie['resultado'])->toBe('parcial')
        ->and($reporte->comparacion['alertas'])->toBe(1);
});

test('una comparación ya vigente no se cuenta como cambio', function () {
    reporteConComparacionAntigua();
    $this->artisan('survey123:recalcular-comparaciones', ['--force' => true]);

    $this->artisan('survey123:recalcular-comparaciones')
        ->expectsOutputToContain('Comparaciones que cambiarían: 0')
        ->assertSuccessful();
});

test('--empresa limita los reportes recalculados', function () {
    $reporte = reporteConComparacionAntigua();

    $this->artisan('survey123:recalcular-comparaciones', ['--force' => true, '--empresa' => $reporte->company_id + 1000])
        ->expectsOutputToContain('Reportes revisados: 0')
        ->assertSuccessful();

    expect($reporte->fresh()->resultado_comparacion)->toBe('no_conforme');
});
