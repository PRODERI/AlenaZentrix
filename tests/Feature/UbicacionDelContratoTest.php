<?php

use App\Console\Commands\ConsultarUbicacionesDeContratos;
use App\Jobs\ConsultarUbicacionDelContratoJob;
use App\Livewire\Coordinador\SurveyAuditoria\SurveyRegistroShow;
use App\Models\AjusteAuditoria;
use App\Models\Company;
use App\Models\SurveyRegistro;
use App\Models\UbicacionContrato;
use App\Models\User;
use App\Services\coordinador\DataGisServices;
use App\Services\survey123\AuditoriaSurveyRegistro;
use App\Services\survey123\Geografia;
use App\Services\survey123\UbicacionDelContrato;
use Database\Seeders\PermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Mockery\MockInterface;

uses(RefreshDatabase::class);

const VISITA_LAT = 10.37133;
const VISITA_LON = -75.47805;

afterEach(fn () => Carbon::setTestNow());

/** Una empresa con el GIS habilitado. */
function empresaConGis(bool $habilitado = true): Company
{
    return Company::factory()->create(['gis_habilitado' => $habilitado]);
}

/** Un registro cuya visita está en VISITA_LAT/VISITA_LON. */
function registroDeVisita(Company $empresa, string $contrato = '600768', array $extra = []): SurveyRegistro
{
    return SurveyRegistro::factory()->create($extra + [
        'company_id' => $empresa->id, 'contrato' => $contrato, 'latitud' => VISITA_LAT, 'longitud' => VISITA_LON, 'suspension_ejecutada' => true,
    ]);
}

/** Guarda el punto del contrato a tantos metros (hacia el norte) de la visita. */
function puntoDelContratoA(Company $empresa, float $metros, string $contrato = '600768', bool $encontrada = true): UbicacionContrato
{
    return UbicacionContrato::query()->create([
        'company_id' => $empresa->id, 'contrato' => $contrato, 'encontrada' => $encontrada, 'consultada_en' => now(),
        'latitud' => $encontrada ? VISITA_LAT + $metros / 111195 : null, 'longitud' => $encontrada ? VISITA_LON : null,
    ]);
}

/** @return array<int, array<string, string>> */
function hallazgosDeUbicacionContrato(SurveyRegistro $registro): array
{
    return collect((new AuditoriaSurveyRegistro)->auditar($registro->fresh()))->where('regla', 'ubicacion_contrato')->values()->all();
}

/** Reemplaza al GIS de Surtigas: devuelve lo que se indique para cualquier contrato. */
function gisQueResponde(array $respuesta): MockInterface
{
    return test()->mock(DataGisServices::class, fn (MockInterface $gis) => $gis->shouldReceive('consultarContrato')->andReturn($respuesta));
}

function respuestaDelGisConPunto(float $lat = 10.3719, float $lng = -75.4777): array
{
    return ['coordenadas' => ['lat' => $lat, 'lng' => $lng, 'maps_url' => 'https://www.google.com/maps/place/x']];
}

// ── Contrato válido ──────────────────────────────────────────────────────────

test('solo se aceptan contratos numéricos, porque el contrato va dentro de la consulta al GIS', function (?string $contrato, bool $valido) {
    expect(UbicacionDelContrato::contratoValido($contrato))->toBe($valido);
})->with([
    'normal' => ['600768', true],
    'hasta 12 dígitos' => ['123456789012', true],
    'demasiado largo' => ['1234567890123', false],
    'con letras' => ['60076x', false],
    'con espacios' => ['6007 68', false],
    'intento de inyección' => ['1 OR 1=1', false],
    'vacío' => ['', false],
    'nulo' => [null, false],
]);

// ── Consultar y guardar ──────────────────────────────────────────────────────

test('consultar guarda el punto del contrato y la segunda vez actualiza la misma fila', function () {
    $empresa = empresaConGis();
    gisQueResponde(respuestaDelGisConPunto(10.3719, -75.4777));

    $primera = app(UbicacionDelContrato::class)->consultar($empresa->id, '600768');
    $segunda = app(UbicacionDelContrato::class)->consultar($empresa->id, '600768');

    expect($primera->encontrada)->toBeTrue()
        ->and($primera->latitud)->toBe(10.3719)->and($primera->longitud)->toBe(-75.4777)
        ->and($segunda->id)->toBe($primera->id)
        ->and(UbicacionContrato::query()->count())->toBe(1);
});

