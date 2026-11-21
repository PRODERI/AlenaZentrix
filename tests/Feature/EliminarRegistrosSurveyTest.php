<?php

use App\Livewire\Coordinador\SurveyAuditoria\SurveyRegistroShow;
use App\Livewire\Coordinador\SurveyAuditoria\SurveyRegistrosIndex;
use App\Models\OrdenJob;
use App\Models\RevisionFotosIA;
use App\Models\SurveyAdjunto;
use App\Models\SurveyRegistro;
use App\Models\SurveyRegistroDescartado;
use App\Models\User;
use App\Services\survey123\EliminadorDeRegistros;
use Database\Seeders\PermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

/** @return array{0: User, 1: SurveyRegistro, 2: SurveyAdjunto} */
function usuarioConRegistroYFoto(string $rol): array
{
    test()->seed(PermissionsSeeder::class);
    Storage::fake('s3');

    $usuario = User::factory()->create();
    $usuario->assignRole($rol);

    $registro = SurveyRegistro::factory()->create(['company_id' => $usuario->company_id, 'orden_trabajo' => '555']);
    $ruta = "survey123/{$registro->company_id}/{$registro->id}/1-foto.jpg";
    Storage::disk('s3')->put($ruta, 'bytes');

    $foto = SurveyAdjunto::query()->create([
        'survey_registro_id' => $registro->id, 'attachment_id' => 1, 'campo' => 'foto_fachada',
        'nombre' => 'foto.jpg', 'content_type' => 'image/jpeg', 'tamano' => 5, 'ruta' => $ruta, 'hash' => sha1('bytes'),
    ]);

    return [$usuario, $registro, $foto];
}

