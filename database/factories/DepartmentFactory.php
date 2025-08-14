<?php

namespace Database\Factories;

use App\Models\Department;
use Illuminate\Database\Eloquent\Factories\Factory;
use App\Models\ClientDeptLink;
use App\Models\DepartmentHierarchy;

class DepartmentFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var string
     */
    protected $model = Department::class;

    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        return [
            'DepartmentName' => $this->faker->unique()->word,
            'ClientId' => 1,
            'DepartmentStatus' => Department::ACTIVE,
        ];
    }

    /**
     * Set a specific ClientId for the department.
     *
     * @param int $clientId
     * @return static
     */
    public function withClientId(int $clientId): static
    {
        return $this->state(fn () => ['ClientId' => $clientId]);
    }

    /**
     * Set a custom department name.
     *
     * @param string $departmentName
     * @return static
     */
    public function withCustomDepartmentName(string $departmentName): static
    {
        return $this->state(fn () => ['DepartmentName' => $departmentName]);
    }

    /**
     * Create a department with a linked ClientDeptLink.
     *
     * @return static
     */
    public function withClientDepartment($deleted = null, $costcenter = null): static
    {
        return $this->afterCreating(function (Department $department) use ($deleted, $costcenter) {
            ClientDeptLink::factory()->create([
                'DepartmentId' => $department->DepartmentId,
                'ClientId' => $department->ClientId,
                'CostCenter' => $costcenter,
                'DeletedAt' => $deleted
            ]);
        });
    }

    public function withDepartmentHierarchy($userId): static
    {
        return $this->afterCreating(function (Department $department) use ($userId) {
            DepartmentHierarchy::factory()->create([
                'DepartmentParentId' => null,
                'DepartmentChildId' => $department->DepartmentId,
                'ClientId' => $department->ClientId,
                'CreatedBy' => $userId,
                'UpdatedBy' => $userId,
            ]);
        });
    }
}
