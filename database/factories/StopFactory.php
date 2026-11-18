<?php

namespace Database\Factories;

use App\Models\Stop;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Stop>
 */
class StopFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Rotterdam Centraal',
            'normalized_name' => 'rotterdam centraal',
            'country_code' => 'NL',
            'latitude' => 51.9248,
            'longitude' => 4.468769,
        ];
    }
}
