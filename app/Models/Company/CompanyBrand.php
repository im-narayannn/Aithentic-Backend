<?php

namespace App\Models\Company;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class CompanyBrand extends Model
{
    protected $fillable = ['CompanyId', 'CompanyRoleId', 'BrandId', 'CompanyBrandStatus'];
    protected $table = 'CompanyBrand';
    protected $primaryKey = 'CompanyBrandId';
    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';

    protected $hidden = [
        'CreatedAt',
        'UpdatedAt'
    ];
}
