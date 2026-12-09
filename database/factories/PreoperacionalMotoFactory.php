<?php

namespace Database\Factories;

use App\Models\PreoperacionalMoto;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PreoperacionalMoto>
 */
class PreoperacionalMotoFactory extends Factory
{
    /** Firma mínima válida: PNG de 1×1 en base64. */
    public const FIRMA = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    /**
     * Inicio de jornada de hoy, con todos los puntos en Cumple.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'company_id' => fn (array $atributos): ?string => User::withoutGlobalScopes()->find($atributos['user_id'])?->company_id,
            'tipo' => PreoperacionalMoto::INICIO,
            'nombre_completo' => fake()->name(),
            'cedula' => fake()->numerify('##########'),
            'cargo_empresa' => 'Técnico / '.fake()->company(),
            'fecha' => PreoperacionalMoto::hoy()->toDateString(),
            'placa' => strtoupper(fake()->bothify('???##?')),
            'hora' => now(PreoperacionalMoto::ZONA_HORARIA)->format('H:i:s'),
            'latitud' => fake()->latitude(10.3, 10.5),
            'longitud' => fake()->longitude(-75.6, -75.4),
            'kilometraje' => fake()->numberBetween(1000, 90000),
            'revision' => PreoperacionalMoto::normalizarRevision($this->todoCumple()),
            'con_novedades' => false,
            'observaciones' => null,
            'fotos' => [],
            'firma' => self::FIRMA,
        ];
    }

    /** Inicio con algún punto en No cumple. */
    public function conNoCumple(): static
    {
        return $this->state(function (): array {
            $respuestas = $this->todoCumple();
            $respuestas['frenos']['freno_delantero'] = false;
            $respuestas['epp']['casco'] = false;

            return [
                'revision' => PreoperacionalMoto::normalizarRevision($respuestas),
                'con_novedades' => true,
                'observaciones' => 'Freno delantero flojo y casco sin visor.',
            ];
        });
    }

    /** Enviado sin coordenadas (el celular no dio la ubicación). */
    public function sinUbicacion(): static
    {
        return $this->state(['latitud' => null, 'longitud' => null]);
    }

    /** Cierre ligado a un inicio: toma usuario, empresa y placa del inicio. */
    public function cierreDe(PreoperacionalMoto $inicio, int $kilometrosRecorridos = 50): static
    {
        return $this->state([
            'user_id' => $inicio->user_id,
            'company_id' => $inicio->company_id,
            'inicio_id' => $inicio->id,
            'tipo' => PreoperacionalMoto::CIERRE,
            'nombre_completo' => $inicio->nombre_completo,
            'cedula' => $inicio->cedula,
            'cargo_empresa' => $inicio->cargo_empresa,
            'placa' => $inicio->placa,
            'kilometraje' => $inicio->kilometraje + $kilometrosRecorridos,
            'km_recorridos' => $kilometrosRecorridos,
            'revision' => null,
            'con_novedades' => false,
        ]);
    }

    /** @return array<string, array<string, bool>> */
    private function todoCumple(): array
    {
        return collect(PreoperacionalMoto::REVISION)
            ->map(fn (array $grupo): array => array_fill_keys(array_keys($grupo['puntos']), true))
            ->all();
    }
}
