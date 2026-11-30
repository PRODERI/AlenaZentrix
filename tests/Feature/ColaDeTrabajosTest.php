<?php

use App\Jobs\ArmarZipPdfAuditoriasJob;
use App\Jobs\ConsultarUbicacionDelContratoJob;
use App\Jobs\GenerarPdfParaZipAuditoriaJob;
use App\Jobs\GenerarZipReportesRevisionMedidoresJob;
use App\Jobs\ReauditarRegistrosJob;
use App\Jobs\RevisarFotosIAJob;
use App\Jobs\SincronizarSurvey123Job;
use App\Livewire\Admin\PanelDeCola;
use App\Models\Company;
use App\Models\SurveyRegistro;
use App\Models\User;
use App\Notifications\ZipPdfAuditoriasListoNotification;
use App\Services\ColaDeTrabajos;
use Database\Seeders\PermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function payloadDeTrabajo(object $trabajo): string
{
    return json_encode([
        'displayName' => $trabajo::class, 'job' => 'Illuminate\Queue\CallQueuedHandler@call', 'maxTries' => null,
        'data' => ['commandName' => $trabajo::class, 'command' => serialize($trabajo)],
    ]);
}

/** Pone un trabajo en la tabla de la cola: por defecto, listo para ejecutarse ahora. */
function ponerEnCola(object $trabajo, array $extra = []): int
{
    return DB::table('jobs')->insertGetId($extra + [
        'queue' => 'default', 'payload' => payloadDeTrabajo($trabajo), 'attempts' => 0, 'reserved_at' => null,
        'available_at' => time(), 'created_at' => time(),
    ]);
}

/** Pone un trabajo en la lista de fallidos y devuelve su uuid. */
function ponerFallido(object $trabajo, string $error = "RuntimeException: El GIS no respondió\n#0 trazas internas"): string
{
    $uuid = (string) Str::uuid();
    DB::table('failed_jobs')->insert([
        'uuid' => $uuid, 'connection' => 'database', 'queue' => 'default', 'payload' => payloadDeTrabajo($trabajo),
        'exception' => $error, 'failed_at' => now(),
    ]);

    return $uuid;
}

function administradorDeLaCola(?Company $empresa = null, string $rol = 'Administrador'): User
{
    test()->seed(PermissionsSeeder::class);
    $usuario = User::factory()->create(['company_id' => $empresa?->id ?? Company::factory()->create()->id]);
    $usuario->assignRole($rol);

    return $usuario;
}

// ── Lo que se ve y de quién ──────────────────────────────────────────────────

test('cada empresa ve solo sus trabajos pendientes, con su detalle, y los del sistema se cuentan sin detallar', function () {
    $a = Company::factory()->create();
    $b = Company::factory()->create();
    $usuarioA = User::factory()->create(['company_id' => $a->id]);
    $registroA = SurveyRegistro::factory()->create(['company_id' => $a->id, 'orden_trabajo' => '310111111']);
    $registroB = SurveyRegistro::factory()->create(['company_id' => $b->id, 'orden_trabajo' => '310222222']);

    ponerEnCola(new SincronizarSurvey123Job($a->id));
    ponerEnCola(new SincronizarSurvey123Job($b->id));
    ponerEnCola(new ReauditarRegistrosJob($a->id));
    ponerEnCola(new ConsultarUbicacionDelContratoJob($a->id, '600768'));
    ponerEnCola(new ConsultarUbicacionDelContratoJob($b->id, '999999'));
    ponerEnCola(new RevisarFotosIAJob($registroA->id));
    ponerEnCola(new RevisarFotosIAJob($registroB->id));
    ponerEnCola(new GenerarZipReportesRevisionMedidoresJob(['x'], $usuarioA->id));
    DB::table('jobs')->insert(['queue' => 'default', 'payload' => json_encode(['displayName' => 'Illuminate\Notifications\SendQueuedNotifications', 'data' => ['command' => 'O:1:"x":0:{}']]), 'attempts' => 0, 'available_at' => time(), 'created_at' => time()]);

    $resultado = app(ColaDeTrabajos::class)->pendientes($a->id);
    $trabajos = $resultado['trabajos'];

    expect($trabajos->pluck('nombre')->sort()->values()->all())->toBe([
        'Consultar el punto del contrato (GIS)', 'Revisión de fotos con IA', 'Sincronizar con Survey123',
        'Volver a auditar registros', 'ZIP de reportes de Revisión de Medidores',
    ])
        ->and($trabajos->pluck('detalle')->filter()->sort()->values()->all())->toBe(['Contrato 600768', 'OT 310111111'])
        ->and($resultado['del_sistema'])->toBe(1);

    expect(app(ColaDeTrabajos::class)->pendientes($b->id)['trabajos'])->toHaveCount(3);
});

