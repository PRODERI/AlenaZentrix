<?php

use App\Jobs\AvisarNovedadesPreoperacionalJob;
use App\Livewire\Sst\PreoperacionalMotoForm;
use App\Mail\PreoperacionalConNovedades;
use App\Models\AjusteModulos;
use App\Models\Company;
use App\Models\CorreoAlerta;
use App\Models\personals;
use App\Models\PreoperacionalMoto;
use App\Models\User;
use App\Services\Sst\RegistroPreoperacional;
use Database\Factories\PreoperacionalMotoFactory;
use Database\Seeders\PermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Livewire\Drawer\Utils;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(RefreshDatabase::class);

beforeEach(function () {
    // El formulario de Filament (27 puntos) acumula memoria al renderizarse en muchas pruebas seguidas.
    ini_set('memory_limit', '512M');
    AjusteModulos::olvidar();
    $this->seed(PermissionsSeeder::class);
});

/** Usuario con perfil completo (nombre, cédula y cargo) y el rol indicado; por defecto Lector (técnico). */
function conductorSst(?Company $empresa = null, array $perfil = [], string $rol = 'Lector'): User
{
    $empresa ??= Company::factory()->create(['nombre' => 'PRODERI']);
    $personal = personals::factory()->create([
        'company_id' => $empresa->id,
        'nombres' => 'Ana',
        'apellidos' => 'Prueba',
        'numero_documento' => fake()->unique()->numerify('10########'),
        'cargo' => 'Técnico',
        ...$perfil,
    ]);

    $usuario = User::factory()->create(['company_id' => $empresa->id, 'personals_id' => $personal->id]);
    $usuario->assignRole($rol);

    return $usuario;
}

/** Formulario de inicio llenado con lo mínimo; los puntos quedan en Cumple por defecto. */
function llenarInicio(User $usuario, string $placa = 'abc12d', int $kilometraje = 15000)
{
    return Livewire::actingAs($usuario)->test(PreoperacionalMotoForm::class)
        ->set('data.placa', $placa)
        ->set('data.kilometraje', $kilometraje)
        ->set('data.firma', PreoperacionalMotoFactory::FIRMA);
}

test('el inicio guarda los datos del perfil, la fecha de hoy y la placa en mayúsculas', function () {
    $conductor = conductorSst(perfil: ['numero_documento' => '1012345678']);

    llenarInicio($conductor)
        ->assertSet('data.nombre_completo', 'Ana Prueba')
        ->assertSet('data.cargo_empresa', 'Técnico / PRODERI')
        ->call('submit')->assertHasNoErrors()->assertRedirect(route('tecnico.mis-ordenes'));

    $inicio = PreoperacionalMoto::query()->sole();

    expect($inicio->tipo)->toBe(PreoperacionalMoto::INICIO)
        ->and($inicio->company_id)->toBe($conductor->company_id)
        ->and($inicio->nombre_completo)->toBe('Ana Prueba')
        ->and($inicio->cedula)->toBe('1012345678')
        ->and($inicio->cargo_empresa)->toBe('Técnico / PRODERI')
        ->and($inicio->placa)->toBe('ABC12D')
        ->and($inicio->kilometraje)->toBe(15000)
        ->and($inicio->fecha->toDateString())->toBe(PreoperacionalMoto::hoy()->toDateString())
        ->and($inicio->con_novedades)->toBeFalse()
        ->and(collect($inicio->revision)->flatten()->unique()->all())->toBe([true])
        ->and(collect($inicio->revision)->flatten())->toHaveCount(27);
});

test('los datos del perfil y la fecha no se pueden alterar desde el formulario', function () {
    $conductor = conductorSst(perfil: ['numero_documento' => '1012345678']);

    llenarInicio($conductor)
        ->set('data.nombre_completo', 'Otra Persona')
        ->set('data.cedula', '999')
        ->set('data.cargo_empresa', 'Gerente / Otra')
        ->set('data.fecha', '01/01/2020')
        ->call('submit')->assertHasNoErrors();

    $inicio = PreoperacionalMoto::query()->sole();

    expect($inicio->nombre_completo)->toBe('Ana Prueba')
        ->and($inicio->cedula)->toBe('1012345678')
        ->and($inicio->cargo_empresa)->toBe('Técnico / PRODERI')
        ->and($inicio->fecha->toDateString())->toBe(PreoperacionalMoto::hoy()->toDateString());
});

