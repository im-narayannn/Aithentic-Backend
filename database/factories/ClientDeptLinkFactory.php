<?php

namespace Database\Factories;

use App\Models\ClientDeptLink;
use Illuminate\Database\Eloquent\Factories\Factory;

class ClientDeptLinkFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var string
     */
    protected $model = ClientDeptLink::class;

    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        return [
            'DepartmentId' => null,
            'ClientId' => 1,
            'CostCenter' => $this->faker->unique()->word,
            'DeletedAt' => null,
        ];
    }

    /**
     * Assign a specific department ID.
     *
     * @param int $departmentId
     * @return static
     */
    public function withDepartmentId(int $departmentId): static
    {
        return $this->state(fn () => ['DepartmentId' => $departmentId]);
    }

    /**
     * Assign a specific client ID.
     *
     * @param int $clientId
     * @return static
     */
    public function withClientId(int $clientId): static
    {
        return $this->state(fn () => ['ClientId' => $clientId]);
    }
}
