<?php

use App\Console\Commands\LimpiarZipsAuditoria;
use App\Jobs\ArmarZipPdfAuditoriasJob;
use App\Jobs\GenerarPdfParaZipAuditoriaJob;
use App\Jobs\GenerarZipPdfAuditoriasJob;
use App\Livewire\Coordinador\SurveyAuditoria\SurveyRegistrosIndex;
use App\Models\Company;
use App\Models\SurveyAdjunto;
use App\Models\SurveyRegistro;
use App\Models\User;
use App\Notifications\ZipPdfAuditoriasListoNotification;
use App\Services\survey123\AuditoriaSurveyRegistro;
use App\Services\survey123\DatosPdfAuditoria;
use Database\Seeders\PermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    ini_set('memory_limit', '512M');
    $this->seed(PermissionsSeeder::class);
    Storage::fake('s3');
    Storage::fake('local');
});

function usuarioDePdfMasivo(string $rol = 'Coordinador', ?Company $empresa = null): User
{
    $usuario = User::factory()->create($empresa ? ['company_id' => $empresa->id] : []);
    $usuario->assignRole($rol);

    return $usuario;
}

/** @return array<int, SurveyRegistro> */
function registrosEjecutados(User $usuario, array $ots): array
{
    return array_map(fn (string $ot) => SurveyRegistro::factory()->create([
        'company_id' => $usuario->company_id, 'orden_trabajo' => $ot, 'suspension_ejecutada' => true,
    ]), $ots);
}

