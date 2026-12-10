<?php

use App\Enums\ConclusionAuditoria;
use App\Jobs\ConsultarUbicacionDelContratoJob;
use App\Jobs\RevisarFotosIAJob;
use App\Models\AjusteRevisionIA;
use App\Models\Company;
use App\Models\Contratista;
use App\Models\SurveyAdjunto;
use App\Models\SurveyRegistro;
use App\Models\TecnicoSurvey;
use App\Models\UbicacionContrato;
use App\Services\survey123\EliminadorDeRegistros;
use App\Services\survey123\HuellaDeFoto;
use App\Services\survey123\RegistradorDeDecision;
use App\Services\survey123\Survey123Client;
use App\Services\survey123\Survey123Mapeador;
use App\Services\survey123\Survey123Sincronizador;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

const SERVICIO = 'https://services.test/FeatureServer/0';

function metadatosSurvey(): array
{
    return [
        'objectIdField' => 'OBJECTID',
        'globalIdField' => 'GlobalID',
        'editFieldsInfo' => ['editDateField' => 'EditDate', 'creationDateField' => 'CreationDate'],
        'fields' => [
            ['name' => 'OBJECTID', 'alias' => 'ObjectID'],
            ['name' => 'GlobalID', 'alias' => 'GlobalID'],
            ['name' => 'fecha', 'alias' => 'Fecha de registro'],
            ['name' => 'tecnico', 'alias' => 'Nombre del Técnico'],
            ['name' => 'contrato', 'alias' => 'Contrato'],
            ['name' => 'ot', 'alias' => 'Orden de Trabajo'],
            ['name' => 'categoria', 'alias' => 'Categoría en campo', 'domain' => ['codedValues' => [
                ['code' => 'residencial', 'name' => 'Residencial'],
            ]]],
            ['name' => 'serie_medidor', 'alias' => 'Serie de medidor instalado'],
            ['name' => 'lectura', 'alias' => 'Lectura del medidor instalado'],
            ['name' => 'actividad', 'alias' => '¿Qué actividad va a ejecutar?', 'domain' => ['codedValues' => [
                ['code' => 'suspension', 'name' => 'Suspensión'],
            ]]],
            ['name' => 'ejecutada', 'alias' => '¿Se pudo ejecutar la suspensión?', 'domain' => ['codedValues' => [
                ['code' => 'si', 'name' => 'Sí'], ['code' => 'no', 'name' => 'No'],
            ]]],
            ['name' => 'metodo', 'alias' => '¿Método de suspensión instalado?', 'domain' => ['codedValues' => [
                ['code' => 'tapon_acometida', 'name' => 'Taponamiento de acometida'],
            ]]],
            ['name' => 'sonda_reconexion', 'alias' => 'Serie de la sonda utilizada'],
            ['name' => 'sonda_suspension', 'alias' => 'Serie de la sonda utilizada'],
            ['name' => 'justificacion', 'alias' => 'JUSTIFICACIÓN'],
            ['name' => 'EditDate', 'alias' => 'EditDate'],
            ['name' => 'CreationDate', 'alias' => 'CreationDate'],
        ],
    ];
}

function featureSurvey(int $objectId = 2, int $editMs = 1_763_600_000_000): array
{
    return [
        'attributes' => [
            'OBJECTID' => $objectId,
            'GlobalID' => "gid-{$objectId}",
            'fecha' => 1_762_800_000_000,
            'tecnico' => 'Luis Quiroga',
            'contrato' => 296192.0,
            'ot' => 319890863,
            'categoria' => 'residencial',
            'serie_medidor' => 981797,
            'lectura' => 6972.0,
            'actividad' => 'suspension',
            'ejecutada' => 'si',
            'metodo' => 'tapon_acometida',
            'sonda_suspension' => null,
            'justificacion' => 'Se realiza suspension desde acometida',
            'EditDate' => $editMs,
            'CreationDate' => 1_762_800_000_000,
        ],
        'geometry' => ['x' => -75.488048, 'y' => 10.407333],
    ];
}

function simularArcGis(array $features, array $adjuntos = []): void
{
    Http::fake([
        '*/sharing/rest/generateToken' => Http::response(['token' => 'tok-prueba']),
        SERVICIO => Http::response(metadatosSurvey()),
        SERVICIO.'/query' => Http::response(['features' => $features]),
        SERVICIO.'/queryAttachments' => Http::response(['attachmentGroups' => $adjuntos]),
        SERVICIO.'/*/attachments/*' => Http::response('contenido-de-foto'),
    ]);
}

