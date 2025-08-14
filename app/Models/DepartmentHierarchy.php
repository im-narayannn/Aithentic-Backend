<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DepartmentHierarchy extends Model {

    use HasFactory;
    /**
     * @var string
     */
    protected $table = 'DepartmentHierarchy';

    /**
     * @var string
     */
    protected $primaryKey = 'DepartmentHierarchyId';

    /**
     * @var string[]
     */
    protected $fillable = ['DepartmentParentId', 'DepartmentChildId', 'ClientId', 'Status', 'CreatedBy', 'UpdatedBy', 'DeletedAt', 'DeletedBy'];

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
}
