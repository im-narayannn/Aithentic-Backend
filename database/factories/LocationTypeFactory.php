<?php

namespace Database\Factories;

use App\Models\LocationType;
use Illuminate\Database\Eloquent\Factories\Factory;

class LocationTypeFactory extends Factory
{
    protected $model = LocationType::class;

    public function definition()
    {
        return [
            'LocationTypeName' => $this->faker->word,
            'LocationTypeStatus' => LocationType::ACTIVE,
            'CreatedAt' => now(),
            'UpdatedAt' => now(),
        ];
    }
}
