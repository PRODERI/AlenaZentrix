<?php

use App\Livewire\Coordinador\SurveyAuditoria\SurveyRegistrosIndex;
use App\Livewire\Coordinador\SurveyAuditoria\TecnicosContratistas;
use App\Models\AjusteModulos;
use App\Models\CambioContratistaTecnico;
use App\Models\Company;
use App\Models\Contratista;
use App\Models\SurveyRegistro;
use App\Models\TecnicoSurvey;
use App\Models\User;
use App\Services\survey123\CatalogoDeTecnicos;
use Database\Seeders\PermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(fn () => AjusteModulos::olvidar());

function tecConUsuario(string $rol = 'Coordinador', ?Company $empresa = null): User
{
    if (! Role::query()->exists()) {
        test()->seed(PermissionsSeeder::class);
    }

    $usuario = User::factory()->create(['company_id' => ($empresa ?? Company::factory()->create())->id]);
    $usuario->assignRole($rol);

    return $usuario;
}

function tecRegistro(Company $empresa, string $tecnico): SurveyRegistro
{
    $registro = SurveyRegistro::factory()->create(['company_id' => $empresa->id, 'tecnico' => $tecnico]);
    app(CatalogoDeTecnicos::class)->enlazar($registro);

    return $registro->refresh();
}

// ---------------------------------------------------------------- catálogo

test('cada nombre crea un solo técnico con su UUID, sin importar mayúsculas, y no se mezcla entre empresas', function () {
    $empresa = Company::factory()->create();
    $a = tecRegistro($empresa, 'Luis Quiroga');
    $b = tecRegistro($empresa, 'LUIS QUIROGA');
    $c = tecRegistro($empresa, 'Ana Gómez');
    $otra = tecRegistro(Company::factory()->create(), 'Luis Quiroga');

    expect($a->tecnico_survey_id)->toBe($b->tecnico_survey_id)
        ->and($a->tecnico_survey_id)->not->toBe($c->tecnico_survey_id)
        ->and($otra->tecnico_survey_id)->not->toBe($a->tecnico_survey_id)
        ->and(Str::isUuid($a->tecnico_survey_id))->toBeTrue()
        ->and(TecnicoSurvey::query()->withoutGlobalScopes()->count())->toBe(3);
});

test('al asignar la contratista, los registros que no tenían quedan con ella y queda registrado quién la asignó', function () {
    $usuario = tecConUsuario();
    $empresa = $usuario->company;
    $r1 = tecRegistro($empresa, 'Luis Quiroga');
    $r2 = tecRegistro($empresa, 'Luis Quiroga');
    $cic = Contratista::factory()->create(['company_id' => $empresa->id, 'nombre' => 'CIC']);

    app(CatalogoDeTecnicos::class)->asignarContratista($r1->tecnicoSurvey, $cic, $usuario);

    $nuevo = tecRegistro($empresa, 'Luis Quiroga');
    $cambio = CambioContratistaTecnico::query()->sole();

    expect($r1->refresh()->contratista_id)->toBe($cic->id)
        ->and($r2->refresh()->contratista_id)->toBe($cic->id)
        ->and($nuevo->contratista_id)->toBe($cic->id)
        ->and($cambio->user_id)->toBe($usuario->id)
        ->and($cambio->contratista_anterior_id)->toBeNull()
        ->and($cambio->registros_actualizados)->toBe(2);
});

test('si el técnico cambia de contratista, lo ya reportado sigue con la anterior salvo que sea una corrección', function () {
    $usuario = tecConUsuario();
    $empresa = $usuario->company;
    $viejo = tecRegistro($empresa, 'Luis Quiroga');
    $tecnico = $viejo->tecnicoSurvey;
    $cic = Contratista::factory()->create(['company_id' => $empresa->id, 'nombre' => 'CIC']);
    $estrategia = Contratista::factory()->create(['company_id' => $empresa->id, 'nombre' => 'Estrategia Empresarial']);
    $catalogo = app(CatalogoDeTecnicos::class);

    $catalogo->asignarContratista($tecnico, $cic, $usuario);
    $catalogo->asignarContratista($tecnico->refresh(), $estrategia, $usuario);
    $despues = tecRegistro($empresa, 'Luis Quiroga');

    expect($viejo->refresh()->contratista_id)->toBe($cic->id)
        ->and($despues->contratista_id)->toBe($estrategia->id);

    $catalogo->asignarContratista($tecnico->refresh(), $cic, $usuario, corregirAnteriores: true);

    expect($viejo->refresh()->contratista_id)->toBe($cic->id)
        ->and($despues->refresh()->contratista_id)->toBe($cic->id)
        ->and(CambioContratistaTecnico::query()->count())->toBe(3)
        ->and(CambioContratistaTecnico::query()->latest('id')->first()->corrigio_anteriores)->toBeTrue();
});

// ---------------------------------------------------------------- pantalla

test('la pantalla solo la ven Administrador y Coordinador, y su dirección no la captura el detalle de un registro', function () {
    $this->actingAs(tecConUsuario('Lector'))->get(route('operaciones.survey-auditoria.tecnicos'))->assertForbidden();
    $this->actingAs(tecConUsuario('Coordinador'))->get(route('operaciones.survey-auditoria.tecnicos'))->assertOk()->assertSee('Técnicos y contratistas');
    $this->actingAs(tecConUsuario('Administrador'))->get(route('operaciones.survey-auditoria.tecnicos'))->assertOk();
});