test('si el GIS no tiene el contrato se recuerda que no se encontró', function () {
    $empresa = empresaConGis();
    gisQueResponde(['error' => 'No se encontraron datos para el contrato proporcionado.']);

    $fila = app(UbicacionDelContrato::class)->consultar($empresa->id, '600768');

    expect($fila->encontrada)->toBeFalse()->and($fila->latitud)->toBeNull()->and($fila->longitud)->toBeNull();
});

test('si el GIS falla no se guarda nada y se lanza el error para que la cola reintente', function () {
    $empresa = empresaConGis();
    gisQueResponde(['error' => 'Se produjo un error al intentar acceder al servicio GIS.']);

    expect(fn () => app(UbicacionDelContrato::class)->consultar($empresa->id, '600768'))->toThrow(RuntimeException::class, 'El GIS no respondió');
    expect(UbicacionContrato::query()->count())->toBe(0);
});

test('un punto fuera de Colombia no sirve y se trata como no encontrado', function () {
    $empresa = empresaConGis();
    gisQueResponde(respuestaDelGisConPunto(40.4, -3.7));

    expect(app(UbicacionDelContrato::class)->consultar($empresa->id, '600768')->encontrada)->toBeFalse();
});

test('un contrato no numérico nunca llega al GIS', function () {
    $empresa = empresaConGis();
    test()->mock(DataGisServices::class, fn (MockInterface $gis) => $gis->shouldNotReceive('consultarContrato'));

    expect(fn () => app(UbicacionDelContrato::class)->consultar($empresa->id, '1 OR 1=1'))->toThrow(InvalidArgumentException::class);
});

test('un punto encontrado dura 90 días y uno no encontrado se vuelve a preguntar a los 7', function () {
    Carbon::setTestNow('2026-11-23 10:00:00');
    $empresa = empresaConGis();
    $servicio = app(UbicacionDelContrato::class);

    expect($servicio->vigente($empresa->id, '600768'))->toBeNull();

    $encontrada = puntoDelContratoA($empresa, 100, '600768');
    $noEncontrada = puntoDelContratoA($empresa, 0, '700000', encontrada: false);

    $encontrada->update(['consultada_en' => now()->subDays(80)]);
    $noEncontrada->update(['consultada_en' => now()->subDays(5)]);
    expect($servicio->vigente($empresa->id, '600768'))->not->toBeNull()->and($servicio->vigente($empresa->id, '700000'))->not->toBeNull();

    $encontrada->update(['consultada_en' => now()->subDays(100)]);
    $noEncontrada->update(['consultada_en' => now()->subDays(8)]);
    expect($servicio->vigente($empresa->id, '600768'))->toBeNull()->and($servicio->vigente($empresa->id, '700000'))->toBeNull();
});

// ── La regla ─────────────────────────────────────────────────────────────────

test('una visita a menos de 200 m del punto del contrato no tiene hallazgo', function () {
    $empresa = empresaConGis();
    $registro = registroDeVisita($empresa);
    puntoDelContratoA($empresa, 150);

    expect(hallazgosDeUbicacionContrato($registro))->toBe([]);
});

test('una visita a más de 200 m es una alerta que dice la distancia', function () {
    $empresa = empresaConGis();
    $registro = registroDeVisita($empresa);
    puntoDelContratoA($empresa, 350);

    $hallazgos = hallazgosDeUbicacionContrato($registro);

    expect($hallazgos)->toHaveCount(1)
        ->and($hallazgos[0]['severidad'])->toBe('alerta')
        ->and($hallazgos[0]['campo'])->toBe('ubicacion')
        ->and($hallazgos[0]['mensaje'])->toBe('La visita está a 350 m del punto del contrato (se esperan 200 m o menos).');
});

