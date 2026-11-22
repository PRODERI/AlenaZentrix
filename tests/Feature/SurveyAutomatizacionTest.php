<?php

use App\Jobs\SincronizarSurvey123Job;
use App\Livewire\Coordinador\SurveyAuditoria\SurveyRegistrosIndex;
use App\Models\Company;
use App\Models\User;
use App\Services\survey123\EstadoSincronizacion;
use App\Services\survey123\SaludDeSincronizacion;
use App\Services\TenantService;
use Database\Seeders\PermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    Queue::fake();

    config([
        'services.survey123.usuario' => 'usuario',
        'services.survey123.password' => 'clave',
        'services.survey123.sincronizacion_automatica' => true,
        'services.survey123.sincronizacion_cada_minutos' => 60,
        'services.survey123.empresa_id' => null,
    ]);
});

afterEach(fn () => Carbon::setTestNow());

test('el programador ejecuta la sincronización automática cada 10 minutos', function () {
    $this->artisan('schedule:list')->expectsOutputToContain('survey123:sincronizar-programado')->assertSuccessful();
});

test('lanza la sincronización en cola cuando toca', function () {
    $empresa = Company::factory()->create();

    $this->artisan('survey123:sincronizar-programado')->expectsOutputToContain('puesta en cola')->assertSuccessful();

    Queue::assertPushed(SincronizarSurvey123Job::class, fn ($job) => $job->companyId === $empresa->id);

    $estado = app(EstadoSincronizacion::class)->estado($empresa->id);
    expect($estado['estado'])->toBe('en_cola')->and($estado['usuario'])->toBe('Automática');
});

test('no hace nada si la sincronización automática está apagada', function () {
    Company::factory()->create();
    config(['services.survey123.sincronizacion_automatica' => false]);

    $this->artisan('survey123:sincronizar-programado')->assertSuccessful();

    Queue::assertNothingPushed();
});

test('se salta sola si faltan las credenciales', function (?string $usuario, ?string $password) {
    Company::factory()->create();
    config(['services.survey123.usuario' => $usuario, 'services.survey123.password' => $password]);

    $this->artisan('survey123:sincronizar-programado')->expectsOutputToContain('faltan las credenciales')->assertSuccessful();

    Queue::assertNothingPushed();
})->with([
    'sin usuario' => [null, 'clave'],
    'sin contraseña' => ['usuario', ''],
    'sin nada' => [null, null],
]);

test('no lanza otra mientras hay una en curso', function () {
    $empresa = Company::factory()->create();
    app(EstadoSincronizacion::class)->iniciar($empresa->id);

    $this->artisan('survey123:sincronizar-programado')->assertSuccessful();

    Queue::assertNothingPushed();
});

test('respeta el intervalo desde que terminó la última sincronización, sea manual o automática', function () {
    Carbon::setTestNow('2026-11-20 10:00:00');
    $empresa = Company::factory()->create();
    $servicio = app(EstadoSincronizacion::class);
    $servicio->iniciar($empresa->id, 'Ana');
    $servicio->terminar($empresa->id, ['nuevos' => 0, 'actualizados' => 0, 'sin_cambios' => 0, 'fotos' => 0, 'errores' => 0]);

    Carbon::setTestNow('2026-11-20 10:59:00');
    $this->artisan('survey123:sincronizar-programado')->assertSuccessful();
    Queue::assertNothingPushed();

    Carbon::setTestNow('2026-11-20 11:01:00');
    $this->artisan('survey123:sincronizar-programado')->assertSuccessful();
    Queue::assertPushed(SincronizarSurvey123Job::class, 1);
});

test('el intervalo configurable nunca baja de 5 minutos', function () {
    Carbon::setTestNow('2026-11-20 10:00:00');
    $empresa = Company::factory()->create();
    config(['services.survey123.sincronizacion_cada_minutos' => 1]);
    $servicio = app(EstadoSincronizacion::class);
    $servicio->iniciar($empresa->id);
    $servicio->terminar($empresa->id, ['nuevos' => 0, 'actualizados' => 0, 'sin_cambios' => 0, 'fotos' => 0, 'errores' => 0]);

    Carbon::setTestNow('2026-11-20 10:03:00');
    $this->artisan('survey123:sincronizar-programado')->assertSuccessful();
    Queue::assertNothingPushed();
});