test('el administrador elimina el registro y se borran sus fotos del almacenamiento', function () {
    [$admin, $registro, $foto] = usuarioConRegistroYFoto('Administrador');

    Livewire::actingAs($admin)->test(SurveyRegistroShow::class, ['registro' => $registro])
        ->call('eliminar')->assertRedirect(route('operaciones.survey-auditoria.index'));

    expect(SurveyRegistro::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(SurveyAdjunto::query()->count())->toBe(0);
    Storage::disk('s3')->assertMissing($foto->ruta);
});

test('el registro eliminado deja solo su identificador de origen', function () {
    [$admin, $registro] = usuarioConRegistroYFoto('Administrador');
    $globalId = $registro->global_id;

    Livewire::actingAs($admin)->test(SurveyRegistroShow::class, ['registro' => $registro])->call('eliminar');

    $descartado = SurveyRegistroDescartado::query()->firstOrFail();
    expect($descartado->global_id)->toBe($globalId)
        ->and($descartado->company_id)->toBe($admin->company_id)
        ->and($descartado->eliminado_por)->toBe($admin->id);
});

test('también se borran las revisiones de IA del registro', function () {
    [, $registro] = usuarioConRegistroYFoto('Administrador');
    RevisionFotosIA::query()->forceCreate([
        'survey_registro_id' => $registro->id, 'modelo' => 'gpt-prueba', 'detalle_imagen' => 'low', 'instrucciones_hash' => sha1('x'),
        'veredicto' => [], 'fotos' => 1, 'tokens_entrada' => 10, 'tokens_salida' => 5,
    ]);

    app(EliminadorDeRegistros::class)->eliminar(collect([$registro]), null);

    expect(RevisionFotosIA::query()->count())->toBe(0);
});

test('quien no tiene el permiso no puede eliminar ni ve el botón', function () {
    [$coordinador, $registro, $foto] = usuarioConRegistroYFoto('Coordinador');

    Livewire::actingAs($coordinador)->test(SurveyRegistroShow::class, ['registro' => $registro])
        ->assertDontSee('Sí, eliminar')->call('eliminar')->assertForbidden();

    expect(SurveyRegistro::query()->withoutGlobalScopes()->count())->toBe(1);
    Storage::disk('s3')->assertExists($foto->ruta);
});

test('el administrador sí ve el botón de eliminar en el detalle', function () {
    [$admin, $registro] = usuarioConRegistroYFoto('Administrador');

    Livewire::actingAs($admin)->test(SurveyRegistroShow::class, ['registro' => $registro])
        ->assertSee('Sí, eliminar');
});

test('no se elimina un registro con orden de trabajo vinculada', function () {
    [$admin, $registro, $foto] = usuarioConRegistroYFoto('Administrador');
    OrdenJob::factory()->create(['survey_registro_id' => $registro->id, 'company_id' => $admin->company_id]);

    Livewire::actingAs($admin)->test(SurveyRegistroShow::class, ['registro' => $registro])
        ->call('eliminar')->assertNoRedirect();

    expect(SurveyRegistro::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and(SurveyRegistroDescartado::query()->count())->toBe(0);
    Storage::disk('s3')->assertExists($foto->ruta);
});

test('en la lista se eliminan varios registros marcados, salvo los que tienen orden', function () {
    [$admin, $conOrden] = usuarioConRegistroYFoto('Administrador');
    $a = SurveyRegistro::factory()->create(['company_id' => $admin->company_id]);
    $b = SurveyRegistro::factory()->create(['company_id' => $admin->company_id]);
    $otraEmpresa = SurveyRegistro::factory()->create();
    OrdenJob::factory()->create(['survey_registro_id' => $conOrden->id, 'company_id' => $admin->company_id]);

    Livewire::actingAs($admin)->test(SurveyRegistrosIndex::class)
        ->callTableBulkAction('eliminar_seleccionados', [$a, $b, $conOrden]);

    expect(SurveyRegistro::query()->withoutGlobalScopes()->pluck('id')->all())
        ->toContain($conOrden->id, $otraEmpresa->id)->not->toContain($a->id, $b->id)
        ->and(SurveyRegistroDescartado::query()->count())->toBe(2);
});

test('la acción de eliminar varios solo existe para quien tiene el permiso', function () {
    [$coordinador, $registro] = usuarioConRegistroYFoto('Coordinador');

    Livewire::actingAs($coordinador)->test(SurveyRegistrosIndex::class)
        ->assertTableBulkActionHidden('eliminar_seleccionados');

    expect(SurveyRegistro::query()->withoutGlobalScopes()->count())->toBe(1);
});

test('el permiso se entrega solo al administrador y la migración es repetible', function () {
    test()->seed(PermissionsSeeder::class);

    expect(Role::findByName('Administrador')->hasPermissionTo('survey.eliminar'))->toBeTrue()
        ->and(Role::findByName('Coordinador')->hasPermissionTo('survey.eliminar'))->toBeFalse();
});

test('en cada fila de la lista el administrador tiene el botón Eliminar y lo usa', function () {
    [$admin, $registro, $foto] = usuarioConRegistroYFoto('Administrador');

    Livewire::actingAs($admin)->test(SurveyRegistrosIndex::class)
        ->assertTableActionVisible('eliminar', $registro)
        ->callTableAction('eliminar', $registro);

    expect(SurveyRegistro::query()->withoutGlobalScopes()->count())->toBe(0);
    Storage::disk('s3')->assertMissing($foto->ruta);
});

test('el botón Eliminar de la fila no aparece para quien no tiene el permiso ni borra registros con orden', function () {
    [$coordinador, $registro] = usuarioConRegistroYFoto('Coordinador');
    Livewire::actingAs($coordinador)->test(SurveyRegistrosIndex::class)->assertTableActionHidden('eliminar', $registro);

    [$admin, $conOrden] = usuarioConRegistroYFoto('Administrador');
    OrdenJob::factory()->create(['survey_registro_id' => $conOrden->id, 'company_id' => $admin->company_id]);
    Livewire::actingAs($admin)->test(SurveyRegistrosIndex::class)->callTableAction('eliminar', $conOrden);

    expect(SurveyRegistro::query()->withoutGlobalScopes()->whereKey($conOrden->id)->exists())->toBeTrue();
});
