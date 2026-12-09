<?php

use App\Enums\EstadoOrden;
use App\Enums\TipoServicio;
use App\Jobs\ConsultarUbicacionDelContratoJob;
use App\Models\Company;
use App\Models\OrdenJob;
use App\Models\personals;
use App\Models\SurveyRegistro;
use App\Models\UbicacionContrato;
use App\Models\User;
use Database\Seeders\PermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

const PREDIO_GIS_LAT = 10.395512;
const PREDIO_GIS_LON = -75.501234;

function pngDeMapaGis(): string
{
    $imagen = imagecreatetruecolor(640, 400);
    imagefill($imagen, 0, 0, imagecolorallocate($imagen, 240, 235, 200));
    ob_start();
    imagepng($imagen);

    return (string) ob_get_clean();
}

function puntoGisDelContrato(Company $empresa, string $contrato, bool $encontrada = true): UbicacionContrato
{
    return UbicacionContrato::query()->create([
        'company_id' => $empresa->id, 'contrato' => $contrato, 'encontrada' => $encontrada, 'consultada_en' => now(),
        'latitud' => $encontrada ? PREDIO_GIS_LAT : null, 'longitud' => $encontrada ? PREDIO_GIS_LON : null,
    ]);
}

/** @return array{0: User, 1: OrdenJob, 2: Company} un técnico con una orden de Fraudes del contrato 5019688 */
function tecnicoConOrdenDeFraudes(bool $gisHabilitado = true, array $orden = []): array
{
    test()->seed(PermissionsSeeder::class);
    Storage::fake('s3');

    $empresa = Company::factory()->create(['gis_habilitado' => $gisHabilitado]);
    $personal = personals::factory()->create(['company_id' => $empresa->id]);
    $tecnico = User::factory()->create(['company_id' => $empresa->id, 'personals_id' => $personal->id]);
    conPreoperacionalDeHoy($tecnico)->assignRole('Lector');

    $ordenDeFraudes = OrdenJob::factory()->create($orden + [
        'company_id' => $empresa->id, 'personals_id' => $personal->id,
        'tipo_servicio' => TipoServicio::RevisionMedidores, 'contrato' => '5019688',
    ]);

    return [$tecnico, $ordenDeFraudes, $empresa];
}

test('una orden de otro servicio muestra el mapa con el punto del contrato en el GIS', function () {
    Queue::fake();
    [$tecnico, $orden, $empresa] = tecnicoConOrdenDeFraudes();
    puntoGisDelContrato($empresa, '5019688');

    $this->actingAs($tecnico)->get(route('tecnico.ordenes.show', $orden))
        ->assertOk()
        ->assertSee('Ubicación del predio')
        ->assertSee(route('tecnico.ordenes.referencia.mapa', $orden))
        ->assertSee('Mapa: el punto rojo marca el predio según el GIS')
        ->assertSee('Cómo llegar')
        ->assertSee('https://www.google.com/maps/search/?api=1&amp;query='.PREDIO_GIS_LAT.','.PREDIO_GIS_LON, false)
        ->assertDontSee('La foto de fachada aún no está verificada.');
});

test('el mapa de la orden se dibuja centrado en el punto del GIS y se reutiliza', function () {
    Queue::fake();
    Http::fake(['services.arcgisonline.com/*' => Http::response(pngDeMapaGis(), 200, ['Content-Type' => 'image/png'])]);
    [$tecnico, $orden, $empresa] = tecnicoConOrdenDeFraudes();
    puntoGisDelContrato($empresa, '5019688');

    $this->actingAs($tecnico)->get(route('tecnico.ordenes.referencia.mapa', $orden))->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->actingAs($tecnico)->get(route('tecnico.ordenes.referencia.mapa', $orden))->assertOk();

    Http::assertSentCount(1);
    Http::assertSent(function ($request) {
        [$minX, $minY, $maxX, $maxY] = array_map('floatval', explode(',', $request['bbox']));
        $x = 6378137.0 * deg2rad(PREDIO_GIS_LON);
        $y = 6378137.0 * log(tan(M_PI / 4 + deg2rad(PREDIO_GIS_LAT) / 2));

        return abs(($minX + $maxX) / 2 - $x) < 1 && abs(($minY + $maxY) / 2 - $y) < 1;
    });
    expect(Storage::disk('s3')->allFiles("survey123/mapas/{$empresa->id}"))->toHaveCount(1)
        ->and(Storage::disk('s3')->allFiles("survey123/mapas/{$empresa->id}")[0])->toContain('contrato-5019688-');
});

