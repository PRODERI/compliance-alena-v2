<?php

namespace Database\Factories;

use App\Models\ClientDataView;
use App\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClientDataView>
 */
class ClientDataViewFactory extends Factory
{
    public function definition(): array
    {
        return [
            'view_name' => 'view_service_'.fake()->unique()->lexify('??????'),
            'company_id' => Company::factory(),
            'is_active' => true,
        ];
    }
}
