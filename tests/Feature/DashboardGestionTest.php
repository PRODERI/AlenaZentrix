<?php

use App\Enums\EstadoOrden;
use App\Filament\Widgets\AuditoriaPorEstadoChart;
use App\Filament\Widgets\EmbudoOrdenesChart;
use App\Filament\Widgets\IndicadoresGestionStats;
use App\Filament\Widgets\OrdenesPorSemanaChart;
use App\Filament\Widgets\OrdenesStatsOverview;
use App\Livewire\DashboardFiltros;
use App\Livewire\SeguimientoOrdenes;
use App\Models\OrdenJob;
use App\Models\personals;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-06-17 12:00:00');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    Permission::create(['name' => 'ordenes.ver', 'guard_name' => 'web']);

    $user = User::factory()->create();
    $user->givePermissionTo('ordenes.ver');
    $this->actingAs($user);
});

function ordenCompletada(string $creada, string $completada, array $atributos = []): OrdenJob
{
    return OrdenJob::factory()->create([
        'estado' => EstadoOrden::Completada,
        'created_at' => $creada,
        'fecha_asignacion' => $creada,
        'fecha_completado' => $completada,
        'fecha_limite' => null,
        ...$atributos,
    ]);
}

test('los indicadores de gestión miden el periodo y lo comparan con el anterior', function () {
    ordenCompletada('2026-06-10', '2026-06-12', ['fecha_limite' => '2026-06-12', 'resultado' => 'positivo']);
    ordenCompletada('2026-06-10', '2026-06-14', ['fecha_limite' => '2026-06-11', 'resultado' => 'negativo']);
    ordenCompletada('2026-05-01', '2026-05-02', ['resultado' => 'negativo']);

    $stats = (fn () => $this->getStats())->call(new IndicadoresGestionStats);

    expect(array_map(fn ($s) => $s->getValue(), $stats))->toBe(['2', '50 %', '3 días', '50 %'])
        ->and($stats[0]->getDescription())->toContain('antes: 1');
});

test('el recorrido cuenta las órdenes creadas en cada paso', function () {
    ordenCompletada('2026-06-10', '2026-06-12', ['personals_id' => personals::factory()->create()->id]);
    OrdenJob::factory()->create(['created_at' => '2026-06-11']);
    OrdenJob::factory()->create(['created_at' => '2026-01-01']);

    $data = (fn () => $this->getData())->call(new EmbudoOrdenesChart);

    expect($data['datasets'][0]['data'])->toBe([2, 1, 1, 1, 0]);
});

test('la gráfica semanal agrupa creadas y completadas de lunes a domingo', function () {
    ordenCompletada('2026-06-08', '2026-06-15');
    OrdenJob::factory()->create(['created_at' => '2026-06-14']);

    $data = (fn () => $this->getData())->call(new OrdenesPorSemanaChart);

    expect($data['labels'])->toHaveCount(12)
        ->and(array_slice($data['labels'], -2))->toBe(['08/06', '15/06'])
        ->and(array_slice($data['datasets'][0]['data'], -2))->toBe([2, 0])
        ->and(array_slice($data['datasets'][1]['data'], -2))->toBe([0, 1]);
});

test('el seguimiento muestra las zonas con hallazgos y el desempeño por técnico', function () {
    $tecnico = personals::factory()->create(['nombres' => 'Ana', 'apellidos' => 'Ruiz']);
    OrdenJob::factory()->create(['personals_id' => $tecnico->id, 'fecha_limite' => '2026-06-01', 'created_at' => '2026-06-01']);
    ordenCompletada('2026-06-10', '2026-06-12', ['personals_id' => $tecnico->id, 'barrio' => 'El Prado', 'resultado' => 'positivo']);
    OrdenJob::factory()->create(['barrio' => ' el  prado ', 'resultado' => 'negativo']);
    OrdenJob::factory()->create(['barrio' => 'Boston', 'resultado' => 'negativo']);
    OrdenJob::factory()->create(['barrio' => 'Centro', 'resultado' => 'positivo', 'created_at' => '2026-01-01']);

    Livewire::test(SeguimientoOrdenes::class)
        ->assertViewHas('zonas', fn ($zonas) => $zonas->items() === [
            ['barrio' => 'EL PRADO', 'con_resultado' => 2, 'positivos' => 1, 'efectividad' => 50.0],
        ])
        ->assertViewHas('tecnicos', fn ($filas) => $filas->total() === 1 && $filas->first()['avance'] === 50.0 && $filas->first()['vencidas'] === 1)
        ->assertSee('EL PRADO')
        ->assertSee('Ana Ruiz');
});

test('las zonas se paginan de diez en diez', function () {
    foreach (range(1, 11) as $numero) {
        OrdenJob::factory()->create(['barrio' => "Barrio {$numero}", 'resultado' => 'positivo']);
    }

    Livewire::test(SeguimientoOrdenes::class)
        ->assertViewHas('zonas', fn ($zonas) => $zonas->total() === 11 && $zonas->count() === 10)
        ->call('gotoPage', 2, 'zonas')
        ->assertViewHas('zonas', fn ($zonas) => $zonas->count() === 1);
});

test('el seguimiento exige permiso para ver órdenes', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test(SeguimientoOrdenes::class)->assertForbidden();
});

test('completadas muestra el total y compara los mismos días del mes anterior', function () {
    ordenCompletada('2026-06-01', '2026-06-05');
    ordenCompletada('2026-05-01', '2026-05-10');
    ordenCompletada('2026-05-01', '2026-05-30');

    $stat = (fn () => $this->getStats())->call(new OrdenesStatsOverview)[4];

    expect($stat->getValue())->toBe(3)
        ->and($stat->getDescription())->toBe('1 este mes (+0% vs. mismos días del mes anterior)');
});

test('las secciones nuevas se dibujan en pantalla', function (string $componente, string $texto) {
    ordenCompletada('2026-06-10', '2026-06-12');

    Livewire::withoutLazyLoading()
        ->test($componente)
        ->assertOk()
        ->assertSee($texto);
})->with([
    [IndicadoresGestionStats::class, 'Días promedio para cerrar'],
    [EmbudoOrdenesChart::class, 'Recorrido de las órdenes creadas'],
    [OrdenesPorSemanaChart::class, 'Órdenes por semana'],
    [SeguimientoOrdenes::class, 'Zonas con más hallazgos'],
]);

test('las tarjetas de gráficas de una misma fila tienen el mismo alto', function () {
    $html = $this->get(route('dashboard'))->assertOk()->getContent();

    expect(substr_count($html, '[&amp;_.fi-section]:h-full') + substr_count($html, '[&_.fi-section]:h-full'))->toBe(3);
});

test('el panel nombra la auditoría de fraudes como revisión B&CG', function () {
    Livewire::withoutLazyLoading()
        ->test(AuditoriaPorEstadoChart::class)
        ->assertSee('Estado de la Revisión B&CG');

    Livewire::test(DashboardFiltros::class)->assertSee('Revisión B&CG');
});
