<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Department extends Model
{

    use HasFactory;
    /**
     * @var string
     */
    protected $table = 'Department';

    /**
     * @var string
     */
    protected $primaryKey = 'DepartmentId';

    /**
     * @var string[]
     */
    protected $fillable = ['DepartmentName', 'ClientId', 'LanguageId', 'DepartmentStatus', 'DeletedAt'];

    /**
     * string
     */
    const CREATED_AT = 'CreatedAt';

    /**
     * string
     */
    const UPDATED_AT = 'UpdatedAt';

    /**
     * string
     */
    const DELETED_AT = 'DeletedAt';

    /**
     * int
     */
    const ACTIVE = 1;

    /**
     * int
     */
    const PAGE_COUNT_10 = 10;

    /**
     * @var string[]
     */
    protected $hidden = [
        'CreatedAt',
        'UpdatedAt',
        'DeletedAt'
    ];

    // Define the relationship for parent departments
    public function parentDepartments() {
        return $this->hasMany(DepartmentHierarchy::class, 'DepartmentChildId', 'DepartmentId')
                    ->where('Status', 'Active')
                    ->whereNotNull('DepartmentParentId');
    }

    // Define the relationship for child departments
    public function childDepartments() {
        return $this->hasMany(DepartmentHierarchy::class, 'DepartmentParentId', 'DepartmentId')
                    ->where('Status', 'Active')
                    ->whereNotNull('DepartmentChildId');
    }
}
