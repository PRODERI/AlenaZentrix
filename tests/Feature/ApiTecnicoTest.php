<?php

use App\Enums\EstadoOrden;
use App\Enums\TipoServicio;
use App\Models\Convencion;
use App\Models\OrdenJob;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withHeader('X-App-Version', '1.1.0');
});

// ── Helpers ──────────────────────────────────────────────────────────────────

function tecnicoConToken(): array
{
    $user = User::factory()->create();
    $token = $user->createToken('test')->plainTextToken;

    return [$user, $token];
}

function ordenAsignada(User $user, array $overrides = []): OrdenJob
{
    return OrdenJob::factory()->create(array_merge([
        'company_id' => $user->company_id,
        'personals_id' => $user->personals_id,
        'tipo_servicio' => TipoServicio::Investigacion->value,
        'estado' => EstadoOrden::Asignada->value,
    ], $overrides));
}

// ── Login ─────────────────────────────────────────────────────────────────────

test('POST /api/auth/login devuelve token con credenciales válidas', function () {
    $user = User::factory()->create(['password' => bcrypt('password')]);

    $response = $this->postJson('/api/auth/login', [
        'email' => $user->email,
        'password' => 'password',
    ]);

    $response->assertOk()
        ->assertJsonStructure(['token', 'user' => ['id', 'email', 'nombre', 'personals_id']]);
});

test('POST /api/auth/login rechaza credenciales incorrectas', function () {
    $user = User::factory()->create(['password' => bcrypt('password')]);

    $this->postJson('/api/auth/login', [
        'email' => $user->email,
        'password' => 'wrong',
    ])->assertStatus(401);
});

