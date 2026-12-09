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
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Maatwebsite\Excel\Excel as TipoExcel;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;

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

test('el panel muestra solo la propia empresa y el resumen del día', function () {
    $empresa = Company::factory()->create();
    $sst = usuarioDelPanel($empresa, 'SST');

    $conNovedad = usuarioDelPanel($empresa, 'Lector');
    $sinNovedad = usuarioDelPanel($empresa, 'Lector');
    usuarioDelPanel($empresa, 'Lector');
    usuarioDelPanel($empresa, 'Lector')->update(['estado' => false]);
    usuarioDelPanel($empresa, 'Administrador');

    $inicioNovedad = PreoperacionalMoto::factory()->conNoCumple()->create(['user_id' => $conNovedad->id]);
    $inicioCerrado = PreoperacionalMoto::factory()->create(['user_id' => $sinNovedad->id]);
    $cierre = PreoperacionalMoto::factory()->cierreDe($inicioCerrado, 80)->create();
    $ayerAbierto = PreoperacionalMoto::factory()->create(['user_id' => $sinNovedad->id, 'fecha' => PreoperacionalMoto::hoy()->subDay()->toDateString(), 'created_at' => now()->subDay()]);

    $ajeno = PreoperacionalMoto::factory()->conNoCumple()->create();
    app(TenantService::class)->set($empresa);

    Livewire::actingAs($sst)->test(PreoperacionalesIndex::class)
        ->assertCanSeeTableRecords([$inicioNovedad, $inicioCerrado, $cierre, $ayerAbierto])
        ->assertCanNotSeeTableRecords([$ajeno])
        ->assertViewHas('resumen', ['iniciaron' => 2, 'sin_preoperacional' => 1, 'con_novedades' => 1, 'abiertas' => 2])
        ->assertSee('Cerrada · 80 km')->assertSee('Abierta')->assertSee('No cumple (2)');
});

test('los filtros acotan el historial, incluidas las jornadas abiertas', function () {
    $empresa = Company::factory()->create();
    $sst = usuarioDelPanel($empresa, 'SST');
    $ana = usuarioDelPanel($empresa, 'Lector');
    $luis = usuarioDelPanel($empresa, 'Lector');

    $abierto = PreoperacionalMoto::factory()->conNoCumple()->create(['user_id' => $ana->id, 'placa' => 'AAA11A']);
    $cerrado = PreoperacionalMoto::factory()->create(['user_id' => $luis->id, 'placa' => 'BBB22B', 'fecha' => '2026-11-01']);
    $cierre = PreoperacionalMoto::factory()->cierreDe($cerrado)->create(['fecha' => '2026-11-01']);

    app(TenantService::class)->set($empresa);
    $panel = fn () => Livewire::actingAs($sst)->test(PreoperacionalesIndex::class);

    $panel()->filterTable('tipo', PreoperacionalMoto::CIERRE)
        ->assertCanSeeTableRecords([$cierre])->assertCanNotSeeTableRecords([$abierto, $cerrado]);
    $panel()->filterTable('user_id', $ana->id)
        ->assertCanSeeTableRecords([$abierto])->assertCanNotSeeTableRecords([$cerrado, $cierre]);
    $panel()->filterTable('placa', ['placa' => 'bbb'])
        ->assertCanSeeTableRecords([$cerrado, $cierre])->assertCanNotSeeTableRecords([$abierto]);
    $panel()->filterTable('con_novedades', true)
        ->assertCanSeeTableRecords([$abierto])->assertCanNotSeeTableRecords([$cerrado, $cierre]);
    $panel()->filterTable('abiertas')
        ->assertCanSeeTableRecords([$abierto])->assertCanNotSeeTableRecords([$cerrado, $cierre]);
    $panel()->filterTable('fecha', ['desde' => '2026-10-30', 'hasta' => '2026-11-02'])
        ->assertCanSeeTableRecords([$cerrado, $cierre])->assertCanNotSeeTableRecords([$abierto]);
});

test('el detalle muestra cada punto, resalta los No cumple y trae observaciones y firma', function () {
    $empresa = Company::factory()->create();
    $sst = usuarioDelPanel($empresa, 'SST');
    $inicio = PreoperacionalMoto::factory()->conNoCumple()->create(['user_id' => usuarioDelPanel($empresa, 'Lector')->id]);
    app(TenantService::class)->set($empresa);

    Livewire::actingAs($sst)->test(PreoperacionalesIndex::class)
        ->mountAction(TestAction::make('ver')->table($inicio))
        ->assertMountedActionModalSee(['Freno delantero', '✘ No cumple', '✔ Cumple', 'Freno delantero flojo y casco sin visor.', 'Sin fotos.', 'Abierta'])
        ->assertMountedActionModalSeeHtml(['bg-red-50', 'src="'.$inicio->firma.'"']);
});

