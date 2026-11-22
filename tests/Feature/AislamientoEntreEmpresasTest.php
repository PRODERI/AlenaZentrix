<?php

use App\Livewire\Coordinador\SurveyAuditoria\SurveyRegistrosIndex;
use App\Models\Company;
use App\Models\SurveyAdjunto;
use App\Models\SurveyRegistro;
use App\Models\User;
use App\Services\TenantService;
use Database\Seeders\PermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/** @return array{0: Company, 1: Company, 2: SurveyRegistro, 3: SurveyAdjunto} dos empresas y un registro con foto de la segunda */
function empresasConUnRegistroAjeno(): array
{
    test()->seed(PermissionsSeeder::class);
    Storage::fake('s3');

    $propia = Company::factory()->create();
    $ajena = Company::factory()->create();
    $registro = SurveyRegistro::factory()->create(['company_id' => $ajena->id, 'orden_trabajo' => '999']);
    Storage::disk('s3')->put('survey123/ajena/foto.jpg', 'bytes-de-otra-empresa');
    $foto = SurveyAdjunto::query()->create([
        'survey_registro_id' => $registro->id, 'attachment_id' => 1, 'campo' => 'foto_fachada', 'nombre' => 'foto.jpg',
        'content_type' => 'image/jpeg', 'tamano' => 5, 'ruta' => 'survey123/ajena/foto.jpg', 'hash' => sha1('x'),
    ]);

    return [$propia, $ajena, $registro, $foto];
}

function coordinadorDe(?Company $empresa): User
{
    $usuario = User::factory()->create(['company_id' => $empresa?->id]);
    $usuario->assignRole('Coordinador');

    return $usuario;
}

test('un usuario con empresa activa no puede abrir un registro ni una foto de otra empresa', function () {
    [$propia, , $registro, $foto] = empresasConUnRegistroAjeno();
    $usuario = coordinadorDe($propia);

    $this->actingAs($usuario)->get(route('operaciones.survey-auditoria.show', $registro))->assertNotFound();
    $this->actingAs($usuario)->get(route('operaciones.survey-auditoria.adjuntos.show', $foto))->assertNotFound();
});

test('un usuario de la misma empresa sí abre el registro y su foto', function () {
    [, $ajena, $registro, $foto] = empresasConUnRegistroAjeno();
    $usuario = coordinadorDe($ajena);

    $this->actingAs($usuario)->get(route('operaciones.survey-auditoria.show', $registro))->assertOk();
    $this->actingAs($usuario)->get(route('operaciones.survey-auditoria.adjuntos.show', $foto))->assertOk();
});

test('si la empresa del usuario está desactivada no ve datos de ninguna empresa y se le cierra la sesión', function () {
    [, , $registro, $foto] = empresasConUnRegistroAjeno();
    $usuario = coordinadorDe(Company::factory()->inactiva()->create());

    $this->actingAs($usuario)->get(route('operaciones.survey-auditoria.show', $registro))->assertRedirect(route('login'));
    $this->assertGuest();

    $this->actingAs($usuario)->get(route('operaciones.survey-auditoria.adjuntos.show', $foto))->assertRedirect(route('login'));
});

test('un usuario sin empresa asignada no ve datos de ninguna empresa', function () {
    [, , $registro, $foto] = empresasConUnRegistroAjeno();
    $usuario = coordinadorDe(null);

    $this->actingAs($usuario)->get(route('operaciones.survey-auditoria.show', $registro))->assertRedirect(route('login'));
    $this->actingAs($usuario)->get(route('operaciones.survey-auditoria.adjuntos.show', $foto))->assertRedirect(route('login'));
    $this->assertGuest();
});

test('las solicitudes de Livewire de un usuario sin empresa activa se rechazan con 403', function () {
    [, , $registro] = empresasConUnRegistroAjeno();
    $usuario = coordinadorDe(null);

    $this->actingAs($usuario)->withHeaders(['X-Livewire' => 'true'])
        ->get(route('operaciones.survey-auditoria.show', $registro))->assertForbidden();
});

test('quien tiene la empresa desactivada puede cerrar sesión', function () {
    empresasConUnRegistroAjeno();
    $usuario = coordinadorDe(Company::factory()->inactiva()->create());

    $this->actingAs($usuario)->post(route('logout'))->assertRedirect();
    $this->assertGuest();
});

test('el superadministrador sigue su camino y no depende de una empresa', function () {
    empresasConUnRegistroAjeno();
    $super = User::factory()->superadmin()->create();

    $this->actingAs($super)->get(route('operaciones.survey-auditoria.index'))->assertRedirect(route('superadmin.dashboard'));
    $this->assertAuthenticatedAs($super);
});

test('la lista de registros solo trae los de la empresa del usuario', function () {
    [$propia, , $ajeno] = empresasConUnRegistroAjeno();
    $mio = SurveyRegistro::factory()->create(['company_id' => $propia->id]);
    $usuario = coordinadorDe($propia);
    app(TenantService::class)->set($propia);

    Livewire::actingAs($usuario)->test(SurveyRegistrosIndex::class)
        ->assertCanSeeTableRecords([$mio])->assertCanNotSeeTableRecords([$ajeno]);
});
