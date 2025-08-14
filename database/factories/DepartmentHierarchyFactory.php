<?php

namespace Database\Factories;

use App\Models\DepartmentHierarchy;
use Illuminate\Database\Eloquent\Factories\Factory;

class DepartmentHierarchyFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var string
     */
    protected $model = DepartmentHierarchy::class;

    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        return [
            'DepartmentParentId' => null,
            'DepartmentChildId' => null,
            'ClientId' => 1,
            'Status' => DepartmentHierarchy::ACTIVE,
            'CreatedAt' => now(),
            'UpdatedAt' => now(),
            'CreatedBy' => 1,
            'UpdatedBy' => 1,
        ];
    }

    public function withDepartmentChildId(int $departmentId): static
    {
        return $this->state(fn () => ['DepartmentChildId' => $departmentId]);
    }

    public function withUserId(int $userId): static
    {
        return $this->state(fn () => ['CreatedBy' => $userId, 'UpdatedBy' => $userId]);
    }
}