test('el detalle y la tabla muestran la ubicación, o «Sin ubicación» si el celular no la dio', function () {
    $empresa = Company::factory()->create();
    $sst = usuarioDelPanel($empresa, 'SST');
    $conUbicacion = PreoperacionalMoto::factory()->create(['user_id' => usuarioDelPanel($empresa, 'Lector')->id, 'latitud' => 10.3910485, 'longitud' => -75.4794257]);
    $sinUbicacion = PreoperacionalMoto::factory()->sinUbicacion()->create(['user_id' => usuarioDelPanel($empresa, 'Lector')->id]);
    app(TenantService::class)->set($empresa);

    Livewire::actingAs($sst)->test(PreoperacionalesIndex::class)
        ->assertTableColumnStateSet('ubicacion', 'Ver en el mapa', $conUbicacion)
        ->assertTableColumnStateSet('ubicacion', 'Sin ubicación', $sinUbicacion)
        ->mountAction(TestAction::make('ver')->table($sinUbicacion))
        ->assertMountedActionModalSee('Sin ubicación');

    Livewire::actingAs($sst)->test(PreoperacionalesIndex::class)
        ->mountAction(TestAction::make('ver')->table($conUbicacion))
        ->assertMountedActionModalSeeHtml('https://www.google.com/maps?q=10.3910485,-75.4794257');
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

test('el Excel trae una fila por registro con sus columnas y una por punto', function () {
    $empresa = Company::factory()->create();
    $lector = usuarioDelPanel($empresa, 'Lector');
    $inicio = PreoperacionalMoto::factory()->conNoCumple()->create([
        'user_id' => $lector->id, 'placa' => 'ABC12D', 'kilometraje' => 1000, 'cedula' => '1012345678',
        'observaciones' => '=HYPERLINK("http://malo")', 'fotos' => ['a.png', 'b.png'], 'created_at' => now()->subHour(),
    ]);
    PreoperacionalMoto::factory()->cierreDe($inicio, 150)->create();
    PreoperacionalMoto::factory()->create();

    app(TenantService::class)->set($empresa);
    ['hoja' => $hoja, 'encabezados' => $encabezados, 'filas' => $filas] = leerExcelPreoperacional(new PreoperacionalesMotoExport(PreoperacionalMoto::query()));

    expect($encabezados)->toHaveCount(15 + 27)
        ->and(array_slice($encabezados, 0, 15))->toBe(['Fecha', 'Hora', 'Registro', 'Conductor', 'Cédula', 'Cargo / Empresa', 'Placa', 'Latitud', 'Longitud', 'Kilometraje', 'Km fin', 'Km recorridos', 'Con novedades', 'Observaciones', 'Número de fotos'])
        ->and($encabezados)->toContain('Sistema de frenos — Freno delantero')
        ->and($filas)->toHaveCount(2);

    [$filaCierre, $filaInicio] = $filas;
    $columna = fn (string $titulo): int => array_search($titulo, $encabezados, true);

    expect($filaInicio[1])->toBe(substr($inicio->hora, 0, 5))
        ->and($filaInicio[2])->toBe('Inicio')
        ->and($filaInicio[4])->toBe(1012345678)
        ->and($filaInicio[6])->toBe('ABC12D')
        ->and($filaInicio[7])->toEqualWithDelta($inicio->latitud, 0.0000001)
        ->and($filaInicio[8])->toEqualWithDelta($inicio->longitud, 0.0000001)
        ->and($filaInicio[9])->toBe(1000)
        ->and($filaInicio[10])->toBe(1150)
        ->and($filaInicio[11])->toBe(150)
        ->and($filaInicio[12])->toBe('Sí')
        ->and($filaInicio[13])->toBe('=HYPERLINK("http://malo")')
        ->and($filaInicio[14])->toBe(2)
        ->and($filaInicio[$columna('Sistema de frenos — Freno delantero')])->toBe('No cumple')
        ->and($filaInicio[$columna('Sistema de frenos — Freno trasero')])->toBe('Cumple')
        ->and($filaCierre[2])->toBe('Cierre')
        ->and($filaCierre[$columna('Sistema de frenos — Freno delantero')])->toBeNull()
        ->and($hoja->getCell('N3')->getDataType())->toBe(DataType::TYPE_STRING);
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

    $this->actingAs($admin)->get(route('dashboard'))
        ->assertSee(route('sst.preoperacionales.index'), false)->assertSee(route('sst.preoperacional.inicio'), false);

    AjusteModulos::query()->create(['company_id' => $empresa->id, 'ocultos' => [AjusteModulos::SST_PREOPERACIONAL]]);
    AjusteModulos::olvidar();

    $this->actingAs($admin)->get(route('dashboard'))
        ->assertDontSee(route('sst.preoperacionales.index'), false)->assertDontSee(route('sst.preoperacional.inicio'), false);
    $this->actingAs($admin)->get(route('sst.preoperacionales.index'))->assertNotFound();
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