test('la hora es la del servidor en Colombia y no la que envíe el formulario', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-09 12:34:56', 'UTC'));
    $conductor = conductorSst();

    llenarInicio($conductor)->assertSet('data.fecha', '09/12/2026 07:34')
        ->set('data.fecha', '09/12/2026 05:00')->set('data.hora', '05:00:00')
        ->call('submit')->assertHasNoErrors();

    expect(PreoperacionalMoto::query()->sole()->hora)->toBe('07:34:56');
    Carbon::setTestNow();
});

test('el inicio guarda las coordenadas que toma el celular', function () {
    $conductor = conductorSst();

    llenarInicio($conductor)->set('latitud', 10.3910485)->set('longitud', -75.4794257)->call('submit')->assertHasNoErrors();

    $inicio = PreoperacionalMoto::query()->sole();

    expect($inicio->latitud)->toBe(10.3910485)
        ->and($inicio->longitud)->toBe(-75.4794257)
        ->and($inicio->urlDelMapa())->toBe('https://www.google.com/maps?q=10.3910485,-75.4794257');
});

test('sin la ubicación del celular el inicio se guarda igual, sin coordenadas', function () {
    $conductor = conductorSst();

    llenarInicio($conductor)->call('submit')->assertHasNoErrors();

    $inicio = PreoperacionalMoto::query()->sole();

    expect($inicio->latitud)->toBeNull()->and($inicio->longitud)->toBeNull()->and($inicio->tieneUbicacion())->toBeFalse();
});

test('coordenadas fuera de rango o incompletas se rechazan', function (?float $latitud, ?float $longitud, string $error) {
    $conductor = conductorSst();

    llenarInicio($conductor)->set('latitud', $latitud)->set('longitud', $longitud)->call('submit')->assertHasErrors([$error]);

    expect(PreoperacionalMoto::query()->count())->toBe(0);
})->with([
    'latitud mayor a 90' => [95.0, -75.4, 'latitud'],
    'longitud menor a -180' => [10.4, -190.0, 'longitud'],
    'solo latitud' => [10.4, null, 'longitud'],
]);

test('el wizard valida el paso antes de avanzar: sin kilometraje marca el error', function () {
    $conductor = conductorSst();
    PreoperacionalMoto::factory()->create(['user_id' => $conductor->id]);

    Livewire::actingAs($conductor)->test(PreoperacionalMotoForm::class, ['tipo' => 'cierre'])
        ->goToWizardStep(2)
        ->assertHasErrors(['data.kilometraje']);
});

test('si el perfil no tiene el cargo, se deja digitar', function () {
    $conductor = conductorSst(perfil: ['cargo' => null]);

    llenarInicio($conductor)->call('submit')->assertHasErrors(['data.cargo_empresa']);

    llenarInicio($conductor)->set('data.cargo_empresa', 'Lector / PRODERI')->call('submit')->assertHasNoErrors();

    expect(PreoperacionalMoto::query()->sole()->cargo_empresa)->toBe('Lector / PRODERI');
});

test('la fecha es la de hoy en Colombia aunque en UTC ya sea el día siguiente', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-10 02:30:00', 'UTC'));
    $conductor = conductorSst();

    llenarInicio($conductor)->call('submit')->assertHasNoErrors();

    expect(PreoperacionalMoto::query()->sole()->fecha->toDateString())->toBe('2026-12-09');
    Carbon::setTestNow();
});