test('tras un fallo reintenta cuando pasa el intervalo', function () {
    Carbon::setTestNow('2026-11-20 10:00:00');
    $empresa = Company::factory()->create();
    $servicio = app(EstadoSincronizacion::class);
    $servicio->iniciar($empresa->id);
    $servicio->fallar($empresa->id, 'sin conexión');

    Carbon::setTestNow('2026-11-20 11:05:00');
    $this->artisan('survey123:sincronizar-programado')->assertSuccessful();

    Queue::assertPushed(SincronizarSurvey123Job::class, 1);
});

test('con varias empresas y sin indicar cuál, se salta', function () {
    Company::factory()->count(2)->create();

    $this->artisan('survey123:sincronizar-programado')->expectsOutputToContain('hay varias empresas')->assertSuccessful();

    Queue::assertNothingPushed();
});

test('con varias empresas usa la configurada', function () {
    [$a, $b] = [Company::factory()->create(), Company::factory()->create()];
    config(['services.survey123.empresa_id' => $b->id]);

    $this->artisan('survey123:sincronizar-programado')->assertSuccessful();

    Queue::assertPushed(SincronizarSurvey123Job::class, fn ($job) => $job->companyId === $b->id);
    Queue::assertNotPushed(SincronizarSurvey123Job::class, fn ($job) => $job->companyId === $a->id);
});

test('sin ninguna empresa no hace nada', function () {
    $this->artisan('survey123:sincronizar-programado')->assertSuccessful();

    Queue::assertNothingPushed();
});

test('la sincronización automática no deja la lista del botón bloqueada: el botón respeta su estado', function () {
    $empresa = Company::factory()->create();
    $this->artisan('survey123:sincronizar-programado')->assertSuccessful();

    expect(app(EstadoSincronizacion::class)->enCurso($empresa->id))->toBeTrue()
        ->and(app(EstadoSincronizacion::class)->iniciar($empresa->id))->toBe('Ya hay una sincronización en curso.');
});

// ── Rastro de por qué no sincroniza y aviso en pantalla ──────────────────────

test('si faltan las credenciales deja el motivo guardado y en el registro de la aplicación', function () {
    Company::factory()->create();
    config(['services.survey123.usuario' => null]);
    Log::spy();

    $this->artisan('survey123:sincronizar-programado')->assertSuccessful();

    $omision = app(SaludDeSincronizacion::class)->omision();
    expect($omision['motivo'])->toBe('credenciales')->and($omision['texto'])->toContain('usuario o la contraseña');
    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $mensaje) => str_contains($mensaje, 'se omitió'));
});

test('con varias empresas y sin SURVEY123_EMPRESA_ID deja ese motivo, y el registro no se repite cada 10 minutos', function () {
    Company::factory()->count(2)->create();
    Log::spy();

    $this->artisan('survey123:sincronizar-programado')->assertSuccessful();
    $this->artisan('survey123:sincronizar-programado')->assertSuccessful();
    $this->artisan('survey123:sincronizar-programado')->assertSuccessful();

    expect(app(SaludDeSincronizacion::class)->omision()['motivo'])->toBe('empresa');
    Log::shouldHaveReceived('warning')->once();
});

test('el registro de la aplicación se repite cuando pasa una hora con el mismo motivo', function () {
    Carbon::setTestNow('2026-11-22 10:00:00');
    Company::factory()->count(2)->create();
    Log::spy();

    $this->artisan('survey123:sincronizar-programado');
    Carbon::setTestNow('2026-11-22 11:05:00');
    $this->artisan('survey123:sincronizar-programado');

    Log::shouldHaveReceived('warning')->twice();
});

test('la omisión se borra cuando el programador vuelve a poder sincronizar o se apaga a propósito', function () {
    $empresa = Company::factory()->create();
    $salud = app(SaludDeSincronizacion::class);

    config(['services.survey123.password' => null]);
    $this->artisan('survey123:sincronizar-programado');
    expect($salud->omision())->not->toBeNull();

    config(['services.survey123.password' => 'clave']);
    $this->artisan('survey123:sincronizar-programado');
    expect($salud->omision())->toBeNull();
    Queue::assertPushed(SincronizarSurvey123Job::class, fn ($job) => $job->companyId === $empresa->id);

    config(['services.survey123.password' => null]);
    $this->artisan('survey123:sincronizar-programado');
    expect($salud->omision())->not->toBeNull();

    config(['services.survey123.sincronizacion_automatica' => false]);
    $this->artisan('survey123:sincronizar-programado');
    expect($salud->omision())->toBeNull();
});

