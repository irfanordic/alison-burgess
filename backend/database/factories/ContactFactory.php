<?php

namespace Database\Factories;

use App\Models\Contact;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Contact>
 */
class ContactFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => Contact::TYPE_PERSON,
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->numerify('617-555-####'),
            'city' => 'Boston',
            'state' => 'MA',
        ];
    }

    public function organization(?string $name = null): static
    {
        return $this->state(fn () => [
            'type' => Contact::TYPE_ORGANIZATION,
            'first_name' => null,
            'last_name' => null,
            'organization_name' => $name ?? fake()->company(),
        ]);
    }

    public function archived(): static
    {
        return $this->state(fn () => ['archived_at' => now()]);
    }
}