test('un punto en No cumple deja el inicio con novedades y encola el aviso', function () {
    Queue::fake();
    $conductor = conductorSst();

    llenarInicio($conductor)
        ->set('data.revision.frenos.freno_delantero', 0)
        ->set('data.observaciones', 'Freno flojo')
        ->call('submit')->assertHasNoErrors();

    $inicio = PreoperacionalMoto::query()->sole();

    expect($inicio->con_novedades)->toBeTrue()
        ->and($inicio->revision['frenos']['freno_delantero'])->toBeFalse()
        ->and($inicio->observaciones)->toBe('Freno flojo')
        ->and($inicio->puntosNoCumple())->toBe([['grupo' => 'Sistema de frenos', 'punto' => 'Freno delantero']]);

    Queue::assertPushed(AvisarNovedadesPreoperacionalJob::class, fn (AvisarNovedadesPreoperacionalJob $job): bool => $job->preoperacionalId === $inicio->id && $job->companyId === $conductor->company_id);
});

test('un punto sin respuesta cuenta como No cumple', function () {
    Queue::fake();

    expect(PreoperacionalMoto::normalizarRevision(['frenos' => ['freno_delantero' => '1']]))
        ->frenos->toBe(['freno_delantero' => true, 'freno_trasero' => false, 'liquido_frenos' => false]);

    llenarInicio(conductorSst())->set('data.revision.epp.casco', null)->call('submit')->assertHasNoErrors();

    expect(PreoperacionalMoto::query()->sole())->con_novedades->toBeTrue();
});

test('el inicio sin novedades no avisa', function () {
    Queue::fake();

    llenarInicio(conductorSst())->call('submit')->assertHasNoErrors();

    Queue::assertNotPushed(AvisarNovedadesPreoperacionalJob::class);
});

test('el aviso llega solo a los correos de alerta activos de la misma empresa', function () {
    Mail::fake();
    $conductor = conductorSst(perfil: ['numero_documento' => '1012345678']);
    $otraEmpresa = Company::factory()->create();

    CorreoAlerta::query()->create(['nombre' => 'SST', 'email' => 'sst@empresa.test', 'activo' => true, 'company_id' => $conductor->company_id]);
    CorreoAlerta::query()->create(['nombre' => 'Inactivo', 'email' => 'inactivo@empresa.test', 'activo' => false, 'company_id' => $conductor->company_id]);
    CorreoAlerta::query()->create(['nombre' => 'Otra', 'email' => 'sst@otra.test', 'activo' => true, 'company_id' => $otraEmpresa->id]);

    llenarInicio($conductor)->set('data.revision.epp.casco', 0)->set('data.observaciones', 'Casco roto')->call('submit')->assertHasNoErrors();

    Mail::assertSent(PreoperacionalConNovedades::class, 1);
    Mail::assertSent(PreoperacionalConNovedades::class, fn (PreoperacionalConNovedades $correo): bool => $correo->hasTo('sst@empresa.test'));

    $html = (new PreoperacionalConNovedades(PreoperacionalMoto::query()->sole()))->render();

    expect($html)->toContain('Ana Prueba')->toContain('1012345678')->toContain('ABC12D')->toContain('Sin ubicación')
        ->toContain('Elementos de protección personal — Casco certificado')->toContain('Casco roto')->toContain('15.000 km');
});

test('un fallo al enviar el aviso queda en el log y no rompe el envío del técnico', function () {
    Mail::shouldReceive('to')->andThrow(new RuntimeException('SMTP caído'));
    $conductor = conductorSst();
    CorreoAlerta::query()->create(['nombre' => 'SST', 'email' => 'sst@empresa.test', 'activo' => true, 'company_id' => $conductor->company_id]);

    llenarInicio($conductor)->set('data.revision.epp.casco', 0)->call('submit')->assertHasNoErrors();

    expect(PreoperacionalMoto::query()->count())->toBe(1);
});

