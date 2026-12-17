<?php

use App\Enums\TipoServicio;
use App\Livewire\Informes\InformesIndex;
use App\Models\OrdenJob;
use App\Models\personals;
use App\Models\reportes;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

function usuarioConPermisos(array $permisos, ?string $personalId = null): User
{
    $user = User::factory()->create(['personals_id' => $personalId]);

    foreach ($permisos as $permiso) {
        $user->givePermissionTo(Permission::firstOrCreate(['name' => $permiso, 'guard_name' => 'web']));
    }

    return $user;
}

/** @return array<int, string> números de orden de la vista previa */
function ordenesEnVistaPrevia(User $user): array
{
    return collect(Livewire::actingAs($user)->test(InformesIndex::class)->call('generarVista')->get('preview'))
        ->pluck('N° Orden')->unique()->values()->all();
}

/** @return array<int, array<int, mixed>> filas del Excel, sin la cabecera */
function filasDelExcel(User $user): array
{
    test()->actingAs($user);
    $componente = new InformesIndex;
    [, $filas] = (fn () => $this->xlsxUnificado())->call($componente);

    return $filas;
}

beforeEach(function () {
    $this->propio = personals::factory()->create();
    $this->otro = personals::factory()->create();
    $this->lector = usuarioConPermisos(['mis-ordenes.ver', 'informes.tecnico'], $this->propio->id);

    OrdenJob::factory()->create(['numero_orden' => 'ODT-PROPIA', 'personals_id' => $this->propio->id]);
    OrdenJob::factory()->create(['numero_orden' => 'ODT-AJENA', 'personals_id' => $this->otro->id]);
    OrdenJob::factory()->create(['numero_orden' => 'ODT-SIN-ASIGNAR', 'personals_id' => null]);
});

test('el lector solo ve en la vista previa las órdenes que tiene asignadas', function () {
    expect(ordenesEnVistaPrevia($this->lector))->toBe(['ODT-PROPIA']);
});

test('el lector solo descarga en el Excel las órdenes que tiene asignadas', function () {
    expect(collect(filasDelExcel($this->lector))->pluck(0)->unique()->values()->all())->toBe(['ODT-PROPIA']);
});

test('en vigilancia el lector ve las órdenes donde registró turnos, pero solo sus turnos', function () {
    $vigilancia = OrdenJob::factory()->create([
        'numero_orden' => 'ODT-VIG', 'tipo_servicio' => TipoServicio::Vigilancia, 'personals_id' => $this->otro->id,
    ]);
    reportes::factory()->create(['orden_job_id' => $vigilancia->id, 'personals_id' => $this->propio->id, 'observaciones' => 'turno propio']);
    reportes::factory()->create(['orden_job_id' => $vigilancia->id, 'personals_id' => $this->otro->id, 'observaciones' => 'turno ajeno']);

    OrdenJob::factory()->create(['numero_orden' => 'ODT-VIG-AJENA', 'tipo_servicio' => TipoServicio::Vigilancia, 'personals_id' => $this->otro->id]);

    expect(ordenesEnVistaPrevia($this->lector))->toEqualCanonicalizing(['ODT-PROPIA', 'ODT-VIG']);

    $filasVigilancia = collect(filasDelExcel($this->lector))->filter(fn (array $fila) => $fila[0] === 'ODT-VIG');
    $texto = $filasVigilancia->flatten()->implode(' ');

    expect($filasVigilancia)->toHaveCount(1)
        ->and($texto)->toContain('turno propio')
        ->and($texto)->not->toContain('turno ajeno');
});

test('el lector sin personal vinculado no ve ninguna orden, ni las que no tienen asignado', function () {
    $sinPersonal = usuarioConPermisos(['mis-ordenes.ver', 'informes.tecnico']);

    expect(ordenesEnVistaPrevia($sinPersonal))->toBe([])
        ->and(filasDelExcel($sinPersonal))->toBe([]);
});

test('quien puede ver todas las órdenes sigue viendo todas, aunque también tenga mis-ordenes.ver', function () {
    $administrador = usuarioConPermisos(['ordenes.ver', 'mis-ordenes.ver', 'informes'], $this->propio->id);

    expect(ordenesEnVistaPrevia($administrador))->toEqualCanonicalizing(['ODT-PROPIA', 'ODT-AJENA', 'ODT-SIN-ASIGNAR']);
});

test('el auditor sigue viendo todas las órdenes de sus servicios', function () {
    $auditor = usuarioConPermisos(['auditorias.ver', 'informes.auditorias']);

    expect(ordenesEnVistaPrevia($auditor))->toEqualCanonicalizing(['ODT-PROPIA', 'ODT-AJENA', 'ODT-SIN-ASIGNAR']);
});