test('el aviso dice por qué no corre la automática, desde cuándo y que hay que avisar a soporte', function () {
    Carbon::setTestNow('2026-11-22 10:00:00');
    app(SaludDeSincronizacion::class)->registrarOmision('empresa');
    Carbon::setTestNow('2026-11-22 13:00:00');

    $aviso = app(SaludDeSincronizacion::class)->aviso(null);

    expect($aviso)->toContain('no está corriendo')->toContain('hace 3 horas')->toContain('varias empresas')->toContain('soporte');
});

test('avisa cuando lleva más de cuatro veces el intervalo (mínimo una hora) sin sincronizar y no antes', function () {
    config(['services.survey123.sincronizacion_cada_minutos' => 15]);
    $empresa = Company::factory()->create();
    $estados = app(EstadoSincronizacion::class);
    $salud = app(SaludDeSincronizacion::class);

    Carbon::setTestNow('2026-11-22 08:00:00');
    $estados->iniciar($empresa->id);
    $estados->terminar($empresa->id, ['nuevos' => 0, 'actualizados' => 0, 'sin_cambios' => 0, 'fotos' => 0, 'errores' => 0]);

    Carbon::setTestNow('2026-11-22 08:50:00');
    expect($salud->aviso($empresa->id))->toBeNull();

    Carbon::setTestNow('2026-11-22 10:00:00');
    expect($salud->aviso($empresa->id))->toContain('Hace 2 horas')->toContain('cada 15 min')->toContain('soporte');

    // Con un intervalo largo el plazo crece: 4 × 60 = 240 min.
    config(['services.survey123.sincronizacion_cada_minutos' => 60]);
    expect($salud->aviso($empresa->id))->toBeNull();
});

test('no avisa de atraso si hay una sincronización en curso, si la automática está apagada o si aún no hay historial', function () {
    $empresa = Company::factory()->create();
    $estados = app(EstadoSincronizacion::class);
    $salud = app(SaludDeSincronizacion::class);

    expect($salud->aviso($empresa->id))->toBeNull(); // sin historial

    Carbon::setTestNow('2026-11-22 08:00:00');
    $estados->iniciar($empresa->id);
    $estados->terminar($empresa->id, ['nuevos' => 0, 'actualizados' => 0, 'sin_cambios' => 0, 'fotos' => 0, 'errores' => 0]);

    Carbon::setTestNow('2026-11-22 20:00:00');
    config(['services.survey123.sincronizacion_automatica' => false]);
    expect($salud->aviso($empresa->id))->toBeNull(); // apagada a propósito

    config(['services.survey123.sincronizacion_automatica' => true]);
    $estados->iniciar($empresa->id);
    expect($salud->aviso($empresa->id))->toBeNull(); // ya hay una en curso
});

test('la pantalla de registros muestra el aviso a quien puede sincronizar y no a quien solo consulta', function () {
    test()->seed(PermissionsSeeder::class);
    $empresa = Company::factory()->create();
    app(SaludDeSincronizacion::class)->registrarOmision('credenciales');
    app(TenantService::class)->set($empresa);

    $coordinador = User::factory()->create(['company_id' => $empresa->id]);
    $coordinador->assignRole('Coordinador');
    $legal = User::factory()->create(['company_id' => $empresa->id]);
    $legal->assignRole('Legal');

    Livewire::actingAs($coordinador)->test(SurveyRegistrosIndex::class)
        ->assertSee('Atención:')->assertSee('no está corriendo')->assertSee('usuario o la contraseña');
    Livewire::actingAs($legal)->test(SurveyRegistrosIndex::class)->assertDontSee('no está corriendo');
});

test('la pantalla no muestra ningún aviso cuando todo va bien', function () {
    test()->seed(PermissionsSeeder::class);
    $empresa = Company::factory()->create();
    app(TenantService::class)->set($empresa);
    $coordinador = User::factory()->create(['company_id' => $empresa->id]);
    $coordinador->assignRole('Coordinador');

    Livewire::actingAs($coordinador)->test(SurveyRegistrosIndex::class)->assertDontSee('Atención:');
});