test('el cierre se liga al inicio abierto, toma su placa y calcula los km recorridos', function () {
    $conductor = conductorSst();
    $inicio = PreoperacionalMoto::factory()->create(['user_id' => $conductor->id, 'placa' => 'XYZ98A', 'kilometraje' => 20000]);

    Livewire::actingAs($conductor)->test(PreoperacionalMotoForm::class, ['tipo' => 'cierre'])
        ->assertSet('data.placa', 'XYZ98A')
        ->set('data.placa', 'OTRA11')
        ->set('data.kilometraje', 20125)
        ->set('data.firma', PreoperacionalMotoFactory::FIRMA)
        ->call('submit')->assertHasNoErrors();

    $cierre = PreoperacionalMoto::query()->where('tipo', PreoperacionalMoto::CIERRE)->sole();

    expect($cierre->inicio_id)->toBe($inicio->id)
        ->and($cierre->placa)->toBe('XYZ98A')
        ->and($cierre->kilometraje)->toBe(20125)
        ->and($cierre->km_recorridos)->toBe(125)
        ->and($cierre->revision)->toBeNull()
        ->and($inicio->fresh()->cierre->id)->toBe($cierre->id)
        ->and(PreoperacionalMoto::query()->abiertos()->count())->toBe(0);
});

test('el cierre se liga al inicio abierto más reciente', function () {
    $conductor = conductorSst();
    $viejo = PreoperacionalMoto::factory()->create(['user_id' => $conductor->id, 'created_at' => now()->subDay(), 'fecha' => now()->subDay()->toDateString()]);
    $reciente = PreoperacionalMoto::factory()->create(['user_id' => $conductor->id]);

    expect(PreoperacionalMoto::inicioAbiertoDe($conductor)->id)->toBe($reciente->id)->not->toBe($viejo->id);
});

test('sin un inicio abierto el cierre muestra el aviso y el envío se rechaza con 403', function () {
    $conductor = conductorSst();
    $inicio = PreoperacionalMoto::factory()->create(['user_id' => $conductor->id]);
    PreoperacionalMoto::factory()->cierreDe($inicio)->create();

    $this->actingAs($conductor)->get(route('sst.preoperacional.cierre'))->assertOk()
        ->assertSee('No tienes un preoperacional de inicio abierto.')->assertDontSee('Enviar cierre');

    Livewire::actingAs($conductor)->test(PreoperacionalMotoForm::class, ['tipo' => 'cierre'])
        ->set('data.kilometraje', 99999)->set('data.firma', PreoperacionalMotoFactory::FIRMA)
        ->call('submit')->assertForbidden();

    expect(PreoperacionalMoto::query()->count())->toBe(2);
});

test('el kilometraje final no puede ser menor al inicial', function () {
    $conductor = conductorSst();
    PreoperacionalMoto::factory()->create(['user_id' => $conductor->id, 'kilometraje' => 20000]);

    Livewire::actingAs($conductor)->test(PreoperacionalMotoForm::class, ['tipo' => 'cierre'])
        ->set('data.kilometraje', 19999)->set('data.firma', PreoperacionalMotoFactory::FIRMA)
        ->call('submit')->assertHasErrors(['data.kilometraje']);

    expect(PreoperacionalMoto::query()->where('tipo', PreoperacionalMoto::CIERRE)->count())->toBe(0);
});

test('la firma ausente o inválida se rechaza', function (?string $firma) {
    llenarInicio(conductorSst())->set('data.firma', $firma)->call('submit')->assertHasErrors(['data.firma']);

    expect(PreoperacionalMoto::query()->count())->toBe(0);
})->with([
    'sin firma' => [null],
    'texto suelto' => ['hola'],
    'svg' => ['data:image/svg+xml;base64,PHN2Zz48L3N2Zz4='],
    'base64 que no es imagen' => ['data:image/png;base64,aG9sYQ=='],
    'jpeg que en realidad es png' => [str_replace('image/png', 'image/jpeg', PreoperacionalMotoFactory::FIRMA)],
]);

test('una firma demasiado grande se rechaza', function () {
    $datos = ['placa' => 'ABC12D', 'kilometraje' => 100, 'firma' => 'data:image/png;base64,'.str_repeat('A', RegistroPreoperacional::MAX_FIRMA)];

    expect(fn () => app(RegistroPreoperacional::class)->registrarInicio(conductorSst(), $datos))
        ->toThrow(ValidationException::class, 'firma');
    expect(PreoperacionalMoto::query()->count())->toBe(0);
});

