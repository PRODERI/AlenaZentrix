<?php

use App\Exports\PreoperacionalesMotoExport;
use App\Http\Controllers\Sst\PreoperacionalFotoController;
use App\Livewire\Sst\PreoperacionalesIndex;
use App\Models\AjusteModulos;
use App\Models\Company;
use App\Models\PreoperacionalMoto;
use App\Models\User;
use App\Services\TenantService;
use Database\Seeders\PermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Maatwebsite\Excel\Excel as TipoExcel;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(RefreshDatabase::class);

beforeEach(function () {
    ini_set('memory_limit', '512M');
    AjusteModulos::olvidar();
    $this->seed(PermissionsSeeder::class);
});

/** Usuario de la empresa con el rol dado. Livewire::test no pasa por el middleware de empresa, así que el panel se prueba con la empresa fijada. */
function usuarioDelPanel(Company $empresa, string $rol): User
{
    $usuario = User::factory()->create(['company_id' => $empresa->id]);
    $usuario->assignRole($rol);

    return $usuario;
}

/** Lee la primera hoja del Excel exportado: encabezados y filas. */
function leerExcelPreoperacional(PreoperacionalesMotoExport $export): array
{
    $ruta = tempnam(sys_get_temp_dir(), 'sst').'.xlsx';
    file_put_contents($ruta, Excel::raw($export, TipoExcel::XLSX));
    $hoja = IOFactory::load($ruta)->getActiveSheet();
    $filas = $hoja->toArray(null, false, false);
    unlink($ruta);

    return ['hoja' => $hoja, 'encabezados' => array_shift($filas), 'filas' => $filas];
}

test('el panel lista una fila por jornada, solo de la propia empresa, y el resumen del día', function () {
    $empresa = Company::factory()->create();
    $sst = usuarioDelPanel($empresa, 'SST');

    $conNovedad = usuarioDelPanel($empresa, 'Lector');
    $sinNovedad = usuarioDelPanel($empresa, 'Lector');
    usuarioDelPanel($empresa, 'Lector');
    usuarioDelPanel($empresa, 'Lector')->update(['estado' => false]);
    usuarioDelPanel($empresa, 'Administrador');

    $inicioNovedad = PreoperacionalMoto::factory()->conNoCumple()->create(['user_id' => $conNovedad->id]);
    $inicioCerrado = PreoperacionalMoto::factory()->create(['user_id' => $sinNovedad->id]);
    $cierre = PreoperacionalMoto::factory()->cierreDe($inicioCerrado, 80)->create(['hora' => '17:45:00']);
    $ayerAbierto = PreoperacionalMoto::factory()->create(['user_id' => $sinNovedad->id, 'fecha' => PreoperacionalMoto::hoy()->subDay()->toDateString(), 'created_at' => now()->subDay()]);

    $ajeno = PreoperacionalMoto::factory()->conNoCumple()->create();
    app(TenantService::class)->set($empresa);

    Livewire::actingAs($sst)->test(PreoperacionalesIndex::class)
        ->assertCanSeeTableRecords([$inicioNovedad, $inicioCerrado, $ayerAbierto])
        ->assertCanNotSeeTableRecords([$cierre, $ajeno])
        ->assertCountTableRecords(3)
        ->assertTableColumnStateSet('hora_cierre', '17:45', $inicioCerrado)
        ->assertTableColumnStateSet('hora_cierre', '—', $ayerAbierto)
        ->assertTableColumnStateSet('km_final', number_format($cierre->kilometraje, 0, ',', '.'), $inicioCerrado)
        ->assertTableColumnStateSet('km_final', '—', $ayerAbierto)
        ->assertViewHas('resumen', ['iniciaron' => 2, 'sin_preoperacional' => 1, 'con_novedades' => 1, 'abiertas' => 2])
        ->assertSee('Cerrada · 80 km')->assertSee('Abierta')->assertSee('No cumple (2)');
});