test('los PDF del ZIP de auditoría se ven con su OT y el armado final en la empresa del usuario', function () {
    $empresa = Company::factory()->create();
    $usuario = User::factory()->create(['company_id' => $empresa->id]);
    $registro = SurveyRegistro::factory()->create(['company_id' => $empresa->id, 'orden_trabajo' => '310333333']);

    ponerEnCola(new GenerarPdfParaZipAuditoriaJob($registro->id, $usuario->id, 'carpeta', 'a.pdf'));
    ponerEnCola(new ArmarZipPdfAuditoriasJob('carpeta', 'z.zip', $usuario->id));

    $trabajos = app(ColaDeTrabajos::class)->pendientes($empresa->id)['trabajos'];

    expect($trabajos->pluck('nombre')->all())->toBe(['PDF para el ZIP de auditoría', 'Armar el ZIP de PDF de auditoría'])
        ->and($trabajos->first()['detalle'])->toBe('OT 310333333')
        ->and(app(ColaDeTrabajos::class)->pendientes(Company::factory()->create()->id)['trabajos'])->toBeEmpty();
});

test('cada trabajo se clasifica como en proceso, programado o esperando', function () {
    $empresa = Company::factory()->create();
    ponerEnCola(new SincronizarSurvey123Job($empresa->id), ['reserved_at' => time(), 'attempts' => 1]);
    ponerEnCola(new ReauditarRegistrosJob($empresa->id), ['available_at' => time() + 600]);
    ponerEnCola(new ConsultarUbicacionDelContratoJob($empresa->id, '111'));

    $estados = app(ColaDeTrabajos::class)->pendientes($empresa->id)['trabajos']->pluck('estado', 'nombre');

    expect($estados['Sincronizar con Survey123'])->toBe('en_proceso')
        ->and($estados['Volver a auditar registros'])->toBe('programado')
        ->and($estados['Consultar el punto del contrato (GIS)'])->toBe('esperando');
});

test('los fallidos de la empresa traen el motivo en una línea y los de otras empresas no aparecen', function () {
    $a = Company::factory()->create();
    $b = Company::factory()->create();
    ponerFallido(new ConsultarUbicacionDelContratoJob($a->id, '600768'));
    ponerFallido(new SincronizarSurvey123Job($b->id), 'Error de otra empresa');

    $fallidos = app(ColaDeTrabajos::class)->fallidos($a->id);

    expect($fallidos)->toHaveCount(1)
        ->and($fallidos[0]['nombre'])->toBe('Consultar el punto del contrato (GIS)')
        ->and($fallidos[0]['detalle'])->toBe('Contrato 600768')
        ->and($fallidos[0]['motivo'])->toBe('RuntimeException: El GIS no respondió')
        ->and($fallidos[0]['motivo'])->not->toContain('trazas');
});

// ── Reintentar y olvidar ─────────────────────────────────────────────────────

