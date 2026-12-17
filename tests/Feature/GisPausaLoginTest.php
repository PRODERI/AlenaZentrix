<?php

use App\Services\coordinador\DataGisServicesToken;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Cache::flush();
    Http::preventStrayRequests();

    config([
        'services.gis.usuario' => 'usuario-prueba',
        'services.gis.password' => 'clave-vieja',
        'services.gis.pausa_login_minutos' => 30,
        'services.proxy.server' => null,
    ]);
});

/** Simula el portal: solo acepta la clave «clave-nueva». */
function simularPortalGis(int $estadoRechazo = 200, string $primerPaso = '{"oauth_state":"estado-1"}'): void
{
    Http::fake([
        '*/oauth2/authorize*' => Http::response($primerPaso),
        '*/oauth2/signin' => fn (Request $request) => $request['password'] === 'clave-nueva'
            ? Http::response('', 302, ['Location' => 'https://portal.test/callback.html#access_token=abc&expires_in=1'])
            : Http::response('Usuario o clave no válidos', $estadoRechazo),
        '*/generateToken*' => Http::response(['token' => 'token-final', 'expires' => now()->addHour()->getTimestampMs()]),
    ]);
}

function iniciosDeSesionGis(): int
{
    return Http::recorded(fn (Request $request) => str_ends_with($request->url(), '/oauth2/signin'))->count();
}

test('después de un rechazo no se vuelve a enviar la clave mientras dura la pausa', function () {
    simularPortalGis();

    foreach (range(1, 5) as $consulta) {
        expect((new DataGisServicesToken)->getToken())->toBeNull();
    }

    expect(iniciosDeSesionGis())->toBe(1);
});

test('al terminar la pausa se vuelve a intentar', function () {
    simularPortalGis();

    (new DataGisServicesToken)->getToken();
    $this->travel(29)->minutes();
    (new DataGisServicesToken)->getToken();
    expect(iniciosDeSesionGis())->toBe(1);

    $this->travel(2)->minutes();
    (new DataGisServicesToken)->getToken();
    expect(iniciosDeSesionGis())->toBe(2);
});

test('al cambiar la clave se inicia sesión de inmediato, sin esperar la pausa', function () {
    simularPortalGis();
    expect((new DataGisServicesToken)->getToken())->toBeNull();

    config(['services.gis.password' => 'clave-nueva']);

    expect((new DataGisServicesToken)->getToken())->toBe('token-final')
        ->and(iniciosDeSesionGis())->toBe(2);
});

test('con la clave correcta el token se reutiliza sin volver a iniciar sesión', function () {
    config(['services.gis.password' => 'clave-nueva']);
    simularPortalGis();

    expect((new DataGisServicesToken)->getToken())->toBe('token-final')
        ->and((new DataGisServicesToken)->getToken())->toBe('token-final')
        ->and(iniciosDeSesionGis())->toBe(1);
});

test('una falla del portal no activa la pausa', function () {
    simularPortalGis(estadoRechazo: 503);

    (new DataGisServicesToken)->getToken();
    (new DataGisServicesToken)->getToken();

    expect(iniciosDeSesionGis())->toBe(2);
});

test('si falla el primer paso no se envían las credenciales ni se activa la pausa', function () {
    simularPortalGis(primerPaso: '<html>mantenimiento</html>');

    expect((new DataGisServicesToken)->getToken())->toBeNull()
        ->and(iniciosDeSesionGis())->toBe(0)
        ->and(Cache::get('gis_login_pausado'))->toBeNull();
});

test('la clave no queda guardada en la marca de la pausa', function () {
    simularPortalGis();
    (new DataGisServicesToken)->getToken();

    expect(Cache::get('gis_login_pausado'))->toBeString()->not->toContain('clave-vieja');
});