test('los filtros acotan las jornadas, incluidas las abiertas', function () {
    $empresa = Company::factory()->create();
    $sst = usuarioDelPanel($empresa, 'SST');
    $ana = usuarioDelPanel($empresa, 'Lector');
    $luis = usuarioDelPanel($empresa, 'Lector');

    $abierto = PreoperacionalMoto::factory()->conNoCumple()->create(['user_id' => $ana->id, 'placa' => 'AAA11A']);
    $cerrado = PreoperacionalMoto::factory()->create(['user_id' => $luis->id, 'placa' => 'BBB22B', 'fecha' => '2026-11-01']);
    $cierre = PreoperacionalMoto::factory()->cierreDe($cerrado)->create(['fecha' => '2026-11-01']);

    app(TenantService::class)->set($empresa);
    // Los filtros quedan guardados en la sesión (para volver de una jornada con ellos); cada caso empieza sin filtros.
    $panel = function () use ($sst) {
        session()->flush();

        return Livewire::actingAs($sst)->test(PreoperacionalesIndex::class);
    };

    $panel()->assertCanSeeTableRecords([$abierto, $cerrado])->assertCanNotSeeTableRecords([$cierre]);
    $panel()->filterTable('user_id', $ana->id)
        ->assertCanSeeTableRecords([$abierto])->assertCanNotSeeTableRecords([$cerrado]);
    $panel()->filterTable('placa', ['placa' => 'bbb'])
        ->assertCanSeeTableRecords([$cerrado])->assertCanNotSeeTableRecords([$abierto, $cierre]);
    $panel()->filterTable('con_novedades', true)
        ->assertCanSeeTableRecords([$abierto])->assertCanNotSeeTableRecords([$cerrado]);
    $panel()->filterTable('abiertas')
        ->assertCanSeeTableRecords([$abierto])->assertCanNotSeeTableRecords([$cerrado]);
    $panel()->filterTable('fecha', ['desde' => '2026-10-30', 'hasta' => '2026-11-02'])
        ->assertCanSeeTableRecords([$cerrado])->assertCanNotSeeTableRecords([$abierto, $cierre]);

    Livewire::actingAs($sst)->test(PreoperacionalesIndex::class)
        ->assertCanSeeTableRecords([$cerrado])->assertCanNotSeeTableRecords([$abierto]);
});

test('la acción Ver y el clic en la fila llevan a la página de la jornada', function () {
    $empresa = Company::factory()->create();
    $sst = usuarioDelPanel($empresa, 'SST');
    $inicio = PreoperacionalMoto::factory()->create(['user_id' => usuarioDelPanel($empresa, 'Lector')->id]);
    app(TenantService::class)->set($empresa);

    Livewire::actingAs($sst)->test(PreoperacionalesIndex::class)
        ->assertActionHasUrl(TestAction::make('ver')->table($inicio), route('sst.preoperacionales.show', $inicio))
        ->assertSeeHtml(route('sst.preoperacionales.show', $inicio));
});

test('la página de una jornada abierta muestra cada punto, resalta los No cumple y avisa que falta el cierre', function () {
    $empresa = Company::factory()->create();
    $sst = usuarioDelPanel($empresa, 'SST');
    $inicio = PreoperacionalMoto::factory()->conNoCumple()->create(['user_id' => usuarioDelPanel($empresa, 'Lector')->id, 'kilometraje' => 1000]);

    $this->actingAs($sst)->get(route('sst.preoperacionales.show', $inicio))->assertOk()
        ->assertSee([$inicio->nombre_completo, $inicio->placa, $inicio->cedula, 'Abierta', '2 No cumple', 'Puntos que no cumplen'])
        ->assertSee(['Freno delantero', '✘ No cumple', '✔ Cumple', '2/3', '4/5', '25 / 27', '1.000 km'])
        ->assertSee(['C.C. '.$inicio->cedula.' · '.$inicio->cargo_empresa, 'Freno delantero flojo y casco sin visor.', 'La jornada no se ha cerrado', 'Pendiente: aún no se ha cerrado', PreoperacionalMoto::DECLARACION])
        ->assertDontSee(['Fotos del inicio', 'Fotos del cierre', 'Sin fotos.'])
        ->assertSee('bg-red-50', false)
        ->assertSee('src="'.$inicio->firma.'"', false)
        ->assertSee(route('sst.preoperacionales.index'), false);
});

