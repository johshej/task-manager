<?php

namespace Database\Factories;

use App\Enums\EpicStatus;
use App\Models\Epic;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Epic>
 */
class EpicFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'name' => fake()->words(3, true),
            'description' => fake()->optional()->sentence(),
            'status' => fake()->randomElement(EpicStatus::cases()),
        ];
    }

    /** The epic belongs to the user's active team, so that the user can see it. */
    public function forUser(User $user): static
    {
        return $this->afterCreating(fn (Epic $epic) => $epic->teams()->syncWithoutDetaching([$user->currentTeam->getKey()]));
    }

    public function active(): static
    {
        return $this->state(['status' => EpicStatus::Active]);
    }
}
