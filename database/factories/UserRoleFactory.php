<?php

namespace Database\Factories;

use App\Models\User\UserRole;
use Illuminate\Support\Str;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\AppModelsUserUserRole>
 */
class UserRoleFactory extends Factory
{protected $model = UserRole::class;

    public function definition(): array
    {
        return [
            'ClientRoleId' => $this->faker->optional()->randomNumber(), // Assuming nullable and optional ClientRoleId
            'UserRoleName' => $this->faker->unique()->jobTitle,
            'UserRoleDesc' => $this->faker->optional()->sentence(), // Nullable description
            'UserRoleStatus' => 'Active', // Default value
            'UpdatedBy' => $this->faker->optional()->randomNumber(), // Assuming nullable and optional
            'CreatedBy' => $this->faker->optional()->randomNumber(), // Assuming nullable and optional
            'CreatedAt' => now(), // Setting current timestamp for CreatedAt
            'UpdatedAt' => now(), // Setting current timestamp for UpdatedAt
        ];
    }

    public function smartCreator(): static
    {
        return $this->state([
            'UserRoleName' => UserRole::SMARTCREATOR,
        ]);
    }
}
