<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class ClientDeptLink extends Model
{
    use SoftDeletes , HasFactory;

    /**
     * @var string
     */
    protected $table = 'ClientDeptLink';

    /**
     * @var string
     */
    protected $primaryKey = 'ClientDeptLinkId';

    /**
     * @var string[]
     */
    protected $fillable = ['ClientId','LanguageId','DepartmentId','DeletedAt'];

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const DELETED_AT = 'DeletedAt';

    /**
     * @var string[]
     */
    protected $hidden = [
        'CreatedAt',
        'UpdatedAt',
        'DeletedAt'
    ];

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasOne
     */
    public function clientDepartment()
    {
        return $this->hasOne('App\Models\Department','DepartmentId','DepartmentId');
    }
}
