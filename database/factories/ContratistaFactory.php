<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\Contratista;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Contratista>
 */
class ContratistaFactory extends Factory
{
    protected $model = Contratista::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'nombre' => fake()->unique()->company(),
            'activo' => true,
        ];
    }
}