test('una visita a más de 1 km es un error y la distancia se muestra en kilómetros', function () {
    $empresa = empresaConGis();
    $registro = registroDeVisita($empresa);
    puntoDelContratoA($empresa, 1500);

    $hallazgos = hallazgosDeUbicacionContrato($registro);

    expect($hallazgos[0]['severidad'])->toBe('error')->and($hallazgos[0]['mensaje'])->toContain('1,5 km');
});

test('sin punto del contrato, con el contrato no encontrado, de otra empresa o no numérico no hay hallazgo', function () {
    $empresa = empresaConGis();
    $otra = empresaConGis();

    $sinPunto = registroDeVisita($empresa, '111111');

    $noEncontrado = registroDeVisita($empresa, '222222');
    puntoDelContratoA($empresa, 0, '222222', encontrada: false);

    $deOtraEmpresa = registroDeVisita($empresa, '333333');
    puntoDelContratoA($otra, 5000, '333333');

    $noNumerico = registroDeVisita($empresa, '44444x');
    puntoDelContratoA($empresa, 5000, '44444x');

    foreach ([$sinPunto, $noEncontrado, $deOtraEmpresa, $noNumerico] as $registro) {
        expect(hallazgosDeUbicacionContrato($registro))->toBe([]);
    }
});

test('cada empresa decide la gravedad de la ubicación del contrato y puede no aplicarla', function () {
    $empresa = empresaConGis();
    $cerca = registroDeVisita($empresa, '600001');
    $lejos = registroDeVisita($empresa, '600002');
    puntoDelContratoA($empresa, 350, '600001');
    puntoDelContratoA($empresa, 1500, '600002');

    AjusteAuditoria::query()->create(['company_id' => $empresa->id, 'pesos' => ['ubicacion_contrato' => 'bloqueante']]);
    expect(hallazgosDeUbicacionContrato($cerca)[0]['severidad'])->toBe('error');

    AjusteAuditoria::query()->where('company_id', $empresa->id)->update(['pesos' => ['ubicacion_contrato' => 'corregible']]);
    expect(hallazgosDeUbicacionContrato($lejos)[0]['severidad'])->toBe('alerta');

    AjusteAuditoria::query()->where('company_id', $empresa->id)->update(['pesos' => ['ubicacion_contrato' => 'no_aplicar']]);
    expect(hallazgosDeUbicacionContrato($lejos))->toBe([]);

    AjusteAuditoria::query()->where('company_id', $empresa->id)->delete();
    config(['survey_auditoria.reglas.ubicacion_contrato' => false]);
    expect(hallazgosDeUbicacionContrato($lejos))->toBe([]);
});

test('las distancias son configurables', function () {
    $empresa = empresaConGis();
    $registro = registroDeVisita($empresa);
    puntoDelContratoA($empresa, 350);

    config(['survey_auditoria.parametros.distancia_contrato_max_m' => 500]);
    expect(hallazgosDeUbicacionContrato($registro))->toBe([]);

    config(['survey_auditoria.parametros.distancia_contrato_max_m' => 100, 'survey_auditoria.parametros.distancia_contrato_error_m' => 300]);
    expect(hallazgosDeUbicacionContrato($registro)[0]['severidad'])->toBe('error');
});

test('el error por estar lejos cuenta en los totales del registro y la regla tiene nombre', function () {
    $empresa = empresaConGis();
    $registro = registroDeVisita($empresa);
    puntoDelContratoA($empresa, 1500);

    (new AuditoriaSurveyRegistro)->auditarYGuardar($registro->fresh());

    expect(collect($registro->fresh()->hallazgos)->pluck('regla'))->toContain('ubicacion_contrato')
        ->and(AjusteAuditoria::REGLAS['ubicacion_contrato']['nombre'])->toBe('Ubicación del contrato');
});

test('la distancia legible usa metros hasta 999 y kilómetros desde 1000', function () {
    expect(Geografia::legible(349.6))->toBe('350 m')->and(Geografia::legible(999.4))->toBe('999 m')->and(Geografia::legible(1250))->toBe('1,3 km');
});

// ── El trabajo en segundo plano ──────────────────────────────────────────────