function clienteSurvey(): Survey123Client
{
    return new Survey123Client('usuario', 'clave', 'https://portal.test', SERVICIO);
}

test('el mapeador traduce un registro de Survey123 a nuestras columnas', function () {
    $datos = (new Survey123Mapeador(metadatosSurvey()))->mapear(featureSurvey());

    expect($datos['global_id'])->toBe('gid-2')
        ->and($datos['tecnico'])->toBe('Luis Quiroga')
        ->and($datos['contrato'])->toBe('296192')
        ->and($datos['orden_trabajo'])->toBe('319890863')
        ->and($datos['categoria'])->toBe('residencial')
        ->and($datos['serie_medidor'])->toBe('981797')
        ->and($datos['lectura_medidor'])->toBe('6972')
        ->and($datos['actividad'])->toBe('suspension')
        ->and($datos['suspension_ejecutada'])->toBeTrue()
        ->and($datos['metodo_suspension'])->toBe('taponamiento_acometida')
        ->and($datos['latitud'])->toBe(10.407333)
        ->and($datos['longitud'])->toBe(-75.488048)
        ->and($datos['fecha_registro'])->not->toBeNull()
        ->and($datos['payload'])->toHaveKey('ot');
});

test('con alias repetidos, la sonda de la suspensión es la última pregunta del formulario', function () {
    $feature = featureSurvey();
    $feature['attributes']['sonda_reconexion'] = 111;
    $feature['attributes']['sonda_suspension'] = 222;

    $datos = (new Survey123Mapeador(metadatosSurvey()))->mapear($feature);

    expect($datos['serie_sonda'])->toBe('222');
});

function metadatosConReconexion(): array
{
    $metadatos = metadatosSurvey();

    foreach ($metadatos['fields'] as &$campo) {
        if ($campo['name'] === 'actividad') {
            $campo['domain']['codedValues'][] = ['code' => 'reconexion', 'name' => 'Reconexión'];
        }
    }

    return $metadatos;
}

test('el filtro pide al servicio solo la actividad de suspensión, con los códigos del formulario', function () {
    expect((new Survey123Mapeador(metadatosConReconexion()))->filtroSoloSuspension())->toBe("actividad IN ('suspension')");
});

test('si el formulario no trae la lista de actividades no hay filtro para el servicio', function () {
    $metadatos = metadatosSurvey();
    $metadatos['fields'] = array_values(array_filter($metadatos['fields'], fn (array $c): bool => $c['name'] !== 'actividad'));

    expect((new Survey123Mapeador($metadatos))->filtroSoloSuspension())->toBeNull();
});

test('sincronizar consulta al servicio solo suspensiones y no guarda lo que no diga suspensión', function () {
    $empresa = Company::factory()->create();
    $reconexion = featureSurvey(3);
    $reconexion['attributes']['actividad'] = 'reconexion';
    $sinActividad = featureSurvey(4);
    $sinActividad['attributes']['actividad'] = null;

    Http::fake([
        '*/sharing/rest/generateToken' => Http::response(['token' => 'tok-prueba']),
        SERVICIO => Http::response(metadatosConReconexion()),
        SERVICIO.'/query' => Http::response(['features' => [featureSurvey(2), $reconexion, $sinActividad]]),
        SERVICIO.'/queryAttachments' => Http::response(['attachmentGroups' => []]),
    ]);

    $resumen = (new Survey123Sincronizador(clienteSurvey()))->sincronizar($empresa->id, null, false);

    expect($resumen['nuevos'])->toBe(1)
        ->and(SurveyRegistro::query()->withoutGlobalScopes()->pluck('global_id')->all())->toBe(['gid-2']);

    Http::assertSent(fn ($peticion): bool => str_ends_with($peticion->url(), '/query')
        && str_contains(urldecode((string) $peticion->body()), "actividad IN ('suspension')"));
});