test('reintentar devuelve el trabajo a la cola y lo saca de los fallidos, solo si es de la empresa', function () {
    config(['queue.default' => 'database']);
    $a = Company::factory()->create();
    $b = Company::factory()->create();
    $propio = ponerFallido(new SincronizarSurvey123Job($a->id));
    $ajeno = ponerFallido(new SincronizarSurvey123Job($b->id));
    $cola = app(ColaDeTrabajos::class);

    expect($cola->reintentar($ajeno, $a->id))->toBeFalse()
        ->and(DB::table('failed_jobs')->where('uuid', $ajeno)->exists())->toBeTrue()
        ->and(DB::table('jobs')->count())->toBe(0);

    expect($cola->reintentar($propio, $a->id))->toBeTrue()
        ->and(DB::table('failed_jobs')->where('uuid', $propio)->exists())->toBeFalse()
        ->and(DB::table('jobs')->count())->toBe(1)
        ->and($cola->pendientes($a->id)['trabajos'][0]['nombre'])->toBe('Sincronizar con Survey123');
});

test('reintentar todos mueve solo los fallidos de la empresa', function () {
    config(['queue.default' => 'database']);
    $a = Company::factory()->create();
    $b = Company::factory()->create();
    ponerFallido(new SincronizarSurvey123Job($a->id));
    ponerFallido(new ReauditarRegistrosJob($a->id));
    $ajeno = ponerFallido(new SincronizarSurvey123Job($b->id));

    $movidos = app(ColaDeTrabajos::class)->reintentarTodos($a->id);

    expect($movidos)->toBe(2)
        ->and(DB::table('jobs')->count())->toBe(2)
        ->and(DB::table('failed_jobs')->count())->toBe(1)
        ->and(DB::table('failed_jobs')->where('uuid', $ajeno)->exists())->toBeTrue()
        ->and(app(ColaDeTrabajos::class)->reintentarTodos($a->id))->toBe(0);
});

test('olvidar quita un fallido de la empresa sin ejecutarlo y no toca los de otras', function () {
    config(['queue.default' => 'database']);
    $a = Company::factory()->create();
    $b = Company::factory()->create();
    $propio = ponerFallido(new SincronizarSurvey123Job($a->id));
    $ajeno = ponerFallido(new SincronizarSurvey123Job($b->id));
    $cola = app(ColaDeTrabajos::class);

    expect($cola->olvidar($ajeno, $a->id))->toBeFalse()
        ->and(DB::table('failed_jobs')->where('uuid', $ajeno)->exists())->toBeTrue()
        ->and($cola->olvidar($propio, $a->id))->toBeTrue()
        ->and(DB::table('failed_jobs')->where('uuid', $propio)->exists())->toBeFalse()
        ->and(DB::table('jobs')->count())->toBe(0);
});

// ── La pantalla ──────────────────────────────────────────────────────────────

test('el administrador abre la pantalla y ve las cifras y los trabajos de su empresa', function () {
    $admin = administradorDeLaCola();
    ponerEnCola(new SincronizarSurvey123Job($admin->company_id));
    ponerEnCola(new ReauditarRegistrosJob($admin->company_id), ['available_at' => time() + 900]);
    ponerFallido(new ConsultarUbicacionDelContratoJob($admin->company_id, '600768'));

    $this->actingAs($admin)->get(route('admin.cola'))->assertOk()
        ->assertSee('Cola de trabajos')->assertSee('Sincronizar con Survey123')->assertSee('Volver a auditar registros')
        ->assertSee('Contrato 600768')->assertSee('RuntimeException: El GIS no respondió')->assertSee('Reintentar todos');

    $pantalla = Livewire::actingAs($admin)->test(PanelDeCola::class);
    expect($pantalla->viewData('cuenta'))->toBe(['esperando' => 1, 'programado' => 1, 'en_proceso' => 0, 'fallidos' => 1]);
});

test('quien no es administrador no entra a la pantalla ni ve el enlace en el menú', function () {
    $coordinador = administradorDeLaCola(null, 'Coordinador');

    $this->actingAs($coordinador)->get(route('admin.cola'))->assertForbidden();
    $this->actingAs($coordinador)->get(route('dashboard'))->assertDontSee(route('admin.cola'), false);
    Livewire::actingAs($coordinador)->test(PanelDeCola::class)->assertForbidden();

    $admin = administradorDeLaCola();
    $this->actingAs($admin)->get(route('dashboard'))->assertSee(route('admin.cola'), false);
});

