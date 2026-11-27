<?php

namespace Database\Factories;

use App\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Company>
 */
class CompanyFactory extends Factory
{
    public function definition(): array
    {
        return [
            'identification_type' => 'nit',
            'nit' => (string) fake()->unique()->numberBetween(800000000, 999999999),
            'name' => fake()->company(),
            'email' => fake()->companyEmail(),
            'phone' => fake()->numerify('3#########'),
            'city' => fake()->city(),
            'is_active' => true,
        ];
    }
}
