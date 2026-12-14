<?php

namespace Database\Factories;

use App\Enums\FeatureStatus;
use App\Models\Epic;
use App\Models\Feature;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Feature>
 */
class FeatureFactory extends Factory
{
    /** The feature's epic belongs to the user's active team, so that the user can see it. */
    public function forUser(User $user): static
    {
        return $this->for(Epic::factory()->forUser($user));
    }

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'epic_id' => Epic::factory(),
            'name' => fake()->words(3, true),
            'description' => fake()->optional()->sentence(),
            'status' => fake()->randomElement(FeatureStatus::cases()),
            'order_index' => fake()->numberBetween(0, 100),
        ];
    }
}