test('un usuario sin empresa no puede usar la pantalla', function () {
    test()->seed(PermissionsSeeder::class);
    $sinEmpresa = User::factory()->create(['company_id' => null]);
    $sinEmpresa->assignRole('Administrador');

    Livewire::actingAs($sinEmpresa)->test(PanelDeCola::class)->assertForbidden();
});

test('los botones reintentar, olvidar y reintentar todos actúan solo sobre los fallidos de la empresa', function () {
    config(['queue.default' => 'database']);
    $admin = administradorDeLaCola();
    $otra = Company::factory()->create();
    $uno = ponerFallido(new SincronizarSurvey123Job($admin->company_id));
    $dos = ponerFallido(new ReauditarRegistrosJob($admin->company_id));
    $tres = ponerFallido(new ConsultarUbicacionDelContratoJob($admin->company_id, '123'));
    $ajeno = ponerFallido(new SincronizarSurvey123Job($otra->id));

    $pantalla = Livewire::actingAs($admin)->test(PanelDeCola::class);

    $pantalla->call('reintentar', $uno);
    expect(DB::table('failed_jobs')->where('uuid', $uno)->exists())->toBeFalse()->and(DB::table('jobs')->count())->toBe(1);

    $pantalla->call('olvidar', $dos);
    expect(DB::table('failed_jobs')->where('uuid', $dos)->exists())->toBeFalse()->and(DB::table('jobs')->count())->toBe(1);

    $pantalla->call('reintentar', $ajeno)->call('olvidar', $ajeno);
    expect(DB::table('failed_jobs')->where('uuid', $ajeno)->exists())->toBeTrue();

    $pantalla->call('pedirConfirmacion', 'reintentar-todos')->call('confirmar');
    expect(DB::table('failed_jobs')->where('uuid', $tres)->exists())->toBeFalse()
        ->and(DB::table('failed_jobs')->where('uuid', $ajeno)->exists())->toBeTrue()
        ->and(DB::table('jobs')->count())->toBe(2);
});

test('avisa cuando hay trabajos esperando hace más de 10 minutos y no avisa en los demás casos', function () {
    $admin = administradorDeLaCola();
    $empresa = $admin->company_id;

    // Programado, en proceso y recién llegado: nada que avisar.
    ponerEnCola(new ReauditarRegistrosJob($empresa), ['available_at' => time() + 3600, 'created_at' => time() - 3600]);
    ponerEnCola(new SincronizarSurvey123Job($empresa), ['reserved_at' => time() - 3000, 'available_at' => time() - 3000, 'created_at' => time() - 3000]);
    ponerEnCola(new ConsultarUbicacionDelContratoJob($empresa, '1'), ['available_at' => time() - 120]);

    expect(Livewire::actingAs($admin)->test(PanelDeCola::class)->viewData('alertaDeEspera'))->toBeNull();

    ponerEnCola(new ConsultarUbicacionDelContratoJob($empresa, '2'), ['available_at' => time() - 1500, 'created_at' => time() - 1500]);

    $pantalla = Livewire::actingAs($admin)->test(PanelDeCola::class);

    expect($pantalla->viewData('alertaDeEspera'))->toBeGreaterThanOrEqual(25);
    $pantalla->assertSee('esperando hace')->assertSee('El proceso de la cola puede estar detenido');
});

test('con la cola vacía la pantalla lo dice y los trabajos del sistema se cuentan aparte', function () {
    $admin = administradorDeLaCola();
    DB::table('jobs')->insert(['queue' => 'default', 'payload' => json_encode(['displayName' => 'Illuminate\Notifications\SendQueuedNotifications', 'data' => ['command' => 'x']]), 'attempts' => 0, 'available_at' => time(), 'created_at' => time()]);

    Livewire::actingAs($admin)->test(PanelDeCola::class)
        ->assertSee('No hay trabajos pendientes para tu empresa.')->assertSee('No hay trabajos fallidos.')
        ->assertSee('Además hay 1 trabajo(s) del sistema');
});