test('sin el preoperacional de hoy el lector no entra a sus órdenes: se le redirige y en JSON recibe 423', function () {
    $conductor = conductorSst();

    foreach (['tecnico.mis-ordenes', 'tecnico.sin-senal.pagina'] as $ruta) {
        $this->actingAs($conductor)->get(route($ruta))->assertRedirect(route('sst.preoperacional.inicio'));
        $this->actingAs($conductor)->getJson(route($ruta))->assertStatus(423)->assertJsonPath('preoperacional_url', route('sst.preoperacional.inicio'));
    }

    $this->actingAs($conductor)->followingRedirects()->get(route('tecnico.mis-ordenes'))
        ->assertSee('Antes de usar tus órdenes debes enviar el preoperacional');

    llenarInicio($conductor)->call('submit')->assertHasNoErrors();

    $this->actingAs($conductor)->get(route('tecnico.mis-ordenes'))->assertOk();
});

test('el bloqueo cubre el detalle, el reporte y la auditoría, pero no lo que sube el modo sin señal', function () {
    $bloqueadas = ['tecnico.mis-ordenes', 'tecnico.mis-ordenes.auditar', 'tecnico.ordenes.show', 'tecnico.ordenes.reportar', 'tecnico.ordenes.reporte.editar', 'tecnico.sin-senal.pagina'];

    foreach ($bloqueadas as $nombre) {
        expect(Route::getRoutes()->getByName($nombre)->gatherMiddleware())->toContain('preoperacional');
    }

    foreach (['tecnico.sin-senal.fotos', 'tecnico.sin-senal.enviar'] as $nombre) {
        expect(Route::getRoutes()->getByName($nombre)->gatherMiddleware())->not->toContain('preoperacional');
    }
});

test('un preoperacional de ayer no libera el día de hoy', function () {
    $conductor = conductorSst();
    PreoperacionalMoto::factory()->create(['user_id' => $conductor->id, 'fecha' => PreoperacionalMoto::hoy()->subDay()->toDateString()]);

    $this->actingAs($conductor)->get(route('tecnico.mis-ordenes'))->assertRedirect(route('sst.preoperacional.inicio'));
});

test('un cierre de hoy sin inicio de hoy no libera el día', function () {
    $conductor = conductorSst();
    $inicio = PreoperacionalMoto::factory()->create(['user_id' => $conductor->id, 'fecha' => PreoperacionalMoto::hoy()->subDay()->toDateString()]);
    PreoperacionalMoto::factory()->cierreDe($inicio)->create();

    $this->actingAs($conductor)->get(route('tecnico.mis-ordenes'))->assertRedirect(route('sst.preoperacional.inicio'));
});

test('el bloqueo no aplica a quien administra órdenes', function () {
    $administrador = conductorSst(rol: 'Administrador');

    expect($administrador->can('sst.preoperacional'))->toBeTrue();
    $this->actingAs($administrador)->get(route('tecnico.mis-ordenes'))->assertOk();
});

test('el bloqueo no aplica si la empresa tiene el módulo SST apagado', function () {
    $conductor = conductorSst();
    AjusteModulos::query()->create(['company_id' => $conductor->company_id, 'ocultos' => [AjusteModulos::SST_PREOPERACIONAL]]);
    AjusteModulos::olvidar();

    $this->actingAs($conductor)->get(route('tecnico.mis-ordenes'))->assertOk();
    $this->actingAs($conductor)->get(route('sst.preoperacional.inicio'))->assertNotFound();
});

test('sin el permiso de llenarlo no se abre el formulario', function () {
    $sst = conductorSst(rol: 'SST');

    $this->actingAs($sst)->get(route('sst.preoperacional.inicio'))->assertForbidden();
    $this->actingAs($sst)->get(route('sst.preoperacional.cierre'))->assertForbidden();
});

test('el lector ve en el menú el preoperacional y no el panel de SST', function () {
    $this->actingAs(conductorSst())->get(route('sst.preoperacional.inicio'))->assertOk()
        ->assertSee('Preoperacional moto')
        ->assertSee(route('sst.preoperacional.inicio'), false)
        ->assertDontSee(route('sst.preoperacionales.index'), false);
});