test('la página de una jornada cerrada muestra el inicio y el cierre con sus kilómetros, fotos y firma', function () {
    $empresa = Company::factory()->create();
    $sst = usuarioDelPanel($empresa, 'SST');
    $inicio = PreoperacionalMoto::factory()->create(['user_id' => usuarioDelPanel($empresa, 'Lector')->id, 'kilometraje' => 1000, 'fotos' => ['a.png']]);
    $cierre = PreoperacionalMoto::factory()->cierreDe($inicio, 150)->create(['fotos' => ['b.png', 'c.png'], 'hora' => '17:45:00']);

    $this->actingAs($sst)->get(route('sst.preoperacionales.show', $inicio))->assertOk()
        ->assertSee(['Cerrada · 150 km', 'Todo cumple', '27 / 27', '1.000 km', '1.150 km', 'cierre 17:45', 'Fotos del inicio (1)', 'Fotos del cierre (2)'])
        ->assertDontSee('La jornada no se ha cerrado')
        ->assertDontSee(['Puntos que no cumplen', 'Fecha y hora'])
        ->assertSee(['grid auto-rows-fr', 'sm:col-span-2 lg:col-start-2', 'sm:col-span-2 sm:col-start-2 lg:col-start-auto'], false)
        ->assertSeeInOrder(['data-test="bloque-cierre"', 'Revisión del inicio', 'Observaciones / novedades'], false)
        ->assertSeeInOrder(['data-test="bloque-inicio"', 'src="'.$inicio->firma.'"', 'src="'.$cierre->firma.'"'], false)
        ->assertSee(e(route('sst.preoperacionales.foto', [$cierre, 1])), false);
});

test('con el id de un cierre se llega a la página de su inicio', function () {
    $empresa = Company::factory()->create();
    $inicio = PreoperacionalMoto::factory()->create(['user_id' => usuarioDelPanel($empresa, 'Lector')->id]);
    $cierre = PreoperacionalMoto::factory()->cierreDe($inicio)->create();

    $this->actingAs(usuarioDelPanel($empresa, 'SST'))->get(route('sst.preoperacionales.show', $cierre))
        ->assertRedirect(route('sst.preoperacionales.show', $inicio));
});

test('la página de la jornada exige el permiso de ver y solo abre jornadas de la propia empresa', function () {
    $empresa = Company::factory()->create();
    $inicio = PreoperacionalMoto::factory()->create(['user_id' => usuarioDelPanel($empresa, 'Lector')->id]);

    $this->actingAs(usuarioDelPanel($empresa, 'Lector'))->get(route('sst.preoperacionales.show', $inicio))->assertForbidden();
    $this->actingAs(usuarioDelPanel(Company::factory()->create(), 'SST'))->get(route('sst.preoperacionales.show', $inicio))->assertNotFound();
    $this->actingAs(usuarioDelPanel($empresa, 'Administrador'))->get(route('sst.preoperacionales.show', $inicio))->assertOk();
});

test('la tabla y la página muestran la ubicación, o «Sin ubicación» si el celular no la dio', function () {
    $empresa = Company::factory()->create();
    $sst = usuarioDelPanel($empresa, 'SST');
    $conUbicacion = PreoperacionalMoto::factory()->create(['user_id' => usuarioDelPanel($empresa, 'Lector')->id, 'latitud' => 10.3910485, 'longitud' => -75.4794257]);
    $sinUbicacion = PreoperacionalMoto::factory()->sinUbicacion()->create(['user_id' => usuarioDelPanel($empresa, 'Lector')->id]);
    app(TenantService::class)->set($empresa);

    Livewire::actingAs($sst)->test(PreoperacionalesIndex::class)
        ->assertTableColumnStateSet('ubicacion', 'Ver en el mapa', $conUbicacion)
        ->assertTableColumnStateSet('ubicacion', 'Sin ubicación', $sinUbicacion);

    $this->actingAs($sst)->get(route('sst.preoperacionales.show', $sinUbicacion))->assertOk()->assertSee('Sin ubicación');
    $this->actingAs($sst)->get(route('sst.preoperacionales.show', $conUbicacion))->assertOk()
        ->assertSee('https://www.google.com/maps?q=10.3910485,-75.4794257', false);
});