test('el nombre del componente coincide con su archivo para que funcione en Linux', function () {
    expect(scandir(app_path('Livewire/Admin')))->toContain('PanelDeCola.php');
    $this->actingAs(administradorDeLaCola())->get(route('admin.cola'))->assertOk()->assertSeeLivewire('admin.panel-de-cola');
});

// ── Paginación, selección y confirmación ─────────────────────────────────────

test('los fallidos se paginan de 10 en 10', function () {
    config(['queue.default' => 'database']);
    $admin = administradorDeLaCola();

    foreach (range(1, 12) as $_) {
        ponerFallido(new SincronizarSurvey123Job($admin->company_id));
    }

    $pantalla = Livewire::actingAs($admin)->test(PanelDeCola::class);

    expect($pantalla->viewData('fallidosPaginados'))->toHaveCount(10)
        ->and($pantalla->viewData('fallidosPaginados')->total())->toBe(12);

    $pantalla->call('gotoPage', 2);
    expect($pantalla->viewData('fallidosPaginados'))->toHaveCount(2);
});

test('olvidar seleccionados quita solo los marcados de la empresa', function () {
    config(['queue.default' => 'database']);
    $admin = administradorDeLaCola();
    $otra = Company::factory()->create();
    $uno = ponerFallido(new SincronizarSurvey123Job($admin->company_id));
    $dos = ponerFallido(new SincronizarSurvey123Job($admin->company_id));
    $tres = ponerFallido(new SincronizarSurvey123Job($admin->company_id));
    $ajeno = ponerFallido(new SincronizarSurvey123Job($otra->id));

    Livewire::actingAs($admin)->test(PanelDeCola::class)
        ->set('seleccion', [$uno, $dos, $ajeno])
        ->call('pedirConfirmacion', 'olvidar-seleccion')
        ->assertSet('accionPendiente', 'olvidar-seleccion')
        ->call('confirmar')
        ->assertSet('seleccion', [])
        ->assertSet('accionPendiente', null);

    expect(DB::table('failed_jobs')->pluck('uuid')->all())->toEqualCanonicalizing([$tres, $ajeno]);
});

test('olvidar todos quita todos los fallidos de la empresa en todas las páginas y respeta los ajenos', function () {
    config(['queue.default' => 'database']);
    $admin = administradorDeLaCola();
    $otra = Company::factory()->create();

    foreach (range(1, 12) as $_) {
        ponerFallido(new SincronizarSurvey123Job($admin->company_id));
    }
    $ajeno = ponerFallido(new SincronizarSurvey123Job($otra->id));

    Livewire::actingAs($admin)->test(PanelDeCola::class)
        ->call('pedirConfirmacion', 'olvidar-todos')
        ->call('confirmar');

    expect(DB::table('failed_jobs')->pluck('uuid')->all())->toBe([$ajeno]);
});

test('sin confirmar no se olvida nada y una acción desconocida se ignora', function () {
    config(['queue.default' => 'database']);
    $admin = administradorDeLaCola();
    $uno = ponerFallido(new SincronizarSurvey123Job($admin->company_id));

    Livewire::actingAs($admin)->test(PanelDeCola::class)
        ->call('pedirConfirmacion', 'olvidar', $uno)
        ->assertSee('Quitar de la lista de fallidos')
        ->call('pedirConfirmacion', 'borrar-todo')
        ->assertSet('accionPendiente', 'olvidar')
        ->set('accionPendiente', null)
        ->call('confirmar');

    expect(DB::table('failed_jobs')->where('uuid', $uno)->exists())->toBeTrue();
});

test('el botón Olvidar pide confirmación y la confirmación olvida solo ese trabajo', function () {
    config(['queue.default' => 'database']);
    $admin = administradorDeLaCola();
    $uno = ponerFallido(new SincronizarSurvey123Job($admin->company_id));
    $dos = ponerFallido(new SincronizarSurvey123Job($admin->company_id));

    Livewire::actingAs($admin)->test(PanelDeCola::class)
        ->call('pedirConfirmacion', 'olvidar', $uno)
        ->call('confirmar');

    expect(DB::table('failed_jobs')->pluck('uuid')->all())->toBe([$dos]);
});