test('si el GIS no tiene el contrato, o aún no se consultó, la orden no muestra mapa', function () {
    Queue::fake();
    Http::fake();
    [$tecnico, $orden, $empresa] = tecnicoConOrdenDeFraudes();

    $this->actingAs($tecnico)->get(route('tecnico.ordenes.show', $orden))->assertOk()->assertDontSee('Ubicación del predio');

    puntoGisDelContrato($empresa, '5019688', encontrada: false);

    $this->actingAs($tecnico)->get(route('tecnico.ordenes.show', $orden))->assertOk()->assertDontSee('Ubicación del predio');
    $this->actingAs($tecnico)->get(route('tecnico.ordenes.referencia.mapa', $orden))->assertNotFound();
    Http::assertNothingSent();
});

test('la orden de una auditoría de suspensiones sigue usando el punto de la visita, no el del GIS', function () {
    Queue::fake();
    [$tecnico, , $empresa] = tecnicoConOrdenDeFraudes();
    puntoGisDelContrato($empresa, '600768');
    $registro = SurveyRegistro::factory()->create(['company_id' => $empresa->id, 'contrato' => '600768', 'latitud' => 10.407333, 'longitud' => -75.488048]);
    $orden = OrdenJob::factory()->create([
        'company_id' => $empresa->id, 'personals_id' => $tecnico->personals_id, 'contrato' => '600768',
        'tipo_servicio' => TipoServicio::AuditoriaCampo, 'tipo_auditoria_campo' => 'visita_calidad_suspensiones', 'survey_registro_id' => $registro->id,
    ]);

    $this->actingAs($tecnico)->get(route('tecnico.ordenes.show', $orden))
        ->assertOk()
        ->assertSee('Mapa: el punto rojo marca el lugar de la visita')
        ->assertSee('query=10.407333,-75.488048', false)
        ->assertDontSee('query='.PREDIO_GIS_LAT, false);
});

test('al crear una orden con contrato se pide su punto al GIS en segundo plano', function () {
    Queue::fake();
    [, $orden, $empresa] = tecnicoConOrdenDeFraudes();

    Queue::assertPushed(ConsultarUbicacionDelContratoJob::class, fn ($job) => $job->companyId === $empresa->id && $job->contrato === '5019688');
});

test('no se pide el punto si la empresa no tiene GIS, si ya está guardado, si el contrato no es numérico o si la orden viene de Survey123', function () {
    Queue::fake();
    tecnicoConOrdenDeFraudes(gisHabilitado: false);
    Queue::assertNothingPushed();

    $empresa = Company::factory()->create(['gis_habilitado' => true]);
    puntoGisDelContrato($empresa, '7000001');
    OrdenJob::factory()->create(['company_id' => $empresa->id, 'contrato' => '7000001']);
    OrdenJob::factory()->create(['company_id' => $empresa->id, 'contrato' => 'CONT-12']);
    $registro = SurveyRegistro::factory()->create(['company_id' => $empresa->id, 'contrato' => '7000002']);
    OrdenJob::factory()->create(['company_id' => $empresa->id, 'contrato' => '7000002', 'survey_registro_id' => $registro->id]);

    Queue::assertNothingPushed();
});

test('si se corrige el contrato de la orden se pide el punto del contrato nuevo', function () {
    Queue::fake();
    [, $orden] = tecnicoConOrdenDeFraudes();

    $orden->update(['contrato' => '5019700']);

    Queue::assertPushed(ConsultarUbicacionDelContratoJob::class, fn ($job) => $job->contrato === '5019700');
});

test('el comando de ubicaciones también pide los contratos de las órdenes abiertas', function () {
    Queue::fake();
    [, , $empresa] = tecnicoConOrdenDeFraudes();
    OrdenJob::factory()->create(['company_id' => $empresa->id, 'contrato' => '5019800', 'estado' => EstadoOrden::Completada]);
    Queue::fake();

    $this->artisan('survey123:consultar-ubicaciones-contrato')->assertSuccessful();

    Queue::assertPushed(ConsultarUbicacionDelContratoJob::class, fn ($job) => $job->contrato === '5019688');
    Queue::assertNotPushed(ConsultarUbicacionDelContratoJob::class, fn ($job) => $job->contrato === '5019800');
});
