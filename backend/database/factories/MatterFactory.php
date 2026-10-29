<?php

namespace Database\Factories;

use App\Enums\PayerType;
use App\Enums\PracticeArea;
use App\Models\Matter;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Matter>
 */
class MatterFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => 'Estate plan — '.fake()->lastName(),
            'practice_area' => PracticeArea::EstatePlanning,
            'payer_type' => PayerType::PrivateFlatFee,
            'opened_on' => now()->format('Y-m-d'),
        ];
    }
}
