<?php

use App\Enums\TipoServicio;
use App\Models\Company;
use App\Models\OrdenJob;
use App\Models\personals;
use App\Models\User;
use Database\Seeders\PermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(PermissionsSeeder::class);
    $this->empresa = Company::factory()->create();
});

function usuarioDeOrdenShow(Company $empresa, string $rol): User
{
    $personal = personals::create([
        'tipo_documento' => 'CC',
        'numero_documento' => fake()->unique()->numerify('##########'),
        'nombres' => 'Ana',
        'apellidos' => 'Prueba',
        'telefono' => '3000000000',
        'cargo' => 'Técnico',
    ]);

    $usuario = User::create([
        'personals_id' => $personal->id,
        'email' => fake()->unique()->safeEmail(),
        'email_verified_at' => now(),
        'password' => Hash::make('password'),
        'estado' => true,
        'company_id' => $empresa->id,
    ]);
    $usuario->assignRole($rol);

    return conPreoperacionalDeHoy($usuario);
}

test('el técnico asignado abre el detalle de su orden', function () {
    $tecnico = usuarioDeOrdenShow($this->empresa, 'Lector');
    $orden = OrdenJob::factory()->create(['company_id' => $this->empresa->id, 'personals_id' => $tecnico->personals_id]);

    $this->actingAs($tecnico)->get(route('tecnico.ordenes.show', $orden))->assertOk();
});

test('un técnico no abre el detalle de una orden asignada a otro ni de una sin asignar', function (string $tipoServicio) {
    $tecnico = usuarioDeOrdenShow($this->empresa, 'Lector');
    $otro = usuarioDeOrdenShow($this->empresa, 'Lector');

    $ajena = OrdenJob::factory()->create(['company_id' => $this->empresa->id, 'personals_id' => $otro->personals_id, 'tipo_servicio' => $tipoServicio]);
    $sinAsignar = OrdenJob::factory()->create(['company_id' => $this->empresa->id, 'personals_id' => null, 'tipo_servicio' => $tipoServicio]);

    $this->actingAs($tecnico)->get(route('tecnico.ordenes.show', $ajena))->assertForbidden();
    $this->actingAs($tecnico)->get(route('tecnico.ordenes.show', $sinAsignar))->assertForbidden();
})->with([
    'investigación' => TipoServicio::Investigacion->value,
    'vigilancia' => TipoServicio::Vigilancia->value,
]);

test('quien puede ver todas las órdenes abre el detalle de una orden ajena', function () {
    $administrador = usuarioDeOrdenShow($this->empresa, 'Administrador');
    $otro = usuarioDeOrdenShow($this->empresa, 'Lector');
    $orden = OrdenJob::factory()->create(['company_id' => $this->empresa->id, 'personals_id' => $otro->personals_id]);

    $this->actingAs($administrador)->get(route('tecnico.ordenes.show', $orden))->assertOk();
});
