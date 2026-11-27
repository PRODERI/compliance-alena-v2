<?php

namespace Database\Factories;

use App\Models\MeetingAssistant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MeetingAssistant>
 */
class MeetingAssistantFactory extends Factory
{
    public function definition(): array
    {
        return [
            'fullname' => fake()->name(),
            'position' => fake()->jobTitle(),
            'email' => fake()->unique()->safeEmail(),
        ];
    }
}
