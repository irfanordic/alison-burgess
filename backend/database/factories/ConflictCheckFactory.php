<?php

namespace Database\Factories;

use App\Models\ConflictCheck;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ConflictCheck>
 */
class ConflictCheckFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->name();

        return [
            'subject' => 'New matter for '.$name,
            'parties' => [['name' => $name, 'email' => null]],
            'results' => [['party' => ['name' => $name, 'email' => null], 'hits' => []]],
            'hit_count' => 0,
        ];
    }
}
