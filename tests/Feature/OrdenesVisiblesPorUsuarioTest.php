<?php

use App\Enums\TipoDocumento;
use App\Enums\TipoServicio;
use App\Livewire\Admin\ManageUsers;
use App\Livewire\Coordinador\OrdenesTrabajoIndex;
use App\Models\OrdenJob;
use App\Models\personals;
use App\Models\Proceso;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

beforeEach(function () {
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    Permission::create(['name' => 'ordenes.ver', 'guard_name' => 'web']);
    Permission::create(['name' => 'usuarios.ver', 'guard_name' => 'web']);

    Role::create(['name' => 'Coordinador', 'guard_name' => 'web'])
        ->givePermissionTo('ordenes.ver');
    Role::create(['name' => 'Administrador', 'guard_name' => 'web'])
        ->givePermissionTo(['ordenes.ver', 'usuarios.ver']);

    $this->procesoSuspensiones = Proceso::create(['nombre' => 'Auditoría de Suspensiones']);
    $this->procesoPericiales = Proceso::create(['nombre' => 'Servicios Periciales']);

    $this->auditoriaSuspensiones = OrdenJob::factory()->create([
        'tipo_servicio' => TipoServicio::AuditoriaCampo,
        'proceso_id' => $this->procesoSuspensiones->id,
    ]);
    $this->auditoriaPericial = OrdenJob::factory()->create([
        'tipo_servicio' => TipoServicio::AuditoriaCampo,
        'proceso_id' => $this->procesoPericiales->id,
    ]);
    $this->fraudePericial = OrdenJob::factory()->create([
        'tipo_servicio' => TipoServicio::Fraudes,
        'proceso_id' => $this->procesoPericiales->id,
    ]);
});

test('un usuario sin asignaciones ve todas las órdenes', function () {
    $user = User::factory()->create();
    $user->assignRole('Coordinador');
    $this->actingAs($user);

    Livewire::test(OrdenesTrabajoIndex::class)
        ->assertCanSeeTableRecords([$this->auditoriaSuspensiones, $this->auditoriaPericial, $this->fraudePericial]);
});

test('un usuario con servicios asignados solo ve órdenes de esos servicios', function () {
    $user = User::factory()->create(['servicios_visibles' => [TipoServicio::Fraudes->value]]);
    $user->assignRole('Coordinador');
    $this->actingAs($user);

    Livewire::test(OrdenesTrabajoIndex::class)
        ->assertCanSeeTableRecords([$this->fraudePericial])
        ->assertCanNotSeeTableRecords([$this->auditoriaSuspensiones, $this->auditoriaPericial]);
});

test('un usuario con procesos asignados solo ve órdenes de esos procesos', function () {
    $user = User::factory()->create();
    $user->assignRole('Coordinador');
    $user->procesosVisibles()->sync([$this->procesoSuspensiones->id]);
    $this->actingAs($user);

    Livewire::test(OrdenesTrabajoIndex::class)
        ->assertCanSeeTableRecords([$this->auditoriaSuspensiones])
        ->assertCanNotSeeTableRecords([$this->auditoriaPericial, $this->fraudePericial]);
});

test('con servicio y proceso asignados la orden debe cumplir ambos', function () {
    $user = User::factory()->create(['servicios_visibles' => [TipoServicio::AuditoriaCampo->value]]);
    $user->assignRole('Coordinador');
    $user->procesosVisibles()->sync([$this->procesoPericiales->id]);
    $this->actingAs($user);

    Livewire::test(OrdenesTrabajoIndex::class)
        ->assertCanSeeTableRecords([$this->auditoriaPericial])
        ->assertCanNotSeeTableRecords([$this->auditoriaSuspensiones, $this->fraudePericial]);
});

test('el administrador asigna servicios y procesos visibles al editar un usuario', function () {
    $admin = User::factory()->create();
    $admin->assignRole('Administrador');
    $this->actingAs($admin);

    $personal = personals::factory()->create();
    $usuario = User::factory()->create(['personals_id' => $personal->id]);
    $usuario->assignRole('Coordinador');

    Livewire::test(ManageUsers::class)
        ->callTableAction('edit', $usuario, data: [
            'tipo_documento' => TipoDocumento::cases()[0]->value,
            'numero_documento' => '123456789',
            'nombres' => 'Ana',
            'apellidos' => 'Pérez',
            'email' => $usuario->email,
            'estado' => true,
            'rol' => 'Coordinador',
            'servicios_visibles' => [TipoServicio::AuditoriaCampo->value],
            'procesos_visibles' => [$this->procesoSuspensiones->id],
        ])
        ->assertHasNoTableActionErrors();

    $usuario->refresh();

    expect($usuario->servicios_visibles)->toBe([TipoServicio::AuditoriaCampo->value])
        ->and($usuario->procesosVisibles()->pluck('procesos.id')->all())->toBe([$this->procesoSuspensiones->id]);
});

test('al quitar todas las asignaciones el usuario vuelve a ver todo', function () {
    $admin = User::factory()->create();
    $admin->assignRole('Administrador');
    $this->actingAs($admin);

    $personal = personals::factory()->create();
    $usuario = User::factory()->create([
        'personals_id' => $personal->id,
        'servicios_visibles' => [TipoServicio::Fraudes->value],
    ]);
    $usuario->assignRole('Coordinador');
    $usuario->procesosVisibles()->sync([$this->procesoPericiales->id]);

    Livewire::test(ManageUsers::class)
        ->callTableAction('edit', $usuario, data: [
            'tipo_documento' => TipoDocumento::cases()[0]->value,
            'numero_documento' => '987654321',
            'nombres' => 'Ana',
            'apellidos' => 'Pérez',
            'email' => $usuario->email,
            'estado' => true,
            'rol' => 'Coordinador',
            'servicios_visibles' => [],
            'procesos_visibles' => [],
        ])
        ->assertHasNoTableActionErrors();

    $usuario->refresh();

    expect($usuario->servicios_visibles)->toBe([])
        ->and($usuario->procesosVisibles()->count())->toBe(0);

    $this->actingAs($usuario);

    Livewire::test(OrdenesTrabajoIndex::class)
        ->assertCanSeeTableRecords([$this->auditoriaSuspensiones, $this->auditoriaPericial, $this->fraudePericial]);
});