test('POST /api/auth/login rechaza usuario desactivado', function () {
    $user = User::factory()->create(['password' => bcrypt('password'), 'estado' => false]);

    $this->postJson('/api/auth/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertStatus(403);
});

test('DELETE /api/auth/logout revoca el token', function () {
    [$user, $token] = tecnicoConToken();

    expect($user->tokens()->count())->toBe(1);

    $this->withToken($token)->deleteJson('/api/auth/logout')->assertOk();

    expect($user->tokens()->count())->toBe(0);
});

// ── Mis órdenes ───────────────────────────────────────────────────────────────

test('GET /api/tecnico/mis-ordenes requiere autenticación', function () {
    $this->getJson('/api/tecnico/mis-ordenes')->assertStatus(401);
});

test('GET /api/tecnico/mis-ordenes devuelve solo las órdenes del técnico', function () {
    [$user, $token] = tecnicoConToken();

    $mia = ordenAsignada($user);

    // Orden de otro técnico (misma empresa)
    $otro = User::factory()->create(['company_id' => $user->company_id]);
    ordenAsignada($otro);

    $response = $this->withToken($token)->getJson('/api/tecnico/mis-ordenes');

    $response->assertOk();
    $ids = collect($response->json('data'))->pluck('id')->all();
    expect($ids)->toContain($mia->id);
    expect(count($ids))->toBe(1);
});

test('GET /api/tecnico/mis-ordenes incluye acciones disponibles', function () {
    [$user, $token] = tecnicoConToken();
    ordenAsignada($user);

    $response = $this->withToken($token)->getJson('/api/tecnico/mis-ordenes');

    $response->assertOk()
        ->assertJsonStructure(['data' => [['acciones' => ['puede_iniciar', 'puede_reportar', 'puede_editar_reporte']]]]);
});

// ── Ver orden ─────────────────────────────────────────────────────────────────

test('GET /api/tecnico/ordenes/{orden} devuelve el detalle de la orden', function () {
    [$user, $token] = tecnicoConToken();
    $orden = ordenAsignada($user);

    $this->withToken($token)
        ->getJson("/api/tecnico/ordenes/{$orden->id}")
        ->assertOk()
        ->assertJsonPath('data.numero_orden', $orden->numero_orden);
});

// ── Iniciar ───────────────────────────────────────────────────────────────────

test('POST /api/tecnico/ordenes/{orden}/iniciar cambia estado a EnProgreso', function () {
    [$user, $token] = tecnicoConToken();
    $orden = ordenAsignada($user);

    $this->withToken($token)
        ->postJson("/api/tecnico/ordenes/{$orden->id}/iniciar")
        ->assertOk()
        ->assertJsonPath('orden.estado.value', EstadoOrden::EnProgreso->value);

    expect($orden->fresh()->estado)->toBe(EstadoOrden::EnProgreso);
});

test('POST /api/tecnico/ordenes/{orden}/iniciar es idempotente en EnProgreso y falla en EnRevision', function () {
    [$user, $token] = tecnicoConToken();
    $ordenEnProgreso = ordenAsignada($user, ['estado' => EstadoOrden::EnProgreso->value]);

    $this->withToken($token)
        ->postJson("/api/tecnico/ordenes/{$ordenEnProgreso->id}/iniciar")
        ->assertOk();

    $ordenEnRevision = ordenAsignada($user, ['estado' => EstadoOrden::EnRevision->value]);

    $this->withToken($token)
        ->postJson("/api/tecnico/ordenes/{$ordenEnRevision->id}/iniciar")
        ->assertStatus(422);
});

// ── Cerrar vigilancia ─────────────────────────────────────────────────────────

test('POST cerrar-vigilancia cambia estado a EnRevision', function () {
    [$user, $token] = tecnicoConToken();
    $orden = ordenAsignada($user, [
        'tipo_servicio' => TipoServicio::Vigilancia->value,
        'estado' => EstadoOrden::EnProgreso->value,
    ]);

    $this->withToken($token)
        ->postJson("/api/tecnico/ordenes/{$orden->id}/cerrar-vigilancia")
        ->assertOk()
        ->assertJsonPath('orden.estado.value', EstadoOrden::EnRevision->value);
});

test('POST cerrar-vigilancia falla si no es Vigilancia', function () {
    [$user, $token] = tecnicoConToken();
    $orden = ordenAsignada($user, ['estado' => EstadoOrden::EnProgreso->value]);

    $this->withToken($token)
        ->postJson("/api/tecnico/ordenes/{$orden->id}/cerrar-vigilancia")
        ->assertStatus(422);
});

// ── Reportes: campo sincronizado / idempotencia ────────────────────────────────

test('POST reporte marca la orden como sincronizada y la API lo expone', function () {
    [$user, $token] = tecnicoConToken();
    $orden = ordenAsignada($user, ['estado' => EstadoOrden::EnProgreso->value]);
    $convencion = Convencion::create(['nombre' => 'Convención de prueba', 'company_id' => $user->company_id]);

    $payload = ['convencion_id' => $convencion->id, 'tipo_investigado' => 'persona'];

    $this->withToken($token)
        ->postJson("/api/tecnico/ordenes/{$orden->id}/reporte", $payload)
        ->assertCreated();

    expect($orden->fresh()->sincronizado)->toBeTrue();

    $this->withToken($token)
        ->getJson("/api/tecnico/ordenes/{$orden->id}")
        ->assertJsonPath('data.sincronizado', true);
});

test('POST reporte reenviado en una orden ya sincronizada no duplica el reporte', function () {
    [$user, $token] = tecnicoConToken();
    $orden = ordenAsignada($user, ['estado' => EstadoOrden::EnProgreso->value]);
    $convencion = Convencion::create(['nombre' => 'Convención de prueba', 'company_id' => $user->company_id]);

    $payload = ['convencion_id' => $convencion->id, 'tipo_investigado' => 'persona'];

    $this->withToken($token)->postJson("/api/tecnico/ordenes/{$orden->id}/reporte", $payload)->assertCreated();

    expect($orden->fresh()->reportes()->count())->toBe(1);

    $this->withToken($token)
        ->postJson("/api/tecnico/ordenes/{$orden->id}/reporte", $payload)
        ->assertOk()
        ->assertJsonPath('message', 'Este reporte ya fue sincronizado previamente.');

    expect($orden->fresh()->reportes()->count())->toBe(1);
});

// ── Reportes: Auditoría de Campo ───────────────────────────────────────────────

test('POST reporte auditoria campo medidores digitales guarda los campos del subtipo', function () {
    [$user, $token] = tecnicoConToken();
    $orden = ordenAsignada($user, [
        'tipo_servicio' => TipoServicio::AuditoriaCampo->value,
        'tipo_auditoria_campo' => 'visita_calidad_medidores_digitales',
        'estado' => EstadoOrden::EnProgreso->value,
    ]);

    $payload = [
        'nombre_atiende' => 'María García',
        'celular_atiende' => '3001234567',
        'fecha_hora_atencion' => now()->toDateTimeString(),
        'tecnico_atendio_medidor' => 'Juan Pérez',
        'numero_medidor_instalado' => 'MD-123456',
        'resultado_medidor' => 'conforme',
        'informo_gratuidad_medidor' => true,
        'solicito_dinero_medidor' => false,
        'gestion_conforme_medidor' => true,
        'requiere_seguimiento_medidor' => false,
        'hallazgos_medidor' => 'Sin novedades',
        'autoriza' => true,
        'cedula_usuario' => '12345678',
        'cedula_auditor' => '87654321',
    ];

    $response = $this->withToken($token)
        ->postJson("/api/tecnico/ordenes/{$orden->id}/reporte", $payload)
        ->assertCreated();

    $reporte = $orden->fresh()->reportes()->latest()->first();

    expect($reporte->datos_servicio['numero_medidor_instalado'])->toBe('MD-123456')
        ->and($reporte->datos_servicio['resultado_medidor'])->toBe('conforme')
        ->and($reporte->datos_servicio['tecnico_atendio_medidor'])->toBe('Juan Pérez')
        ->and($reporte->datos_servicio['nombre_atiende'])->toBe('María García');
});

test('POST reporte auditoria campo medidores digitales sin numero de medidor falla la validación', function () {
    [$user, $token] = tecnicoConToken();
    $orden = ordenAsignada($user, [
        'tipo_servicio' => TipoServicio::AuditoriaCampo->value,
        'tipo_auditoria_campo' => 'visita_calidad_medidores_digitales',
        'estado' => EstadoOrden::EnProgreso->value,
    ]);

    $payload = [
        'nombre_atiende' => 'María García',
        'fecha_hora_atencion' => now()->toDateTimeString(),
        'tecnico_atendio_medidor' => 'Juan Pérez',
        'resultado_medidor' => 'conforme',
        'autoriza' => true,
        'cedula_usuario' => '12345678',
        'cedula_auditor' => '87654321',
    ];

    $this->withToken($token)
        ->postJson("/api/tecnico/ordenes/{$orden->id}/reporte", $payload)
        ->assertStatus(422)
        ->assertJsonValidationErrors(['numero_medidor_instalado']);
});

test('POST reporte auditoria campo emergencia sigue exigiendo recibio_visita', function () {
    [$user, $token] = tecnicoConToken();
    $orden = ordenAsignada($user, [
        'tipo_servicio' => TipoServicio::AuditoriaCampo->value,
        'tipo_auditoria_campo' => 'visita_calidad_emergencia',
        'estado' => EstadoOrden::EnProgreso->value,
    ]);

    $payload = [
        'nombre_atiende' => 'María García',
        'fecha_hora_atencion' => now()->toDateTimeString(),
        'autoriza' => true,
        'cedula_usuario' => '12345678',
        'cedula_auditor' => '87654321',
    ];

    $this->withToken($token)
        ->postJson("/api/tecnico/ordenes/{$orden->id}/reporte", $payload)
        ->assertStatus(422)
        ->assertJsonValidationErrors(['recibio_visita', 'se_realizo_revision']);
});

test('POST reporte Vigilancia reenviado con el mismo turno no duplica el reporte', function () {
    [$user, $token] = tecnicoConToken();
    $orden = ordenAsignada($user, [
        'tipo_servicio' => TipoServicio::Vigilancia->value,
        'personals_id' => $user->personals_id,
        'estado' => EstadoOrden::EnProgreso->value,
    ]);

    $payload = [
        'fecha_turno' => now()->toDateString(),
        'hora_inicio' => '08:00',
        'hora_fin' => '16:00',
    ];

    $this->withToken($token)->postJson("/api/tecnico/ordenes/{$orden->id}/reporte", $payload)->assertCreated();

    expect($orden->fresh()->reportes()->count())->toBe(1);

    $this->withToken($token)
        ->postJson("/api/tecnico/ordenes/{$orden->id}/reporte", $payload)
        ->assertOk()
        ->assertJsonPath('message', 'Este turno ya fue sincronizado previamente.');

    expect($orden->fresh()->reportes()->count())->toBe(1);
});

// ── Vigilancia solo para el técnico asignado ─────────────────────────────────

test('la API solo entrega y deja reportar las vigilancias asignadas al técnico', function () {
    [$user, $token] = tecnicoConToken();
    [$otro] = tecnicoConToken();

    $propia = ordenAsignada($user, [
        'tipo_servicio' => TipoServicio::Vigilancia->value,
        'estado' => EstadoOrden::EnProgreso->value,
    ]);
    $ajena = ordenAsignada($otro, [
        'company_id' => $user->company_id,
        'tipo_servicio' => TipoServicio::Vigilancia->value,
        'estado' => EstadoOrden::EnProgreso->value,
    ]);

    $ids = collect($this->withToken($token)->getJson('/api/tecnico/mis-ordenes')->assertOk()->json('data'))->pluck('id');

    expect($ids)->toContain($propia->id)->not->toContain($ajena->id);

    $this->withToken($token)->getJson("/api/tecnico/ordenes/{$ajena->id}")->assertForbidden();
    $this->withToken($token)->postJson("/api/tecnico/ordenes/{$ajena->id}/cerrar-vigilancia")->assertForbidden();
    $this->withToken($token)
        ->postJson("/api/tecnico/ordenes/{$ajena->id}/reporte", [
            'fecha_turno' => now()->toDateString(),
            'hora_inicio' => '08:00',
            'hora_fin' => '16:00',
        ])
        ->assertForbidden();

    expect($ajena->fresh()->reportes()->count())->toBe(0);
});