// ── ZIP listos para descargar ────────────────────────────────────────────────

/** Deja un ZIP terminado del usuario en el disco con su aviso sin leer, como lo hace el job. */
function zipListoDe(User $usuario, string $nombre, int $cantidad, int $omitidos = 0): string
{
    $ruta = "zips-auditoria/{$usuario->id}/{$nombre}.zip";
    Storage::disk('local')->put($ruta, 'zip');
    $usuario->notify(new ZipPdfAuditoriasListoNotification(
        URL::temporarySignedRoute('operaciones.survey-auditoria.zip-descarga', now()->addMinutes(60), ['path' => $ruta]),
        $cantidad,
        $omitidos,
    ));

    return $ruta;
}

test('la pantalla lista cada ZIP listo del usuario con cuántos PDF trae, del más nuevo al más viejo, y no los de otros', function () {
    Storage::fake('local');
    $admin = administradorDeLaCola();
    $otro = administradorDeLaCola(Company::find($admin->company_id));

    $this->travelTo(now()->subMinutes(30));
    zipListoDe($admin, 'viejo', 3);
    $this->travelBack();
    zipListoDe($admin, 'nuevo', 12, 2);
    zipListoDe($otro, 'ajeno', 5);

    $pantalla = Livewire::actingAs($admin)->test(PanelDeCola::class)
        ->assertSee('Listos para descargar')
        ->assertSee('ZIP con 12 PDF')
        ->assertSee('ZIP con 3 PDF')
        ->assertSee('2 no se pudieron generar')
        ->assertDontSee('ZIP con 5 PDF');

    expect($pantalla->viewData('zipsListos')->pluck('cantidad')->all())->toBe([12, 3]);
});

test('descargar uno abre su enlace firmado, lo marca como leído y deja los demás esperando', function () {
    Storage::fake('local');
    $admin = administradorDeLaCola();
    $rutaVieja = zipListoDe($admin, 'viejo', 3);
    zipListoDe($admin, 'nuevo', 12);
    $vieja = $admin->unreadNotifications()->get()->first(fn ($n) => $n->data['cantidad'] === 3);

    $pantalla = Livewire::actingAs($admin)->test(PanelDeCola::class)->call('descargarZip', $vieja->id);

    $destino = $pantalla->effects['redirect'];
    expect($destino)->toStartWith(route('operaciones.survey-auditoria.zip-descarga'))
        ->and(Request::create($destino)->hasValidSignature())->toBeTrue()
        ->and(Request::create($destino)->query('path'))->toBe($rutaVieja)
        ->and($vieja->fresh()->read_at)->not->toBeNull()
        ->and(Livewire::actingAs($admin)->test(PanelDeCola::class)->viewData('zipsListos')->pluck('cantidad')->all())->toBe([12]);
});

test('un ZIP que ya se borró del disco no aparece y no se puede descargar', function () {
    Storage::fake('local');
    $admin = administradorDeLaCola();
    $ruta = zipListoDe($admin, 'borrado', 4);
    Storage::disk('local')->delete($ruta);
    $aviso = $admin->unreadNotifications()->first();

    Livewire::actingAs($admin)->test(PanelDeCola::class)
        ->assertDontSee('Listos para descargar')
        ->call('descargarZip', $aviso->id)
        ->assertNoRedirect();
});

test('no se puede descargar con el aviso de otro usuario', function () {
    Storage::fake('local');
    $admin = administradorDeLaCola();
    $otro = administradorDeLaCola(Company::find($admin->company_id));
    zipListoDe($otro, 'ajeno', 5);

    Livewire::actingAs($admin)->test(PanelDeCola::class)
        ->call('descargarZip', $otro->unreadNotifications()->first()->id)
        ->assertNoRedirect();

    expect($otro->unreadNotifications()->count())->toBe(1);
});
