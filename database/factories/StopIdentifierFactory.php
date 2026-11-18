<?php

namespace Database\Factories;

use App\Models\Stop;
use App\Models\StopIdentifier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StopIdentifier>
 */
class StopIdentifierFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'stop_id' => Stop::factory(),
            'source' => 'transitous',
            'external_id' => 'test_'.fake()->uuid(),
            'name' => 'Rotterdam Centraal',
            'latitude' => 51.9248,
            'longitude' => 4.468769,
        ];
    }
}
