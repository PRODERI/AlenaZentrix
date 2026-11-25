<?php

use App\Livewire\Coordinador\SurveyAuditoria\SurveyRegistroShow;
use App\Models\Company;
use App\Models\DecisionAuditoria;
use App\Models\SurveyRegistro;
use App\Models\User;
use Database\Seeders\PermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function usuarioDeSurvey(string $rol = 'Coordinador', ?int $empresa = null): User
{
    test()->seed(PermissionsSeeder::class);
    Storage::fake('s3');

    $usuario = User::factory()->create($empresa ? ['company_id' => $empresa] : []);
    $usuario->assignRole($rol);

    return $usuario;
}

function registroDeSurvey(User $usuario, string $fecha, array $extra = []): SurveyRegistro
{
    return SurveyRegistro::factory()->create(array_merge([
        'company_id' => $usuario->company_id,
        'fecha_registro' => $fecha,
        'suspension_ejecutada' => true,
    ], $extra));
}

test('la decisión se renderiza antes que las fotos del técnico y el formulario funciona', function () {
    $usuario = usuarioDeSurvey();
    $registro = registroDeSurvey($usuario, '2026-11-10 10:00:00');

    Livewire::actingAs($usuario)->test(SurveyRegistroShow::class, ['registro' => $registro])
        ->assertSeeInOrder(['Decisión de la auditoría', 'Registrar decisión', 'Fotos requeridas', 'Hallazgos de la auditoría', 'Datos reportados por el técnico', 'Fotos del técnico'])
        ->set('conclusion', 'aprobada')->call('registrarDecision')->assertHasNoErrors();

    expect(DecisionAuditoria::query()->count())->toBe(1);
});

test('al registrar la decisión se queda en el mismo registro, avisa y actualiza la decisión vigente', function () {
    $usuario = usuarioDeSurvey();
    $registro = registroDeSurvey($usuario, '2026-11-10 10:00:00');

    Livewire::actingAs($usuario)->test(SurveyRegistroShow::class, ['registro' => $registro])
        ->assertSee('Sin decisión')
        ->set('conclusion', 'aprobada')->call('registrarDecision')
        ->assertNoRedirect()
        ->assertDispatched('toast-show')
        ->assertSet('conclusion', '')
        ->assertDontSee('Sin decisión')
        ->assertSee('Registro cerrado con la decisión «Se aprueba»')
        ->assertDontSee('Ronda 1');
});

test('anterior y siguiente llevan a los registros vecinos de la misma lista y se deshabilitan en los extremos', function () {
    $usuario = usuarioDeSurvey();
    $masNuevo = registroDeSurvey($usuario, '2026-11-12 10:00:00');
    $medio = registroDeSurvey($usuario, '2026-11-11 10:00:00');
    $masViejo = registroDeSurvey($usuario, '2026-11-10 10:00:00');
    $noEjecutada = registroDeSurvey($usuario, '2026-11-11 11:00:00', ['suspension_ejecutada' => false]);

    $enlace = fn (SurveyRegistro $r): string => 'href="'.route('operaciones.survey-auditoria.show', $r).'"';

    Livewire::actingAs($usuario)->test(SurveyRegistroShow::class, ['registro' => $medio])
        ->assertSeeHtml($enlace($masNuevo))->assertSeeHtml($enlace($masViejo))->assertDontSeeHtml($enlace($noEjecutada))
        ->assertViewHas('anteriorId', $masNuevo->id)->assertViewHas('siguienteId', $masViejo->id);

    Livewire::actingAs($usuario)->test(SurveyRegistroShow::class, ['registro' => $masNuevo])
        ->assertViewHas('anteriorId', null)->assertViewHas('siguienteId', $medio->id);

    Livewire::actingAs($usuario)->test(SurveyRegistroShow::class, ['registro' => $masViejo])
        ->assertViewHas('anteriorId', $medio->id)->assertViewHas('siguienteId', null);

    Livewire::actingAs($usuario)->test(SurveyRegistroShow::class, ['registro' => $noEjecutada])
        ->assertViewHas('anteriorId', null)->assertViewHas('siguienteId', null);
});

test('con la misma fecha desempata por id como la lista y no cruza empresas', function () {
    $usuario = usuarioDeSurvey();
    $primero = registroDeSurvey($usuario, '2026-11-10 10:00:00');
    $segundo = registroDeSurvey($usuario, '2026-11-10 10:00:00');
    $otraEmpresa = Company::factory()->create();
    registroDeSurvey(User::factory()->make(['company_id' => $otraEmpresa->id]), '2026-11-10 10:00:00');
    registroDeSurvey(User::factory()->make(['company_id' => $otraEmpresa->id]), '2026-11-09 10:00:00');

    Livewire::actingAs($usuario)->test(SurveyRegistroShow::class, ['registro' => $primero])
        ->assertViewHas('anteriorId', $segundo->id)->assertViewHas('siguienteId', null);

    Livewire::actingAs($usuario)->test(SurveyRegistroShow::class, ['registro' => $segundo])
        ->assertViewHas('anteriorId', null)->assertViewHas('siguienteId', $primero->id);
});

test('quien no puede revisar no ve el formulario de la decisión', function () {
    $usuario = usuarioDeSurvey('Lector');
    $registro = registroDeSurvey($usuario, '2026-11-10 10:00:00');

    Livewire::actingAs($usuario)->test(SurveyRegistroShow::class, ['registro' => $registro])
        ->assertSee('Decisión de la auditoría')
        ->assertDontSee('Registrar decisión')
        ->assertDontSee('Usar esta sugerencia');
});
