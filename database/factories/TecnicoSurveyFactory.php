<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\TecnicoSurvey;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TecnicoSurvey>
 */
class TecnicoSurveyFactory extends Factory
{
    protected $model = TecnicoSurvey::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'nombre' => fake()->unique()->name(),
            'contratista_id' => null,
        ];
    }
}