test('sincronizar crea registros y copia las fotos a S3', function () {
    Storage::fake('s3');
    $empresa = Company::factory()->create();
    simularArcGis([featureSurvey()], [
        ['parentObjectId' => 2, 'attachmentInfos' => [
            ['id' => 10, 'globalId' => 'a-10', 'name' => 'foto_fachada-20261110-152207.jpg', 'contentType' => 'image/jpeg', 'size' => 17, 'keywords' => 'foto_fachada'],
            ['id' => 11, 'globalId' => 'a-11', 'name' => 'foto_medidor-20261110-152222.jpg', 'contentType' => 'image/jpeg', 'size' => 17, 'keywords' => 'foto_medidor'],
        ]],
    ]);

    $resumen = (new Survey123Sincronizador(clienteSurvey()))->sincronizar($empresa->id);

    expect($resumen)->toMatchArray(['nuevos' => 1, 'fotos' => 2, 'errores' => 0]);

    $registro = SurveyRegistro::query()->withoutGlobalScopes()->firstOrFail();
    expect($registro->company_id)->toBe($empresa->id)
        ->and($registro->adjuntos)->toHaveCount(2);

    $foto = SurveyAdjunto::query()->where('campo', 'foto_fachada')->firstOrFail();
    Storage::disk('s3')->assertExists($foto->ruta);
    expect($foto->hash)->toBe(sha1('contenido-de-foto'));
});

test('si la suspensión no se ejecutó solo se copian las fotos de fachada, y al pasar a ejecutada se copian las demás', function () {
    Storage::fake('s3');
    $empresa = Company::factory()->create();
    $adjuntos = [['parentObjectId' => 2, 'attachmentInfos' => [
        ['id' => 10, 'globalId' => 'a-10', 'name' => 'foto_fachada-1.jpg', 'contentType' => 'image/jpeg', 'size' => 17, 'keywords' => 'foto_fachada'],
        ['id' => 11, 'globalId' => 'a-11', 'name' => 'foto_medidor-1.jpg', 'contentType' => 'image/jpeg', 'size' => 17, 'keywords' => 'foto_medidor'],
        ['id' => 12, 'globalId' => 'a-12', 'name' => 'foto_actividad1-1.jpg', 'contentType' => 'image/jpeg', 'size' => 17, 'keywords' => 'foto_actividad1'],
    ]]];

    $noEjecutada = featureSurvey(2, 1_763_600_000_000);
    $noEjecutada['attributes']['ejecutada'] = 'no';
    simularArcGis([$noEjecutada], $adjuntos);

    $primera = (new Survey123Sincronizador(clienteSurvey()))->sincronizar($empresa->id);

    expect($primera['fotos'])->toBe(1)
        ->and(SurveyAdjunto::query()->pluck('campo')->all())->toBe(['foto_fachada']);

    Http::swap(new Factory);
    simularArcGis([featureSurvey(2, 1_763_700_000_000)], $adjuntos);

    $segunda = (new Survey123Sincronizador(clienteSurvey()))->sincronizar($empresa->id);

    expect($segunda['fotos'])->toBe(2)
        ->and(SurveyAdjunto::query()->count())->toBe(3);
});