test('el trabajo consulta el GIS, guarda el punto y vuelve a auditar los registros de ese contrato en esa empresa', function () {
    $empresa = empresaConGis();
    $otra = empresaConGis();
    $delContrato = registroDeVisita($empresa, '600768');
    $otroContrato = registroDeVisita($empresa, '999999');
    $deOtraEmpresa = registroDeVisita($otra, '600768');
    foreach ([$delContrato, $otroContrato, $deOtraEmpresa] as $registro) {
        (new AuditoriaSurveyRegistro)->auditarYGuardar($registro);
    }
    // El GIS dice que el contrato está a ~1,5 km de la visita.
    gisQueResponde(respuestaDelGisConPunto(VISITA_LAT + 1500 / 111195, VISITA_LON));

    ConsultarUbicacionDelContratoJob::dispatchSync($empresa->id, '600768');

    $reglasDe = fn (SurveyRegistro $r) => collect($r->fresh()->hallazgos)->pluck('regla');

    expect(UbicacionContrato::query()->where('company_id', $empresa->id)->where('contrato', '600768')->first()->encontrada)->toBeTrue()
        ->and($reglasDe($delContrato))->toContain('ubicacion_contrato')
        ->and($reglasDe($otroContrato))->not->toContain('ubicacion_contrato')
        ->and($reglasDe($deOtraEmpresa))->not->toContain('ubicacion_contrato');
});

test('el trabajo no vuelve a preguntar al GIS si ya tiene el punto vigente', function () {
    $empresa = empresaConGis();
    registroDeVisita($empresa);
    puntoDelContratoA($empresa, 350);
    test()->mock(DataGisServices::class, fn (MockInterface $gis) => $gis->shouldNotReceive('consultarContrato'));

    ConsultarUbicacionDelContratoJob::dispatchSync($empresa->id, '600768');

    expect(UbicacionContrato::query()->count())->toBe(1);
});

test('el trabajo no hace nada si la empresa no tiene el GIS habilitado ni si el contrato no es numérico', function () {
    $sinGis = empresaConGis(false);
    $conGis = empresaConGis();
    test()->mock(DataGisServices::class, fn (MockInterface $gis) => $gis->shouldNotReceive('consultarContrato'));

    ConsultarUbicacionDelContratoJob::dispatchSync($sinGis->id, '600768');
    ConsultarUbicacionDelContratoJob::dispatchSync($conGis->id, '60076x');

    expect(UbicacionContrato::query()->count())->toBe(0);
});

test('si el GIS falla el trabajo lanza el error para que la cola lo reintente y no deja nada guardado', function () {
    $empresa = empresaConGis();
    registroDeVisita($empresa);
    gisQueResponde(['error' => 'Error al consultar el servicio GIS. Por favor, inténtelo más tarde.']);

    expect(fn () => ConsultarUbicacionDelContratoJob::dispatchSync($empresa->id, '600768'))->toThrow(RuntimeException::class);
    expect(UbicacionContrato::query()->count())->toBe(0);
});

// ── Completar los contratos que ya existen ───────────────────────────────────

test('el comando pide el punto de los contratos que no lo tienen, solo de empresas con GIS, y los escalona', function () {
    Carbon::setTestNow('2026-11-23 10:00:00');
    Queue::fake();
    $conGis = empresaConGis();
    $sinGis = empresaConGis(false);
    registroDeVisita($conGis, '111111');
    registroDeVisita($conGis, '222222');
    registroDeVisita($conGis, '333333');
    registroDeVisita($conGis, '444444x');
    registroDeVisita($sinGis, '555555');
    puntoDelContratoA($conGis, 100, '333333'); // ya lo tiene

    $this->artisan('survey123:consultar-ubicaciones-contrato')->assertSuccessful();

    $pedidos = Queue::pushed(ConsultarUbicacionDelContratoJob::class)->sortBy('contrato')->values();

    $retrasos = $pedidos->map(fn (ConsultarUbicacionDelContratoJob $job): int => $job->delay->getTimestamp())->sort()->values();

    expect($pedidos->pluck('contrato')->all())->toBe(['111111', '222222'])
        ->and($pedidos->pluck('companyId')->unique()->all())->toBe([$conGis->id])
        ->and($retrasos->all())->toBe([now()->getTimestamp(), now()->getTimestamp() + 2]);
});

