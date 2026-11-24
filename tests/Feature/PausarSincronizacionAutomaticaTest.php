<?php

use App\Jobs\SincronizarSurvey123Job;
use App\Livewire\Admin\ConfiguracionSincronizacion;
use App\Models\AjusteSincronizacion;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\PermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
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

function administradorDeSincronizacion(Company $empresa): User
{
    test()->seed(PermissionsSeeder::class);
    $user = User::factory()->create(['company_id' => $empresa->id]);
    $user->assignRole('Administrador');

    return $user;
}

test('con la sincronización pausada el programador no lanza nada', function () {
    $empresa = Company::factory()->create();
    AjusteSincronizacion::create(['company_id' => $empresa->id, 'automatica' => false]);

    $this->artisan('survey123:sincronizar-programado')->assertSuccessful();

    Queue::assertNothingPushed();
});

test('sin ajuste guardado o con la automática activa sigue sincronizando', function () {
    $empresa = Company::factory()->create();

    $this->artisan('survey123:sincronizar-programado')->assertSuccessful();
    Queue::assertPushed(SincronizarSurvey123Job::class, 1);
});

test('el administrador pausa y reactiva la sincronización desde Configuración', function () {
    $empresa = Company::factory()->create();
    $admin = administradorDeSincronizacion($empresa);

    Livewire::actingAs($admin)->test(ConfiguracionSincronizacion::class)
        ->assertSet('automatica', true)
        ->set('automatica', false)
        ->call('guardar');

    expect(AjusteSincronizacion::automaticaActiva($empresa->id))->toBeFalse();

    Livewire::actingAs($admin)->test(ConfiguracionSincronizacion::class)
        ->assertSet('automatica', false)
        ->set('automatica', true)
        ->call('guardar');

    expect(AjusteSincronizacion::automaticaActiva($empresa->id))->toBeTrue();
});

test('quien no administra la configuración no puede abrir la pestaña', function () {
    $this->seed(PermissionsSeeder::class);
    $user = User::factory()->create(['company_id' => Company::factory()->create()->id]);

    Livewire::actingAs($user)->test(ConfiguracionSincronizacion::class)->assertForbidden();
});

test('la página de Configuración muestra la pestaña', function () {
    $admin = administradorDeSincronizacion(Company::factory()->create());

    $this->actingAs($admin)->get(route('admin.configuracion'))
        ->assertOk()->assertSeeLivewire('admin.configuracion-sincronizacion');
});