test('una jornada no se puede cerrar dos veces', function () {
    $conductor = conductorSst();
    PreoperacionalMoto::factory()->create(['user_id' => $conductor->id, 'kilometraje' => 100]);
    $datos = ['kilometraje' => 150, 'firma' => PreoperacionalMotoFactory::FIRMA];

    app(RegistroPreoperacional::class)->registrarCierre($conductor, $datos);

    expect(fn () => app(RegistroPreoperacional::class)->registrarCierre($conductor, $datos))
        ->toThrow(HttpException::class);
    expect(PreoperacionalMoto::query()->where('tipo', PreoperacionalMoto::CIERRE)->count())->toBe(1);
});

test('con una jornada abierta no se puede enviar un nuevo inicio hasta cerrarla', function () {
    $conductor = conductorSst();
    $abierto = PreoperacionalMoto::factory()->create(['user_id' => $conductor->id, 'placa' => 'XYZ98A', 'fecha' => PreoperacionalMoto::hoy()->subDay()->toDateString()]);

    $this->actingAs($conductor)->get(route('sst.preoperacional.inicio'))->assertOk()
        ->assertSee('Tienes abierta la jornada del')->assertSee('XYZ98A')
        ->assertSee(route('sst.preoperacional.cierre'), false)->assertDontSee('Enviar preoperacional');

    llenarInicio($conductor)->call('submit')->assertForbidden();

    PreoperacionalMoto::factory()->cierreDe($abierto)->create();

    llenarInicio($conductor)->call('submit')->assertHasNoErrors();
    expect(PreoperacionalMoto::query()->inicios()->count())->toBe(2);
});

test('«Visitas sin señal» no aparece en el menú hasta enviar el preoperacional de hoy', function () {
    $conductor = conductorSst();

    $this->actingAs($conductor)->get(route('sst.preoperacional.inicio'))->assertOk()
        ->assertDontSee('data-test="enlace-sin-senal"', false);

    conPreoperacionalDeHoy($conductor);

    $this->actingAs($conductor)->get(route('sst.preoperacional.inicio'))->assertOk()
        ->assertSee('data-test="enlace-sin-senal"', false);
});

/** Hace una acción de Livewire ($refresh) sobre el primer componente de la página, como lo haría el navegador. */
function accionDeLivewire(string $html)
{
    $snapshot = Utils::extractAttributeDataFromHtml($html, 'wire:snapshot');

    return test()->withHeader('X-Livewire', '1')->postJson(app('livewire')->getUpdateUri(), [
        'components' => [['snapshot' => json_encode($snapshot), 'updates' => [], 'calls' => [['path' => '', 'method' => '$refresh', 'params' => []]]]],
    ]);
}

test('una página de órdenes abierta desde ayer manda al formulario en la siguiente acción de Livewire', function () {
    Carbon::setTestNow(Carbon::parse('2026-12-09 17:30:00', PreoperacionalMoto::ZONA_HORARIA));
    $conductor = conductorSst();
    conPreoperacionalDeHoy($conductor);

    $html = $this->actingAs($conductor)->get(route('tecnico.mis-ordenes'))->assertOk()->getContent();

    Carbon::setTestNow(Carbon::parse('2026-12-10 07:00:00', PreoperacionalMoto::ZONA_HORARIA));

    accionDeLivewire($html)->assertRedirect(route('sst.preoperacional.inicio'));

    Carbon::setTestNow();
});

// Livewire recuerda en memoria las rutas a las que ya aplicó el middleware y solo lo olvida al terminar la petición,
// así que el caso «mismo día» va en su propia prueba.
test('el mismo día las acciones de Livewire de las órdenes siguen funcionando', function () {
    $conductor = conductorSst();
    conPreoperacionalDeHoy($conductor);

    $html = $this->actingAs($conductor)->get(route('tecnico.mis-ordenes'))->assertOk()->getContent();

    accionDeLivewire($html)->assertOk();
});

test('las acciones de Livewire del formulario del preoperacional no se bloquean', function () {
    $conductor = conductorSst();

    $html = $this->actingAs($conductor)->get(route('sst.preoperacional.inicio'))->assertOk()->getContent();

    accionDeLivewire($html)->assertOk();
});
