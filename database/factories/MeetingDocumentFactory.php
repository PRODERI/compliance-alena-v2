<?php

namespace Database\Factories;

use App\Enums\MeetingModality;
use App\Enums\MeetingSignatureStatus;
use App\Models\Company;
use App\Models\MeetingDocument;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<MeetingDocument>
 */
class MeetingDocumentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => Str::upper(Str::random(8)),
            'name' => fake()->sentence(4),
            'date' => fake()->date(),
            'date_start' => '09:00:00',
            'date_end' => '10:00:00',
            'modality' => MeetingModality::Virtual,
            'objective' => fake()->paragraph(),
            'company_id' => Company::factory(),
            'user_id' => User::factory(),
            'signature_status' => MeetingSignatureStatus::NoneSigned,
        ];
    }
}
