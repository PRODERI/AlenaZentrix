<?php

use App\Livewire\Admin\ConfiguracionModulos;
use App\Models\AjusteModulos;
use App\Models\Company;
use App\Models\SurveyRegistro;
use App\Models\User;
use Database\Seeders\PermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(fn () => AjusteModulos::olvidar());

function administradorDeModulos(?Company $empresa = null, string $rol = 'Administrador'): User
{
    test()->seed(PermissionsSeeder::class);
    $usuario = User::factory()->create(['company_id' => ($empresa ?? Company::factory()->create())->id]);
    $usuario->assignRole($rol);

    return $usuario;
}

function ocultarModulos(Company $empresa, array $modulos): void
{
    AjusteModulos::query()->create(['company_id' => $empresa->id, 'ocultos' => $modulos]);
    AjusteModulos::olvidar();
}

test('por defecto el menú muestra todos los módulos de Operaciones', function () {
    $admin = administradorDeModulos();

    $this->actingAs($admin)->get(route('dashboard'))
        ->assertSee(route('operaciones.ordenes-trabajo'), false)
        ->assertSee(route('operaciones.revision-medidores.index'), false)->assertSee(route('operaciones.survey-auditoria.index'), false)
        ->assertSee(route('sst.preoperacionales.index'), false);
    $this->actingAs($admin)->get(route('operaciones.revision-medidores.index'))->assertOk();
    $this->actingAs($admin)->get(route('operaciones.survey-auditoria.index'))->assertOk();
});

test('un módulo desactivado desaparece del menú y no se puede abrir por su dirección', function () {
    $admin = administradorDeModulos();
    ocultarModulos($admin->company, ['revision-medidores']);

    // Se revisa el enlace del menú, no el texto: «Revisión de Medidores» también es un tipo de servicio de las órdenes.
    $this->actingAs($admin)->get(route('dashboard'))
        ->assertDontSee(route('operaciones.revision-medidores.index'), false)
        ->assertSee(route('operaciones.survey-auditoria.index'), false)->assertSee(route('operaciones.ordenes-trabajo'), false);

    $this->actingAs($admin)->get(route('operaciones.revision-medidores.index'))->assertNotFound();
    $this->actingAs($admin)->get(route('operaciones.revision-medidores.importar'))->assertNotFound();
    $this->actingAs($admin)->get(route('operaciones.survey-auditoria.index'))->assertOk();
});

test('desactivar la auditoría de suspensiones cierra también el detalle y las fotos', function () {
    $admin = administradorDeModulos();
    $registro = SurveyRegistro::factory()->create(['company_id' => $admin->company_id]);
    ocultarModulos($admin->company, ['survey-auditoria']);

    $this->actingAs($admin)->get(route('dashboard'))
        ->assertDontSee(route('operaciones.survey-auditoria.index'), false)->assertSee(route('operaciones.revision-medidores.index'), false);
    $this->actingAs($admin)->get(route('operaciones.survey-auditoria.index'))->assertNotFound();
    $this->actingAs($admin)->get(route('operaciones.survey-auditoria.show', $registro))->assertNotFound();
});

test('Órdenes de Trabajo no se puede desactivar y sigue abriendo', function () {
    $admin = administradorDeModulos();
    ocultarModulos($admin->company, ['ordenes-trabajo', 'revision-medidores', 'survey-auditoria', 'sst-preoperacional']);

    expect(AjusteModulos::ocultosDe($admin->company_id))->toBe(['revision-medidores', 'survey-auditoria', 'sst-preoperacional']);
    $this->actingAs($admin)->get(route('operaciones.ordenes-trabajo'))->assertOk();
});

test('lo que oculta una empresa no afecta a las demás', function () {
    $a = administradorDeModulos();
    $b = administradorDeModulos();
    ocultarModulos($a->company, ['revision-medidores', 'survey-auditoria']);

    $this->actingAs($b)->get(route('operaciones.revision-medidores.index'))->assertOk();
    $this->actingAs($a)->get(route('operaciones.revision-medidores.index'))->assertNotFound();
});

test('el administrador activa y desactiva módulos desde Configuración', function () {
    $admin = administradorDeModulos();

    Livewire::actingAs($admin)->test(ConfiguracionModulos::class)
        ->assertSet('visibles', ['revision-medidores' => true, 'survey-auditoria' => true, 'sst-preoperacional' => true])
        ->set('visibles.revision-medidores', false)->call('guardar')->assertHasNoErrors();

    expect(AjusteModulos::activo('revision-medidores', $admin->company_id))->toBeFalse()
        ->and(AjusteModulos::activo('survey-auditoria', $admin->company_id))->toBeTrue()
        ->and(AjusteModulos::query()->count())->toBe(1);

    Livewire::actingAs($admin)->test(ConfiguracionModulos::class)
        ->assertSet('visibles', ['revision-medidores' => false, 'survey-auditoria' => true, 'sst-preoperacional' => true])
        ->set('visibles.revision-medidores', true)->call('guardar');

    expect(AjusteModulos::activo('revision-medidores', $admin->company_id))->toBeTrue()
        ->and(AjusteModulos::query()->count())->toBe(1);
});

test('guardar cambia solo la configuración de la propia empresa', function () {
    $admin = administradorDeModulos();
    $ajena = Company::factory()->create();
    ocultarModulos($ajena, ['survey-auditoria']);

    Livewire::actingAs($admin)->test(ConfiguracionModulos::class)->set('visibles.revision-medidores', false)->call('guardar');

    expect(AjusteModulos::ocultosDe($ajena->id))->toBe(['survey-auditoria'])
        ->and(AjusteModulos::ocultosDe($admin->company_id))->toBe(['revision-medidores']);
});

test('quien no tiene el permiso de configuración no entra a la pestaña', function () {
    $coordinador = administradorDeModulos(null, 'Coordinador');

    Livewire::actingAs($coordinador)->test(ConfiguracionModulos::class)->assertForbidden();
});

test('la pestaña aparece en Configuración y el nombre del componente coincide con su archivo en Linux', function () {
    $admin = administradorDeModulos();

    $this->actingAs($admin)->get(route('admin.configuracion'))->assertOk()
        ->assertSee('Módulos del menú')->assertSeeLivewire('admin.configuracion-modulos');

    expect(scandir(app_path('Livewire/Admin')))->toContain('ConfiguracionModulos.php');
});

test('un código de módulo desconocido guardado en la base se ignora', function () {
    $admin = administradorDeModulos();
    ocultarModulos($admin->company, ['modulo-inventado', 'revision-medidores']);

    expect(AjusteModulos::ocultosDe($admin->company_id))->toBe(['revision-medidores']);
});