test('se crea una contratista y no se permite repetir el nombre en la misma empresa', function () {
    $usuario = tecConUsuario();

    Livewire::actingAs($usuario)->test(TecnicosContratistas::class)
        ->set('nuevaContratista', '  CIC ')
        ->call('crearContratista')
        ->assertHasNoErrors()
        ->set('nuevaContratista', 'CIC')
        ->call('crearContratista')
        ->assertHasErrors('nuevaContratista');

    expect(Contratista::query()->withoutGlobalScopes()->where('company_id', $usuario->company_id)->pluck('nombre')->all())->toBe(['CIC']);
});

test('muestra primero los técnicos sin contratista, se asignan una vez y luego ya no se pide', function () {
    $usuario = tecConUsuario();
    $empresa = $usuario->company;
    $registro = tecRegistro($empresa, 'Luis Quiroga');
    tecRegistro($empresa, 'Ana Gómez');
    $cic = Contratista::factory()->create(['company_id' => $empresa->id, 'nombre' => 'CIC']);
    $tecnico = $registro->tecnicoSurvey;

    $pantalla = Livewire::actingAs($usuario)->test(TecnicosContratistas::class)
        ->assertSet('filtro', 'sin')
        ->assertSee('Faltan 2 técnicos por asignar.')
        ->assertSee($tecnico->id)
        ->call('asignar', $tecnico->id)
        ->assertHasErrors("eleccion.{$tecnico->id}")
        ->set("eleccion.{$tecnico->id}", $cic->id)
        ->call('asignar', $tecnico->id)
        ->assertHasNoErrors()
        ->assertSee('Falta 1 técnico por asignar.');

    expect($tecnico->refresh()->contratista_id)->toBe($cic->id)
        ->and($registro->refresh()->contratista_id)->toBe($cic->id);

    $otra = Contratista::factory()->create(['company_id' => $empresa->id, 'nombre' => 'Otra']);
    $pantalla->set("eleccion.{$tecnico->id}", $otra->id)->call('asignar', $tecnico->id);

    expect($tecnico->refresh()->contratista_id)->toBe($cic->id);

    $pantalla->set('filtro', '')->assertSee('Asignada por');
});

test('cambiar la contratista pide una distinta y solo corrige lo anterior si se marca', function () {
    $usuario = tecConUsuario();
    $empresa = $usuario->company;
    $registro = tecRegistro($empresa, 'Luis Quiroga');
    $tecnico = $registro->tecnicoSurvey;
    $cic = Contratista::factory()->create(['company_id' => $empresa->id, 'nombre' => 'CIC']);
    $estrategia = Contratista::factory()->create(['company_id' => $empresa->id, 'nombre' => 'Estrategia Empresarial']);
    app(CatalogoDeTecnicos::class)->asignarContratista($tecnico, $cic, $usuario);

    Livewire::actingAs($usuario)->test(TecnicosContratistas::class)
        ->call('cambiar', $tecnico->id)
        ->set('contratistaNueva', $cic->id)
        ->call('guardarCambio')
        ->assertHasErrors('contratistaNueva')
        ->set('contratistaNueva', $estrategia->id)
        ->call('guardarCambio')
        ->assertHasNoErrors()
        ->assertSet('cambiando', null);

    expect($tecnico->refresh()->contratista_id)->toBe($estrategia->id)
        ->and($registro->refresh()->contratista_id)->toBe($cic->id);

    Livewire::actingAs($usuario)->test(TecnicosContratistas::class)
        ->call('cambiar', $tecnico->id)
        ->set('contratistaNueva', $cic->id)
        ->set('corregirAnteriores', true)
        ->call('guardarCambio');

    expect($registro->refresh()->contratista_id)->toBe($cic->id);
});

test('no se ven ni se pueden asignar técnicos o contratistas de otra empresa', function () {
    $usuario = tecConUsuario();
    $ajeno = tecRegistro(Company::factory()->create(), 'Técnico Ajeno')->tecnicoSurvey;
    $propia = Contratista::factory()->create(['company_id' => $usuario->company_id]);

    Livewire::actingAs($usuario)->test(TecnicosContratistas::class)
        ->set('filtro', '')
        ->assertDontSee('Técnico Ajeno')
        ->set("eleccion.{$ajeno->id}", $propia->id)
        ->call('asignar', $ajeno->id)
        ->assertNotFound();

    expect($ajeno->refresh()->contratista_id)->toBeNull();
});

test('la tabla de técnicos se pagina de diez en diez', function () {
    $usuario = tecConUsuario();

    foreach (range(1, 12) as $i) {
        tecRegistro($usuario->company, sprintf('Técnico %02d', $i));
    }

    Livewire::actingAs($usuario)->test(TecnicosContratistas::class)
        ->assertSee('Técnico 10')
        ->assertDontSee('Técnico 11')
        ->call('nextPage')
        ->assertSee('Técnico 11');
});

test('la lista de registros tiene el botón para ir a técnicos y contratistas solo si tiene el permiso', function () {
    Livewire::actingAs(tecConUsuario('Coordinador'))->test(SurveyRegistrosIndex::class)
        ->assertSee('Técnicos y contratistas')->assertSee(route('operaciones.survey-auditoria.tecnicos'), false);
    Livewire::actingAs(tecConUsuario('Legal'))->test(SurveyRegistrosIndex::class)->assertDontSee('Técnicos y contratistas');
});