test('el comando se puede limitar a una empresa y avisa si no hay ninguna con GIS', function () {
    Queue::fake();
    $a = empresaConGis();
    $b = empresaConGis();
    registroDeVisita($a, '111111');
    registroDeVisita($b, '222222');

    $this->artisan('survey123:consultar-ubicaciones-contrato', ['--empresa' => $b->id])->assertSuccessful();

    Queue::assertPushed(ConsultarUbicacionDelContratoJob::class, 1);
    Queue::assertPushed(ConsultarUbicacionDelContratoJob::class, fn (ConsultarUbicacionDelContratoJob $job) => $job->companyId === $b->id);

    Company::query()->update(['gis_habilitado' => false]);
    Queue::fake();
    $this->artisan('survey123:consultar-ubicaciones-contrato')->expectsOutputToContain('No hay empresas con el GIS habilitado')->assertSuccessful();
    Queue::assertNothingPushed();
});

test('el comando existe con ese nombre', function () {
    expect((new ConsultarUbicacionesDeContratos)->getName())->toBe('survey123:consultar-ubicaciones-contrato');
});

// ── Lo que se ve en el detalle ───────────────────────────────────────────────

function coordinadorDeLaEmpresa(Company $empresa): User
{
    test()->seed(PermissionsSeeder::class);
    $usuario = User::factory()->create(['company_id' => $empresa->id]);
    $usuario->assignRole('Coordinador');

    return $usuario;
}

test('el detalle muestra a qué distancia está el punto del contrato, en rojo si está lejos', function () {
    $empresa = empresaConGis();
    $usuario = coordinadorDeLaEmpresa($empresa);
    $cerca = registroDeVisita($empresa, '600001');
    $lejos = registroDeVisita($empresa, '600002');
    puntoDelContratoA($empresa, 120, '600001');
    puntoDelContratoA($empresa, 350, '600002');

    Livewire::actingAs($usuario)->test(SurveyRegistroShow::class, ['registro' => $cerca])
        ->assertSee('A 120 m en línea recta del punto del contrato')->assertSee('text-green-700', false);
    Livewire::actingAs($usuario)->test(SurveyRegistroShow::class, ['registro' => $lejos])
        ->assertSee('A 350 m en línea recta del punto del contrato')->assertSee('text-red-600', false);
});

test('un solo enlace abre en Google Maps la ruta del técnico al punto del contrato', function () {
    $empresa = empresaConGis();
    $usuario = coordinadorDeLaEmpresa($empresa);
    $registro = registroDeVisita($empresa, '600001');
    puntoDelContratoA($empresa, 120, '600001');
    $punto = app(UbicacionDelContrato::class)->registrada($empresa->id, '600001');

    $ruta = 'https://www.google.com/maps/dir/?'.http_build_query([
        'api' => 1,
        'origin' => "{$registro->latitud},{$registro->longitud}",
        'destination' => "{$punto->latitud},{$punto->longitud}",
        'travelmode' => 'walking',
    ]);

    Livewire::actingAs($usuario)->test(SurveyRegistroShow::class, ['registro' => $registro])
        ->assertSee('Ver técnico y contrato en el mapa')
        ->assertSee('Origen: ubicación del técnico · Destino: ubicación del contrato')
        ->assertDontSee('GIS')
        ->assertSee(e($ruta), false)
        ->assertDontSee('Ver en el mapa')
        ->assertDontSee('ver punto');
});

test('el detalle no dice nada del punto del contrato si no lo tenemos y el mapa muestra solo al técnico', function () {
    $empresa = empresaConGis();
    $usuario = coordinadorDeLaEmpresa($empresa);
    $registro = registroDeVisita($empresa);

    Livewire::actingAs($usuario)->test(SurveyRegistroShow::class, ['registro' => $registro])
        ->assertDontSee('del punto del contrato')
        ->assertSee('Ver en el mapa')
        ->assertSee("maps/place/{$registro->latitud},{$registro->longitud}", false)
        ->assertDontSee('maps/dir/', false);
});