test('sincronizar dos veces no duplica registros ni fotos', function () {
    Storage::fake('s3');
    $empresa = Company::factory()->create();
    $adjuntos = [['parentObjectId' => 2, 'attachmentInfos' => [
        ['id' => 10, 'name' => 'foto_fachada-1.jpg', 'keywords' => 'foto_fachada'],
    ]]];
    simularArcGis([featureSurvey()], $adjuntos);

    $sincronizador = new Survey123Sincronizador(clienteSurvey());
    $sincronizador->sincronizar($empresa->id);
    $segunda = $sincronizador->sincronizar($empresa->id);

    expect($segunda)->toMatchArray(['nuevos' => 0, 'sin_cambios' => 1, 'fotos' => 0])
        ->and(SurveyRegistro::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and(SurveyAdjunto::query()->count())->toBe(1);
});

test('un registro editado en el origen se actualiza sin perder su estado', function () {
    Storage::fake('s3');
    $empresa = Company::factory()->create();

    simularArcGis([featureSurvey(2, 1_763_600_000_000)]);
    (new Survey123Sincronizador(clienteSurvey()))->sincronizar($empresa->id, conFotos: false);

    SurveyRegistro::query()->withoutGlobalScopes()->update(['estado' => 'asignado']);

    $editado = featureSurvey(2, 1_763_700_000_000);
    $editado['attributes']['lectura'] = 7000.0;
    Http::swap(new Factory);
    simularArcGis([$editado]);

    $resumen = (new Survey123Sincronizador(clienteSurvey()))->sincronizar($empresa->id, conFotos: false);

    $registro = SurveyRegistro::query()->withoutGlobalScopes()->firstOrFail();
    expect($resumen['actualizados'])->toBe(1)
        ->and($registro->lectura_medidor)->toBe('7000')
        ->and($registro->estado->value)->toBe('asignado');
});

test('forzar reescribe un registro sin cambios en el origen, pero sin pedir una corrección', function () {
    Storage::fake('s3');
    $empresa = Company::factory()->create();

    simularArcGis([featureSurvey()]);
    (new Survey123Sincronizador(clienteSurvey()))->sincronizar($empresa->id, conFotos: false);
    SurveyRegistro::query()->withoutGlobalScopes()->update(['tecnico' => null]);

    $normal = (new Survey123Sincronizador(clienteSurvey()))->sincronizar($empresa->id, conFotos: false);
    $registro = SurveyRegistro::query()->withoutGlobalScopes()->firstOrFail();

    expect($normal['actualizados'])->toBe(0)
        ->and($registro->tecnico)->toBeNull();

    $forzado = (new Survey123Sincronizador(clienteSurvey()))->sincronizar($empresa->id, conFotos: false, forzar: true);
    $registro = SurveyRegistro::query()->withoutGlobalScopes()->firstOrFail();

    expect($forzado['actualizados'])->toBe(1)
        ->and($registro->tecnico)->toBe('Luis Quiroga')
        ->and($registro->auditado_en)->not->toBeNull();
});

test('el cliente informa el error cuando ArcGIS rechaza las credenciales', function () {
    Http::fake([
        '*/sharing/rest/generateToken' => Http::response(['error' => [
            'code' => 400, 'message' => 'Unable to generate token.', 'details' => ['Invalid username or password.'],
        ]]),
        '*/sharing/rest/oauth2/authorize*' => Http::response('<html>sin estado</html>'),
    ]);

    expect(fn () => clienteSurvey()->metadatos())
        ->toThrow(RuntimeException::class, 'Invalid username or password');
});

test('el token viaja en la cabecera y no en la URL', function () {
    simularArcGis([]);

    clienteSurvey()->metadatos();

    Http::assertSent(fn ($request) => $request->url() === SERVICIO
        && $request->hasHeader('X-Esri-Authorization', 'Bearer tok-prueba')
        && ! str_contains($request->url(), 'token'));
});

test('si generateToken falla, el cliente inicia sesión por OAuth como el navegador', function () {
    Http::fake([
        '*/sharing/rest/generateToken' => Http::response(['error' => ['code' => 400, 'message' => 'Unable to generate token.']]),
        '*/sharing/rest/oauth2/authorize*' => Http::response('{"oauth_state":"estado-123"}'),
        '*/sharing/oauth2/signin' => Http::response('', 302, ['Location' => 'https://survey123.arcgis.com/surveys#access_token=tok-oauth&expires_in=7200']),
        SERVICIO => Http::response(metadatosSurvey()),
    ]);

    clienteSurvey()->metadatos();

    Http::assertSent(fn ($request) => $request->url() === SERVICIO
        && $request->hasHeader('X-Esri-Authorization', 'Bearer tok-oauth'));
});

test('si tampoco funciona el OAuth, se informa el error de generateToken', function () {
    Http::fake([
        '*/sharing/rest/generateToken' => Http::response(['error' => ['code' => 400, 'message' => 'Unable to generate token.', 'details' => ['Invalid username or password.']]]),
        '*/sharing/rest/oauth2/authorize*' => Http::response('<html>sin estado</html>'),
    ]);

    expect(fn () => clienteSurvey()->metadatos())
        ->toThrow(RuntimeException::class, 'Invalid username or password');
});

test('una foto que no se pudo guardar no se registra y se cuenta como error', function () {
    $empresa = Company::factory()->create();
    simularArcGis([featureSurvey()], [
        ['parentObjectId' => 2, 'attachmentInfos' => [['id' => 10, 'name' => 'foto_fachada-1.jpg', 'keywords' => 'foto_fachada']]],
    ]);

    $discoCaido = Mockery::mock();
    $discoCaido->shouldReceive('put')->andReturn(false);
    Storage::shouldReceive('disk')->with('s3')->andReturn($discoCaido);

    $resumen = (new Survey123Sincronizador(clienteSurvey()))->sincronizar($empresa->id);

    expect($resumen)->toMatchArray(['nuevos' => 1, 'fotos' => 0, 'errores' => 1])
        ->and(SurveyAdjunto::query()->count())->toBe(0);
});

test('las fotos se guardan en el disco configurado', function () {
    config(['services.survey123.disco_fotos' => 'local']);
    Storage::fake('local');
    $empresa = Company::factory()->create();
    simularArcGis([featureSurvey()], [
        ['parentObjectId' => 2, 'attachmentInfos' => [['id' => 10, 'name' => 'foto_fachada-1.jpg', 'keywords' => 'foto_fachada']]],
    ]);

    (new Survey123Sincronizador(clienteSurvey()))->sincronizar($empresa->id);

    Storage::disk('local')->assertExists(SurveyAdjunto::query()->firstOrFail()->ruta);
});

test('una fecha de edición con milisegundos no hace que el registro se vea cambiado en cada sincronización', function () {
    Storage::fake('s3');
    $empresa = Company::factory()->create();
    simularArcGis([featureSurvey(2, 1_763_600_000_123)]);

    $sincronizador = new Survey123Sincronizador(clienteSurvey());
    $sincronizador->sincronizar($empresa->id, conFotos: false);
    $segunda = $sincronizador->sincronizar($empresa->id, conFotos: false);

    expect($segunda)->toMatchArray(['actualizados' => 0, 'sin_cambios' => 1]);
});

test('sincronizar con la revisión automática encendida encola la revisión con IA de cada registro con fotos nuevas', function () {
    Storage::fake('s3');
    Queue::fake();
    $empresa = Company::factory()->create();
    AjusteRevisionIA::query()->create([
        'company_id' => $empresa->id, 'modelo' => 'gpt-4o', 'detalle_imagen' => 'high',
        'instrucciones' => 'Instrucciones de prueba para la revisión de las fotos de suspensión.', 'revision_automatica' => true,
    ]);
    $adjuntos = [['parentObjectId' => 2, 'attachmentInfos' => [
        ['id' => 10, 'globalId' => 'a-10', 'name' => 'foto_fachada.jpg', 'contentType' => 'image/jpeg', 'size' => 17, 'keywords' => 'foto_fachada'],
    ]]];
    simularArcGis([featureSurvey()], $adjuntos);

    (new Survey123Sincronizador(clienteSurvey()))->sincronizar($empresa->id);

    $registro = SurveyRegistro::query()->withoutGlobalScopes()->firstOrFail();
    Queue::assertPushed(RevisarFotosIAJob::class, fn ($job) => $job->registroId === $registro->id && $job->automatica === true);

    // Una segunda corrida sin fotos nuevas no vuelve a encolar nada.
    (new Survey123Sincronizador(clienteSurvey()))->sincronizar($empresa->id);
    Queue::assertPushed(RevisarFotosIAJob::class, 1);
});

test('sincronizar con la revisión automática apagada no encola nada', function () {
    Storage::fake('s3');
    Queue::fake();
    $empresa = Company::factory()->create();
    simularArcGis([featureSurvey()], [['parentObjectId' => 2, 'attachmentInfos' => [
        ['id' => 10, 'globalId' => 'a-10', 'name' => 'foto_fachada.jpg', 'contentType' => 'image/jpeg', 'size' => 17, 'keywords' => 'foto_fachada'],
    ]]]);

    (new Survey123Sincronizador(clienteSurvey()))->sincronizar($empresa->id);

    Queue::assertNothingPushed();
});

test('la fecha que llega de ArcGIS se guarda en hora de Colombia y se muestra igual que en el formulario', function () {
    // 16:23 en Colombia es 21:23 UTC: ArcGIS entrega el momento exacto en milisegundos.
    $feature = featureSurvey();
    $feature['attributes']['fecha'] = Carbon::parse('2026-11-20 21:23:00', 'UTC')->getTimestampMs();

    $datos = (new Survey123Mapeador(metadatosSurvey()))->mapear($feature);

    expect($datos['fecha_registro']->format('Y-m-d H:i'))->toBe('2026-11-20 16:23')
        ->and($datos['fecha_registro']->copy()->utc()->format('Y-m-d H:i'))->toBe('2026-11-20 21:23');

    $registro = SurveyRegistro::query()->withoutGlobalScopes()->create($datos + ['company_id' => Company::factory()->create()->id]);

    expect(DB::table('survey_registros')->where('id', $registro->id)->value('fecha_registro'))->toBe('2026-11-20 16:23:00');
});

test('un registro eliminado a propósito no vuelve con la siguiente sincronización', function () {
    Storage::fake('s3');
    $empresa = Company::factory()->create();
    simularArcGis([featureSurvey()], [['parentObjectId' => 2, 'attachmentInfos' => [
        ['id' => 10, 'name' => 'foto_fachada-1.jpg', 'keywords' => 'foto_fachada'],
    ]]]);

    (new Survey123Sincronizador(clienteSurvey()))->sincronizar($empresa->id);
    app(EliminadorDeRegistros::class)
        ->eliminar(SurveyRegistro::query()->withoutGlobalScopes()->get(), null);

    $resumen = (new Survey123Sincronizador(clienteSurvey()))->sincronizar($empresa->id);

    expect($resumen)->toMatchArray(['nuevos' => 0, 'fotos' => 0])
        ->and(SurveyRegistro::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(SurveyAdjunto::query()->count())->toBe(0);
});

test('si el técnico corrige en Survey123 después de pedir correcciones, la sincronización marca la corrección como recibida', function () {
    Storage::fake('s3');
    $empresa = Company::factory()->create();

    simularArcGis([featureSurvey(2, 1_763_600_000_000)]);
    (new Survey123Sincronizador(clienteSurvey()))->sincronizar($empresa->id, conFotos: false);
    $registro = SurveyRegistro::query()->withoutGlobalScopes()->firstOrFail();

    app(RegistradorDeDecision::class)->registrar(
        $registro, ConclusionAuditoria::AprobadaConCorrecciones, [['regla' => 'lectura', 'mensaje' => 'Revisar la lectura']], null, null,
    );

    // Sin cambios en el origen, no hay corrección recibida.
    (new Survey123Sincronizador(clienteSurvey()))->sincronizar($empresa->id, conFotos: false);
    expect($registro->fresh()->correccion_recibida_en)->toBeNull();

    $editado = featureSurvey(2, 1_763_700_000_000);
    $editado['attributes']['lectura'] = 7000.0;
    Http::swap(new Factory);
    simularArcGis([$editado]);
    (new Survey123Sincronizador(clienteSurvey()))->sincronizar($empresa->id, conFotos: false);

    expect($registro->fresh()->correccion_recibida_en)->not->toBeNull();
});

test('un cambio en el origen no marca corrección recibida si no se habían pedido correcciones ni cuando el registro es nuevo', function () {
    Storage::fake('s3');
    $empresa = Company::factory()->create();

    simularArcGis([featureSurvey(2, 1_763_600_000_000)]);
    (new Survey123Sincronizador(clienteSurvey()))->sincronizar($empresa->id, conFotos: false);
    expect(SurveyRegistro::query()->withoutGlobalScopes()->firstOrFail()->correccion_recibida_en)->toBeNull();

    $registro = SurveyRegistro::query()->withoutGlobalScopes()->firstOrFail();
    app(RegistradorDeDecision::class)->registrar($registro, ConclusionAuditoria::Aprobada, [], null, null);

    $editado = featureSurvey(2, 1_763_700_000_000);
    $editado['attributes']['lectura'] = 7000.0;
    Http::swap(new Factory);
    simularArcGis([$editado]);
    (new Survey123Sincronizador(clienteSurvey()))->sincronizar($empresa->id, conFotos: false);

    expect($registro->fresh()->correccion_recibida_en)->toBeNull();
});

test('al copiar una foto se guarda su huella visual, y si no es una imagen se guarda igual, sin huella', function () {
    Storage::fake('s3');
    $empresa = Company::factory()->create();
    $imagen = imagecreatetruecolor(200, 150);
    imagefill($imagen, 0, 0, imagecolorallocate($imagen, 30, 120, 200));
    imagefilledrectangle($imagen, 20, 20, 120, 90, imagecolorallocate($imagen, 240, 240, 240));
    ob_start();
    imagejpeg($imagen);
    $jpeg = (string) ob_get_clean();

    $adjuntos = [['parentObjectId' => 2, 'attachmentInfos' => [['id' => 10, 'name' => 'foto_fachada-1.jpg', 'keywords' => 'foto_fachada']]]];
    Http::fake([
        '*/sharing/rest/generateToken' => Http::response(['token' => 'tok-prueba']),
        SERVICIO => Http::response(metadatosSurvey()),
        SERVICIO.'/query' => Http::response(['features' => [featureSurvey()]]),
        SERVICIO.'/queryAttachments' => Http::response(['attachmentGroups' => $adjuntos]),
        SERVICIO.'/*/attachments/*' => Http::response($jpeg),
    ]);

    (new Survey123Sincronizador(clienteSurvey()))->sincronizar($empresa->id);

    expect(SurveyAdjunto::query()->firstOrFail()->huella)->toBe(HuellaDeFoto::calcular($jpeg))->not->toBeNull();

    // Algo que no es una imagen se copia igual; solo queda sin huella.
    Http::swap(new Factory);
    SurveyAdjunto::query()->delete();
    simularArcGis([featureSurvey()], $adjuntos);

    (new Survey123Sincronizador(clienteSurvey()))->sincronizar($empresa->id);

    expect(SurveyAdjunto::query()->count())->toBe(1)->and(SurveyAdjunto::query()->first()->huella)->toBeNull();
});

test('con el GIS habilitado, sincronizar pide el punto del contrato de cada registro, salvo que ya lo tenga', function () {
    Storage::fake('s3');
    Queue::fake();
    $conGis = Company::factory()->create(['gis_habilitado' => true]);
    $sinGis = Company::factory()->create(['gis_habilitado' => false]);
    simularArcGis([featureSurvey()]);

    (new Survey123Sincronizador(clienteSurvey()))->sincronizar($sinGis->id, conFotos: false);
    Queue::assertNotPushed(ConsultarUbicacionDelContratoJob::class);

    (new Survey123Sincronizador(clienteSurvey()))->sincronizar($conGis->id, conFotos: false);
    Queue::assertPushed(ConsultarUbicacionDelContratoJob::class, fn ($job) => $job->companyId === $conGis->id && $job->contrato === '296192');

    // Con el punto ya guardado y vigente no se vuelve a pedir.
    Queue::fake();
    UbicacionContrato::query()->create(['company_id' => $conGis->id, 'contrato' => '296192', 'encontrada' => true, 'latitud' => 10.37, 'longitud' => -75.47, 'consultada_en' => now()]);
    Http::swap(new Factory);
    simularArcGis([featureSurvey(2, 1_763_700_000_000)]);

    (new Survey123Sincronizador(clienteSurvey()))->sincronizar($conGis->id, conFotos: false);
    Queue::assertNotPushed(ConsultarUbicacionDelContratoJob::class);
});

test('sincronizar enlaza cada registro con su técnico del catálogo y le pone la contratista que tiene ese técnico', function () {
    Storage::fake('s3');
    $empresa = Company::factory()->create();
    $contratista = Contratista::factory()->create(['company_id' => $empresa->id, 'nombre' => 'CIC']);
    TecnicoSurvey::factory()->create(['company_id' => $empresa->id, 'nombre' => 'Luis Quiroga', 'contratista_id' => $contratista->id]);
    $nuevo = featureSurvey(3);
    $nuevo['attributes']['tecnico'] = 'Pedro Nuevo';
    simularArcGis([featureSurvey(), $nuevo]);

    (new Survey123Sincronizador(clienteSurvey()))->sincronizar($empresa->id, conFotos: false);

    $registros = SurveyRegistro::query()->withoutGlobalScopes()->with('tecnicoSurvey')->get()->keyBy('tecnico');

    expect(TecnicoSurvey::query()->withoutGlobalScopes()->count())->toBe(2)
        ->and($registros['Luis Quiroga']->contratista_id)->toBe($contratista->id)
        ->and($registros['Pedro Nuevo']->tecnicoSurvey->nombre)->toBe('Pedro Nuevo')
        ->and($registros['Pedro Nuevo']->contratista_id)->toBeNull();
});