test('las fotos se ven con una URL temporal firmada y solo dentro de la propia empresa', function () {
    Storage::fake('s3');
    $empresa = Company::factory()->create();
    $sst = usuarioDelPanel($empresa, 'SST');
    $ruta = $empresa->id.'/sst/preoperacional/2026-12/tablero.png';
    Storage::disk('s3')->put($ruta, UploadedFile::fake()->image('tablero.png')->getContent());
    $inicio = PreoperacionalMoto::factory()->create(['user_id' => usuarioDelPanel($empresa, 'Lector')->id, 'fotos' => [$ruta]]);

    $url = PreoperacionalFotoController::urlTemporal($inicio, 0);

    $this->actingAs($sst)->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->actingAs($sst)->get(route('sst.preoperacionales.foto', [$inicio, 0]))->assertForbidden();
    $this->actingAs($sst)->get(PreoperacionalFotoController::urlTemporal($inicio, 1))->assertNotFound();

    $otraEmpresa = usuarioDelPanel(Company::factory()->create(), 'SST');
    $this->actingAs($otraEmpresa)->get($url)->assertNotFound();
});

test('el Excel trae una fila por jornada con el inicio, el cierre y una columna por punto', function () {
    $empresa = Company::factory()->create();
    $lector = usuarioDelPanel($empresa, 'Lector');
    $inicio = PreoperacionalMoto::factory()->conNoCumple()->create([
        'user_id' => $lector->id, 'placa' => 'ABC12D', 'kilometraje' => 1000, 'cedula' => '1012345678',
        'observaciones' => '=HYPERLINK("http://malo")', 'fotos' => ['a.png', 'b.png'], 'created_at' => now()->subHour(),
    ]);
    $cierre = PreoperacionalMoto::factory()->cierreDe($inicio, 150)->create(['fotos' => ['c.png'], 'hora' => '17:45:00']);
    $abierto = PreoperacionalMoto::factory()->create([
        'user_id' => $lector->id, 'fecha' => PreoperacionalMoto::hoy()->subDay()->toDateString(), 'created_at' => now()->subDay(),
    ]);
    $forzado = PreoperacionalMoto::factory()->create([
        'user_id' => $lector->id, 'fecha' => PreoperacionalMoto::hoy()->subDays(2)->toDateString(), 'created_at' => now()->subDays(2),
    ]);
    $admin = usuarioDelPanel($empresa, 'Administrador');
    $this->travelTo(Carbon::parse('2026-12-10 23:30:00', 'UTC'));
    $forzado->forzarCierre($admin, 'Se le descargó el celular');
    $this->travelBack();
    PreoperacionalMoto::factory()->create();

    app(TenantService::class)->set($empresa);
    ['hoja' => $hoja, 'encabezados' => $encabezados, 'filas' => $filas] = leerExcelPreoperacional(new PreoperacionalesMotoExport(PreoperacionalMoto::query()));

    expect($encabezados)->toHaveCount(21 + 27)
        ->and(array_slice($encabezados, 0, 21))->toBe([
            'Fecha', 'Conductor', 'Cédula', 'Cargo / Empresa', 'Placa',
            'Hora inicio', 'Latitud inicio', 'Longitud inicio', 'Km inicial',
            'Hora cierre', 'Latitud cierre', 'Longitud cierre', 'Km final', 'Km recorridos',
            'Con novedades', 'Observaciones', 'Fotos inicio', 'Fotos cierre',
            'Cierre forzado', 'Cierre forzado por', 'Motivo cierre forzado',
        ])
        ->and($encabezados)->toContain('Sistema de frenos — Freno delantero')
        ->and($filas)->toHaveCount(3);

    [$filaCerrada, $filaAbierta, $filaForzada] = $filas;
    $columna = fn (string $titulo): int => array_search($titulo, $encabezados, true);

    expect($filaCerrada[2])->toBe(1012345678)
        ->and($filaCerrada[4])->toBe('ABC12D')
        ->and($filaCerrada[5])->toBe(substr($inicio->hora, 0, 5))
        ->and($filaCerrada[6])->toEqualWithDelta($inicio->latitud, 0.0000001)
        ->and($filaCerrada[7])->toEqualWithDelta($inicio->longitud, 0.0000001)
        ->and($filaCerrada[8])->toBe(1000)
        ->and($filaCerrada[9])->toBe('17:45')
        ->and($filaCerrada[10])->toEqualWithDelta($cierre->latitud, 0.0000001)
        ->and($filaCerrada[11])->toEqualWithDelta($cierre->longitud, 0.0000001)
        ->and($filaCerrada[12])->toBe(1150)
        ->and($filaCerrada[13])->toBe(150)
        ->and($filaCerrada[14])->toBe('Sí')
        ->and($filaCerrada[15])->toBe('=HYPERLINK("http://malo")')
        ->and($filaCerrada[16])->toBe(2)
        ->and($filaCerrada[17])->toBe(1)
        ->and($filaCerrada[$columna('Sistema de frenos — Freno delantero')])->toBe('No cumple')
        ->and($filaCerrada[$columna('Sistema de frenos — Freno trasero')])->toBe('Cumple')
        ->and($filaAbierta[8])->toBe($abierto->kilometraje)
        ->and(array_slice($filaAbierta, 9, 5))->toBe([null, null, null, null, null])
        ->and($filaAbierta[17])->toBeNull()
        ->and(array_slice($filaCerrada, 18, 3))->toBe([null, null, null])
        ->and(array_slice($filaAbierta, 18, 3))->toBe([null, null, null])
        ->and(array_slice($filaForzada, 9, 5))->toBe([null, null, null, null, null])
        ->and(array_slice($filaForzada, 18, 3))->toBe(['10/12/2026 18:30', $admin->fullName(), 'Se le descargó el celular'])
        ->and($filaAbierta[$columna('Sistema de frenos — Freno delantero')])->toBe('Cumple')
        ->and($hoja->getCell('P2')->getDataType())->toBe(DataType::TYPE_STRING);
});

