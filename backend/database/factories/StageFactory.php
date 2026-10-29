<?php

namespace Database\Factories;

use App\Enums\PracticeArea;
use App\Models\Stage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Stage>
 */
class StageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'practice_area' => PracticeArea::Other,
            'name' => fake()->unique()->word(),
            'position' => 99,
        ];
    }
}
