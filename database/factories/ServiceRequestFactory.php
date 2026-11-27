<?php

namespace Database\Factories;

use App\Enums\DocumentType;
use App\Enums\PersonType;
use App\Enums\ServiceRequestStatus;
use App\Enums\ServiceType;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ServiceRequest>
 */
class ServiceRequestFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'code' => Str::upper(Str::random(10)),
            'type_service' => ServiceType::DueDiligence,
            'name_of_the_evaluated' => fake()->name(),
            'identification_number' => (string) fake()->numberBetween(10000000, 1999999999),
            'type_document' => DocumentType::CedulaCiudadania,
            'person_type' => PersonType::Natural,
            'counterparty' => 'Proveedor',
            'city' => fake()->city(),
            'status' => ServiceRequestStatus::Pending,
        ];
    }

    public function status(ServiceRequestStatus $status): static
    {
        return $this->state(fn (array $attributes) => ['status' => $status]);
    }
}