test('exportar desde el panel descarga el Excel con los filtros activos', function () {
    $empresa = Company::factory()->create();
    $sst = usuarioDelPanel($empresa, 'SST');
    PreoperacionalMoto::factory()->conNoCumple()->create(['user_id' => usuarioDelPanel($empresa, 'Lector')->id]);

    Livewire::actingAs($sst)->test(PreoperacionalesIndex::class)
        ->filterTable('con_novedades', true)
        ->callTableAction('exportar_excel')
        ->assertFileDownloaded();
});

test('sin el permiso de ver no se entra al panel', function () {
    $empresa = Company::factory()->create();

    $this->actingAs(usuarioDelPanel($empresa, 'Lector'))->get(route('sst.preoperacionales.index'))->assertForbidden();
    $this->actingAs(usuarioDelPanel($empresa, 'Coordinador'))->get(route('sst.preoperacionales.index'))->assertForbidden();
    Livewire::actingAs(usuarioDelPanel($empresa, 'Lector'))->test(PreoperacionalesIndex::class)->assertForbidden();

    $this->actingAs(usuarioDelPanel($empresa, 'SST'))->get(route('sst.preoperacionales.index'))->assertOk()
        ->assertSee(route('sst.preoperacionales.index'), false)->assertSee('Panel SST');
    $this->actingAs(usuarioDelPanel($empresa, 'Administrador'))->get(route('sst.preoperacionales.index'))->assertOk();
});

