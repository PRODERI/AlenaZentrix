<?php

use App\Enums\EstadoAuditoria;
use App\Enums\EstadoOrden;
use App\Enums\TipoServicio;
use App\Livewire\Tecnico\MisOrdenesIndex;
use App\Models\auditoria;
use App\Models\OrdenJob;
use App\Models\personals;
use App\Models\reportes;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function crearTecnico(): User
{
    $personal = personals::create([
        'tipo_documento' => 'CC',
        'numero_documento' => fake()->unique()->numerify('##########'),
        'nombres' => 'Ana',
        'apellidos' => 'Prueba',
        'telefono' => '3000000000',
        'cargo' => 'Técnico',
    ]);

    return User::create([
        'personals_id' => $personal->id,
        'email' => fake()->unique()->safeEmail(),
        'email_verified_at' => now(),
        'password' => Hash::make('password'),
        'estado' => true,
    ]);
}

test('muestra editar reporte para un turno de vigilancia rechazado aunque la orden siga en progreso', function () {
    $user = crearTecnico();

    $orden = OrdenJob::factory()->create([
        'personals_id' => $user->personals_id,
        'tipo_servicio' => TipoServicio::Vigilancia->value,
    ]);

    reportes::create([
        'orden_job_id' => $orden->id,
        'personals_id' => $user->personals_id,
        'numero_orden' => $orden->numero_orden,
        'requiere_correccion' => true,
    ]);

    expect($orden->fresh()->estado)->toBe(EstadoOrden::EnProgreso);

    Livewire::actingAs($user)
        ->test(MisOrdenesIndex::class)
        ->assertTableActionVisible('editar_reporte', $orden->fresh());
});

test('oculta editar reporte para vigilancia en progreso sin turnos marcados', function () {
    $user = crearTecnico();

    $orden = OrdenJob::factory()->create([
        'personals_id' => $user->personals_id,
        'tipo_servicio' => TipoServicio::Vigilancia->value,
    ]);

    reportes::create([
        'orden_job_id' => $orden->id,
        'personals_id' => $user->personals_id,
        'numero_orden' => $orden->numero_orden,
        'requiere_correccion' => false,
    ]);

    Livewire::actingAs($user)
        ->test(MisOrdenesIndex::class)
        ->assertTableActionHidden('editar_reporte', $orden->fresh());
});

test('las acciones se ven como botones con relleno y anchos en el celular', function () {
    $user = crearTecnico();
    OrdenJob::factory()->create([
        'personals_id' => $user->personals_id,
        'tipo_servicio' => TipoServicio::AuditoriaCampo->value,
        'estado' => EstadoOrden::Asignada->value,
    ]);

    Livewire::actingAs($user)
        ->test(MisOrdenesIndex::class)
        ->assertSeeHtml('fi-btn')
        ->assertSeeHtml('max-sm:w-full')
        ->assertSee('Iniciar');
});

test('en el celular cada orden se muestra en una tarjeta compacta con sus datos', function () {
    $user = crearTecnico();
    OrdenJob::factory()->create([
        'personals_id' => $user->personals_id,
        'tipo_servicio' => TipoServicio::AuditoriaCampo->value,
        'estado' => EstadoOrden::Asignada->value,
        'cliente' => 'ERICA PATRICIA JIMENEZ',
        'direccion' => 'URB FLOR DEL CAMPO MZ 4B',
        'contrato' => '4925947',
    ]);

    Livewire::actingAs($user)
        ->test(MisOrdenesIndex::class)
        ->assertSeeHtml('data-test="orden-tarjeta-movil"')
        ->assertSeeHtml('orden-fila')
        ->assertSeeHtml('columna-escritorio')
        ->assertSeeInOrder(['ERICA PATRICIA JIMENEZ', 'URB FLOR DEL CAMPO MZ 4B', 'Contrato', '4925947']);
});

test('la fecha límite se marca vencida, próxima o normal según el día y el estado', function () {
    $this->travelTo(now()->setDate(2026, 12, 10)->setTime(9, 0));

    $orden = fn (string $fecha, EstadoOrden $estado = EstadoOrden::Asignada): OrdenJob => new OrdenJob([
        'fecha_limite' => $fecha,
        'estado' => $estado->value,
    ]);

    expect($orden('2026-12-09')->vencimiento())->toBe('vencida')
        ->and($orden('2026-12-10')->vencimiento())->toBe('proxima')
        ->and($orden('2026-12-11')->vencimiento())->toBe('proxima')
        ->and($orden('2026-12-12')->vencimiento())->toBeNull()
        ->and($orden('2026-12-01', EstadoOrden::EnRevision)->vencimiento())->toBeNull()
        ->and($orden('2026-12-01', EstadoOrden::Completada)->vencimiento())->toBeNull();
});

test('la tarjeta muestra en rojo la fecha de una orden vencida', function () {
    $user = crearTecnico();
    OrdenJob::factory()->create([
        'personals_id' => $user->personals_id,
        'tipo_servicio' => TipoServicio::AuditoriaCampo->value,
        'estado' => EstadoOrden::Asignada->value,
        'fecha_limite' => now()->subDays(2),
    ]);

    Livewire::actingAs($user)
        ->test(MisOrdenesIndex::class)
        ->assertSeeHtml('data-test="fecha-limite-vencida"')
        ->assertSee('Venció');
});

