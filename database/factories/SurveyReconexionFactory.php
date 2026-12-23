<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\SurveyReconexion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SurveyReconexion>
 */
class SurveyReconexionFactory extends Factory
{
    protected $model = SurveyReconexion::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'global_id' => fake()->uuid(),
            'contrato' => fake()->numerify('######'),
            'fecha_registro' => '2026-11-12 09:00:00',
            'ejecutada' => true,
        ];
    }
}