test('con el módulo apagado el menú no muestra SST y sus páginas dan 404', function () {
    $empresa = Company::factory()->create();
    $admin = usuarioDelPanel($empresa, 'Administrador');
    $inicio = PreoperacionalMoto::factory()->create(['user_id' => usuarioDelPanel($empresa, 'Lector')->id]);

    $this->actingAs($admin)->get(route('dashboard'))
        ->assertSee(route('sst.preoperacionales.index'), false)->assertSee(route('sst.preoperacional.inicio'), false);

    AjusteModulos::query()->create(['company_id' => $empresa->id, 'ocultos' => [AjusteModulos::SST_PREOPERACIONAL]]);
    AjusteModulos::olvidar();

    $this->actingAs($admin)->get(route('dashboard'))
        ->assertDontSee(route('sst.preoperacionales.index'), false)->assertDontSee(route('sst.preoperacional.inicio'), false);
    $this->actingAs($admin)->get(route('sst.preoperacionales.index'))->assertNotFound();
    $this->actingAs($admin)->get(route('sst.preoperacionales.show', $inicio))->assertNotFound();
    $this->actingAs($admin)->get(route('sst.preoperacional.inicio'))->assertNotFound();
});

test('una foto que no es JPEG, PNG o WebP no se sirve, aunque sea imagen (un SVG puede traer código)', function () {
    Storage::fake('s3');
    $empresa = Company::factory()->create();
    $ruta = $empresa->id.'/sst/preoperacional/2026-12/malo.svg';
    Storage::disk('s3')->put($ruta, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
    $inicio = PreoperacionalMoto::factory()->create(['user_id' => usuarioDelPanel($empresa, 'Lector')->id, 'fotos' => [$ruta]]);

    $this->actingAs(usuarioDelPanel($empresa, 'SST'))->get(PreoperacionalFotoController::urlTemporal($inicio, 0))->assertNotFound();
});

test('el administrador fuerza el cierre de una jornada abierta sin hora ni kilometraje final', function () {
    $empresa = Company::factory()->create();
    $admin = usuarioDelPanel($empresa, 'Administrador');
    $conductor = usuarioDelPanel($empresa, 'Lector');
    $abierta = PreoperacionalMoto::factory()->create(['user_id' => $conductor->id]);
    $cerrada = PreoperacionalMoto::factory()->create(['user_id' => usuarioDelPanel($empresa, 'Lector')->id]);
    PreoperacionalMoto::factory()->cierreDe($cerrada)->create();
    app(TenantService::class)->set($empresa);

    Livewire::actingAs($admin)->test(PreoperacionalesIndex::class)
        ->assertActionVisible(TestAction::make('forzar_cierre')->table($abierta))
        ->assertActionHidden(TestAction::make('forzar_cierre')->table($cerrada))
        ->callAction(TestAction::make('forzar_cierre')->table($abierta), ['motivo' => 'Se le descargó el celular'])
        ->assertHasNoActionErrors()
        ->assertActionHidden(TestAction::make('forzar_cierre')->table($abierta))
        ->assertTableColumnStateSet('estado_jornada', PreoperacionalesIndex::CERRADA_A_LA_FUERZA, $abierta)
        ->assertTableColumnStateSet('hora_cierre', '—', $abierta);

    $abierta->refresh();
    expect($abierta->cerradaAFuerza())->toBeTrue()
        ->and($abierta->cierre_forzado_por)->toBe($admin->id)
        ->and($abierta->motivo_cierre_forzado)->toBe('Se le descargó el celular')
        ->and($abierta->cierre)->toBeNull()
        ->and(PreoperacionalMoto::inicioAbiertoDe($conductor))->toBeNull()
        ->and(PreoperacionalMoto::query()->abiertos()->count())->toBe(0);

    $this->actingAs($admin)->get(route('sst.preoperacionales.show', $abierta))->assertOk()
        ->assertSee('Jornada cerrada a la fuerza')->assertSee('Se le descargó el celular');
});

test('solo el administrador ve y puede usar el botón de forzar cierre', function () {
    $empresa = Company::factory()->create();
    $sst = usuarioDelPanel($empresa, 'SST');
    $abierta = PreoperacionalMoto::factory()->create(['user_id' => usuarioDelPanel($empresa, 'Lector')->id]);
    app(TenantService::class)->set($empresa);

    Livewire::actingAs($sst)->test(PreoperacionalesIndex::class)
        ->assertActionHidden(TestAction::make('forzar_cierre')->table($abierta));

    expect(fn () => $abierta->forzarCierre($sst))->toThrow(HttpException::class);
    expect($abierta->refresh()->cerradaAFuerza())->toBeFalse();
});