function fotoGdParaZip(SurveyRegistro $registro): void
{
    $imagen = imagecreatetruecolor(800, 600);
    imagefilledrectangle($imagen, 0, 0, 800, 600, imagecolorallocate($imagen, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
    ob_start();
    imagejpeg($imagen);
    $contenido = ob_get_clean();
    imagedestroy($imagen);

    $ruta = "survey123/{$registro->id}/f.jpg";
    Storage::disk('s3')->put($ruta, $contenido);
    SurveyAdjunto::query()->create([
        'survey_registro_id' => $registro->id, 'attachment_id' => random_int(1, 10_000_000), 'campo' => 'foto_fachada',
        'nombre' => 'f.jpg', 'content_type' => 'image/jpeg', 'ruta' => $ruta, 'hash' => sha1($contenido.$registro->id),
    ]);
}

test('la acción de fila existe y apunta al PDF del registro', function () {
    $usuario = usuarioDePdfMasivo();
    [$registro] = registrosEjecutados($usuario, ['4001']);

    Livewire::actingAs($usuario)->test(SurveyRegistrosIndex::class)
        ->assertTableActionVisible('descargar_pdf', $registro)
        ->assertTableActionHasUrl('descargar_pdf', route('operaciones.survey-auditoria.pdf', $registro), $registro);
});

test('sin el permiso para ver órdenes no aparecen las acciones de PDF', function () {
    $lector = usuarioDePdfMasivo('Lector');
    [$registro] = registrosEjecutados($lector, ['4001']);

    // El Lector no entra a la pantalla; se comprueba la visibilidad de las acciones con el componente directo.
    Livewire::actingAs($lector)->test(SurveyRegistrosIndex::class)
        ->assertTableActionHidden('descargar_pdf', $registro)
        ->assertTableBulkActionHidden('descargar_pdfs_seleccionados');
});

test('la acción masiva despacha el job con los ids seleccionados y el usuario', function () {
    Queue::fake();
    $usuario = usuarioDePdfMasivo();
    [$a, $b, $c] = registrosEjecutados($usuario, ['4001', '4002', '4003']);

    Livewire::actingAs($usuario)->test(SurveyRegistrosIndex::class)
        ->callTableBulkAction('descargar_pdfs_seleccionados', [$a, $b])
        ->assertNotified();

    Queue::assertPushed(GenerarZipPdfAuditoriasJob::class, function (GenerarZipPdfAuditoriasJob $job) use ($a, $b, $usuario): bool {
        $propiedades = (array) $job;

        return collect($job->registroIds)->sort()->values()->all() === collect([$a->id, $b->id])->sort()->values()->all()
            && in_array($usuario->id, $propiedades, true);
    });
});

test('la acción de lo filtrado despacha solo los registros filtrados de la empresa del usuario', function () {
    Queue::fake();
    $usuario = usuarioDePdfMasivo();
    [$a, $b] = registrosEjecutados($usuario, ['4001', '4002']);
    $ajeno = SurveyRegistro::factory()->create(['company_id' => Company::factory()->create()->id, 'suspension_ejecutada' => true]);

    Livewire::actingAs($usuario)->test(SurveyRegistrosIndex::class)
        ->searchTable('4001')
        ->callAction(TestAction::make('descargar_pdfs_filtrados')->table())
        ->assertNotified();

    Queue::assertPushed(GenerarZipPdfAuditoriasJob::class, fn (GenerarZipPdfAuditoriasJob $job): bool => $job->registroIds === [$a->id]);

    Livewire::actingAs($usuario)->test(SurveyRegistrosIndex::class)
        ->callAction(TestAction::make('descargar_pdfs_filtrados')->table());

    Queue::assertPushed(GenerarZipPdfAuditoriasJob::class, fn (GenerarZipPdfAuditoriasJob $job): bool => collect($job->registroIds)->sort()->values()->all() === collect([$a->id, $b->id])->sort()->values()->all()
        && ! in_array($ajeno->id, $job->registroIds, true));
});

test('sobre el límite no despacha el job y avisa', function () {
    Queue::fake();
    config(['survey_auditoria.pdf_zip_maximo' => 2]);
    $usuario = usuarioDePdfMasivo();
    registrosEjecutados($usuario, ['4001', '4002', '4003']);

    Livewire::actingAs($usuario)->test(SurveyRegistrosIndex::class)
        ->callAction(TestAction::make('descargar_pdfs_filtrados')->table())
        ->assertNotified('Son demasiados registros');

    Queue::assertNothingPushed();
});

test('el job genera un ZIP con los PDF, deja en LEEME.txt el que falla y avisa con enlace firmado', function () {
    $usuario = usuarioDePdfMasivo();
    [$a, $b, $malo] = registrosEjecutados($usuario, ['4001', '4002', '999']);
    foreach ([$a, $b, $malo] as $registro) {
        app(AuditoriaSurveyRegistro::class)->auditarYGuardar($registro);
    }
    fotoGdParaZip($a);

    $real = app(DatosPdfAuditoria::class);
    $this->mock(DatosPdfAuditoria::class, function ($mock) use ($real): void {
        $mock->shouldReceive('armar')->andReturnUsing(function (SurveyRegistro $registro) use ($real): array {
            if ($registro->orden_trabajo === '999') {
                throw new RuntimeException('falla simulada');
            }

            return $real->armar($registro);
        });
    });

    $job = new GenerarZipPdfAuditoriasJob([$a->id, $b->id, $malo->id], $usuario->id);
    app()->call([$job, 'handle']);

    $archivos = Storage::disk('local')->allFiles("zips-auditoria/{$usuario->id}");
    expect($archivos)->toHaveCount(1);

    $zip = new ZipArchive;
    expect($zip->open(Storage::disk('local')->path($archivos[0])))->toBeTrue();
    $nombres = collect(range(0, $zip->numFiles - 1))->map(fn (int $i) => $zip->getNameIndex($i))->sort()->values()->all();
    expect($nombres)->toBe(['LEEME.txt', 'auditoria-suspension-4001.pdf', 'auditoria-suspension-4002.pdf'])
        ->and($zip->getFromName('LEEME.txt'))->toContain('No se pudo generar: OT 999')
        ->and(str_starts_with($zip->getFromName('auditoria-suspension-4001.pdf'), '%PDF'))->toBeTrue();
    $zip->close();

    $notificacion = $usuario->unreadNotifications()->where('type', ZipPdfAuditoriasListoNotification::class)->first();
    expect($notificacion)->not->toBeNull()
        ->and($notificacion->data['cantidad'])->toBe(2)
        ->and($notificacion->data['omitidos'])->toBe(1)
        ->and(URL::hasValidSignature(request()->create($notificacion->data['url'])))->toBeTrue();
});

test('el job no incluye registros de otra empresa', function () {
    $usuario = usuarioDePdfMasivo();
    [$propio] = registrosEjecutados($usuario, ['4001']);
    $ajeno = SurveyRegistro::factory()->create(['company_id' => Company::factory()->create()->id, 'orden_trabajo' => '7777']);

    app()->call([new GenerarZipPdfAuditoriasJob([$propio->id, $ajeno->id], $usuario->id), 'handle']);

    $zip = new ZipArchive;
    $zip->open(Storage::disk('local')->path(Storage::disk('local')->allFiles("zips-auditoria/{$usuario->id}")[0]));
    expect($zip->numFiles)->toBe(1)->and($zip->getNameIndex(0))->toBe('auditoria-suspension-4001.pdf');
    $zip->close();
});

/** Crea un ZIP del usuario y devuelve la URL firmada para descargarlo. */
function zipFirmadoDe(User $usuario, ?string $ruta = null): string
{
    $ruta ??= "zips-auditoria/{$usuario->id}/prueba.zip";
    Storage::disk('local')->put($ruta, 'contenido zip');

    return URL::temporarySignedRoute('operaciones.survey-auditoria.zip-descarga', now()->addMinutes(60), ['path' => $ruta]);
}

test('la descarga firmada del dueño responde 200 y borra el archivo', function () {
    $usuario = usuarioDePdfMasivo();

    $respuesta = $this->actingAs($usuario)->get(zipFirmadoDe($usuario))->assertOk();

    // El borrado ocurre al enviar el contenido; en las pruebas se envía a mano.
    ob_start();
    $respuesta->baseResponse->sendContent();
    ob_end_clean();

    Storage::disk('local')->assertMissing("zips-auditoria/{$usuario->id}/prueba.zip");
});

test('sin firma la descarga da 403', function () {
    $usuario = usuarioDePdfMasivo();
    Storage::disk('local')->put("zips-auditoria/{$usuario->id}/prueba.zip", 'x');

    $this->actingAs($usuario)
        ->get(route('operaciones.survey-auditoria.zip-descarga', ['path' => "zips-auditoria/{$usuario->id}/prueba.zip"]))
        ->assertForbidden();
});

test('otro usuario no puede descargar el ZIP', function () {
    $dueno = usuarioDePdfMasivo();
    $otro = usuarioDePdfMasivo();
    $url = zipFirmadoDe($dueno);

    $this->actingAs($otro)->get($url)->assertForbidden();
    Storage::disk('local')->assertExists("zips-auditoria/{$dueno->id}/prueba.zip");
});

test('un ZIP inexistente da 404', function () {
    $usuario = usuarioDePdfMasivo();
    $url = URL::temporarySignedRoute('operaciones.survey-auditoria.zip-descarga', now()->addMinutes(5), ['path' => "zips-auditoria/{$usuario->id}/no-existe.zip"]);

    $this->actingAs($usuario)->get($url)->assertNotFound();
});

test('la descarga rechaza rutas con ..', function () {
    $usuario = usuarioDePdfMasivo();
    $url = URL::temporarySignedRoute('operaciones.survey-auditoria.zip-descarga', now()->addMinutes(5), ['path' => "zips-auditoria/{$usuario->id}/../otro/x.zip"]);

    $this->actingAs($usuario)->get($url)->assertForbidden();
});

test('el comando de limpieza borra solo los ZIP viejos', function () {
    $disco = Storage::disk('local');
    $disco->put('zips-auditoria/u1/viejo.zip', 'x');
    $disco->put('zips-auditoria/u1/nuevo.zip', 'x');
    touch($disco->path('zips-auditoria/u1/viejo.zip'), now()->subHours(3)->getTimestamp());

    $this->artisan(LimpiarZipsAuditoria::class)->assertSuccessful();

    $disco->assertMissing('zips-auditoria/u1/viejo.zip');
    $disco->assertExists('zips-auditoria/u1/nuevo.zip');
});

test('el aviso aparece tras recargar mientras la notificación no se lea y se marca al descargar', function () {
    $usuario = usuarioDePdfMasivo();
    $url = zipFirmadoDe($usuario);
    $usuario->notify(new ZipPdfAuditoriasListoNotification($url, 3, 1));

    $componente = Livewire::actingAs($usuario)->test(SurveyRegistrosIndex::class)
        ->assertSee('Tu ZIP con 3 PDF está listo')
        ->assertSee('Descargar ZIP');

    Livewire::actingAs($usuario)->test(SurveyRegistrosIndex::class)->assertSee('Tu ZIP con 3 PDF está listo');

    $id = $usuario->unreadNotifications()->first()->id;
    $componente->call('descargarZip', $id)->assertRedirect($url);

    expect($usuario->fresh()->unreadNotifications()->count())->toBe(0);
    Livewire::actingAs($usuario)->test(SurveyRegistrosIndex::class)->assertDontSee('Tu ZIP con');
});

// ── El ZIP se arma por partes ────────────────────────────────────────────────

test('el job reparte el ZIP en una cadena: un trabajo por PDF, en orden de OT, y uno final que lo arma', function () {
    Bus::fake();
    $usuario = usuarioDePdfMasivo();
    [$b, $a] = registrosEjecutados($usuario, ['4002', '4001']);

    app()->call([new GenerarZipPdfAuditoriasJob([$b->id, $a->id], $usuario->id), 'handle']);

    Bus::assertChained([
        fn (GenerarPdfParaZipAuditoriaJob $job): bool => $job->registroId === $a->id && $job->nombre === 'auditoria-suspension-4001.pdf',
        fn (GenerarPdfParaZipAuditoriaJob $job): bool => $job->registroId === $b->id && $job->nombre === 'auditoria-suspension-4002.pdf',
        fn (ArmarZipPdfAuditoriasJob $job): bool => $job->userId === $usuario->id && str_starts_with($job->rutaZip, "zips-auditoria/{$usuario->id}/"),
    ]);
});

test('cada paso tiene reintentos, para que un reinicio del trabajador no tumbe el ZIP', function () {
    expect((new GenerarPdfParaZipAuditoriaJob('r', 'u', 'c', 'a.pdf'))->tries)->toBe(3)
        ->and((new ArmarZipPdfAuditoriasJob('c', 'z.zip', 'u'))->tries)->toBe(3)
        ->and((new GenerarZipPdfAuditoriasJob(['r'], 'u'))->tries)->toBe(3);
});

test('repetir un paso de PDF tras un reinicio no duplica el archivo y el ZIP sale completo', function () {
    $usuario = usuarioDePdfMasivo();
    [$a] = registrosEjecutados($usuario, ['4001']);
    $carpeta = "zips-auditoria/{$usuario->id}/partes-prueba";
    $rutaZip = "zips-auditoria/{$usuario->id}/auditoria-suspensiones-prueba.zip";

    $paso = new GenerarPdfParaZipAuditoriaJob($a->id, $usuario->id, $carpeta, 'auditoria-suspension-4001.pdf');
    app()->call([$paso, 'handle']);
    app()->call([$paso, 'handle']);
    app()->call([new ArmarZipPdfAuditoriasJob($carpeta, $rutaZip, $usuario->id), 'handle']);

    $zip = new ZipArchive;
    $zip->open(Storage::disk('local')->path($rutaZip));
    expect($zip->numFiles)->toBe(1)->and($zip->getNameIndex(0))->toBe('auditoria-suspension-4001.pdf');
    $zip->close();
    Storage::disk('local')->assertMissing($carpeta);
});

test('si la cadena falla se borran los PDF a medio armar y se avisa al usuario', function () {
    $usuario = usuarioDePdfMasivo();
    $carpeta = "zips-auditoria/{$usuario->id}/partes-prueba";
    Storage::disk('local')->put("{$carpeta}/auditoria-suspension-4001.pdf", '%PDF');

    GenerarZipPdfAuditoriasJob::avisarFallo($usuario->id, new RuntimeException('el trabajador murió'), $carpeta);

    Storage::disk('local')->assertMissing($carpeta);
    expect($usuario->notifications()->get()->pluck('data.title')->all())->toContain('No se pudo generar el ZIP de PDF');
});

test('la limpieza borra las carpetas temporales abandonadas y deja las que siguen trabajando', function () {
    $disco = Storage::disk('local');
    $disco->put('zips-auditoria/u1/partes-vieja/a.pdf', 'x');
    $disco->put('zips-auditoria/u1/partes-viva/a.pdf', 'x');
    touch($disco->path('zips-auditoria/u1/partes-vieja/a.pdf'), now()->subHours(13)->getTimestamp());
    touch($disco->path('zips-auditoria/u1/partes-vieja'), now()->subHours(13)->getTimestamp());

    $this->artisan(LimpiarZipsAuditoria::class)->assertSuccessful();

    $disco->assertMissing('zips-auditoria/u1/partes-vieja');
    $disco->assertExists('zips-auditoria/u1/partes-viva/a.pdf');
});