test('la pestaña pendientes muestra solo las órdenes por atender y la de completadas solo las completadas', function () {
    $user = crearTecnico();
    $pendiente = OrdenJob::factory()->create([
        'personals_id' => $user->personals_id,
        'tipo_servicio' => TipoServicio::AuditoriaCampo->value,
        'estado' => EstadoOrden::Asignada->value,
    ]);
    $enRevision = OrdenJob::factory()->create([
        'personals_id' => $user->personals_id,
        'tipo_servicio' => TipoServicio::AuditoriaCampo->value,
        'estado' => EstadoOrden::EnRevision->value,
    ]);
    $completada = OrdenJob::factory()->create([
        'personals_id' => $user->personals_id,
        'tipo_servicio' => TipoServicio::AuditoriaCampo->value,
        'estado' => EstadoOrden::Completada->value,
    ]);

    Livewire::actingAs($user)
        ->test(MisOrdenesIndex::class)
        ->assertSet('pestana', MisOrdenesIndex::PENDIENTES)
        ->assertCanSeeTableRecords([$pendiente, $enRevision])
        ->assertCanNotSeeTableRecords([$completada])
        ->set('pestana', MisOrdenesIndex::COMPLETADAS)
        ->assertCanSeeTableRecords([$completada])
        ->assertCanNotSeeTableRecords([$pendiente, $enRevision]);
});

test('las pestañas muestran cuántas órdenes hay en cada una', function () {
    $user = crearTecnico();
    OrdenJob::factory()->count(2)->create([
        'personals_id' => $user->personals_id,
        'tipo_servicio' => TipoServicio::AuditoriaCampo->value,
        'estado' => EstadoOrden::Asignada->value,
    ]);
    OrdenJob::factory()->create([
        'personals_id' => $user->personals_id,
        'tipo_servicio' => TipoServicio::AuditoriaCampo->value,
        'estado' => EstadoOrden::Completada->value,
    ]);

    Livewire::actingAs($user)
        ->test(MisOrdenesIndex::class)
        ->assertSeeHtml('data-test="pestanas-mis-ordenes"')
        ->assertSeeInOrder(['Pendientes', '2', 'Completadas', '1'])
        ->assertSet('conteoPorPestana', [
            MisOrdenesIndex::PENDIENTES => 2,
            MisOrdenesIndex::COMPLETADAS => 1,
        ]);
});

test('una pestaña desconocida en la dirección vuelve a pendientes', function () {
    $user = crearTecnico();

    Livewire::actingAs($user)
        ->withQueryParams(['pestana' => 'otra'])
        ->test(MisOrdenesIndex::class)
        ->assertSet('pestana', MisOrdenesIndex::PENDIENTES);
});

test('no ofrece registrar auditoría en una visita de calidad de suspensiones completada', function () {
    $user = crearTecnico();
    $orden = OrdenJob::factory()->create([
        'personals_id' => $user->personals_id,
        'tipo_servicio' => TipoServicio::AuditoriaCampo->value,
        'tipo_auditoria_campo' => 'visita_calidad_suspensiones',
        'estado' => EstadoOrden::Completada->value,
    ]);
    $reporte = reportes::create([
        'orden_job_id' => $orden->id,
        'personals_id' => $user->personals_id,
        'numero_orden' => $orden->numero_orden,
    ]);
    auditoria::create(['reportes_id' => $reporte->id, 'estado' => EstadoAuditoria::PendienteAuditoria]);

    Livewire::actingAs($user)
        ->test(MisOrdenesIndex::class, ['pestana' => MisOrdenesIndex::COMPLETADAS])
        ->assertTableActionHidden('registrar_auditoria', $orden->fresh());
});

test('sí ofrece registrar auditoría en otros subtipos completados con auditoría pendiente', function () {
    $user = crearTecnico();
    $orden = OrdenJob::factory()->create([
        'personals_id' => $user->personals_id,
        'tipo_servicio' => TipoServicio::AuditoriaCampo->value,
        'tipo_auditoria_campo' => 'visita_calidad_emergencia',
        'estado' => EstadoOrden::Completada->value,
    ]);
    $reporte = reportes::create([
        'orden_job_id' => $orden->id,
        'personals_id' => $user->personals_id,
        'numero_orden' => $orden->numero_orden,
    ]);
    auditoria::create(['reportes_id' => $reporte->id, 'estado' => EstadoAuditoria::PendienteAuditoria]);

    Livewire::actingAs($user)
        ->test(MisOrdenesIndex::class, ['pestana' => MisOrdenesIndex::COMPLETADAS])
        ->assertTableActionVisible('registrar_auditoria', $orden->fresh());
});

test('no muestra vigilancias asignadas a otro técnico', function () {
    $user = crearTecnico();
    $otro = crearTecnico();

    $propia = OrdenJob::factory()->create([
        'personals_id' => $user->personals_id,
        'tipo_servicio' => TipoServicio::Vigilancia->value,
    ]);
    $ajena = OrdenJob::factory()->create([
        'personals_id' => $otro->personals_id,
        'tipo_servicio' => TipoServicio::Vigilancia->value,
    ]);
    $sinAsignar = OrdenJob::factory()->create([
        'personals_id' => null,
        'tipo_servicio' => TipoServicio::Vigilancia->value,
    ]);

    Livewire::actingAs($user)
        ->test(MisOrdenesIndex::class)
        ->assertCanSeeTableRecords([$propia])
        ->assertCanNotSeeTableRecords([$ajena, $sinAsignar]);
});
