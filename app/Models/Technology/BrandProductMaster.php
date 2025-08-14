<?php

namespace App\Models\Technology;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class BrandProductMaster extends Model
{

    public $timestamps = false;
    protected $table = 'BrandProductMaster';
    protected $primaryKey = 'BrandProductId';

    const ACTIVE = 'Active';
    const INACTIVE = 'Inactive';
    const DELETED = 'Deleted';

    protected $fillable = [
        'BrandProductId',
        'BrandId',
        'ProductId',
        'ClientId',
        'TechGroupId',
        'TechTypesId',
        'ProductDescription',
        'ProductFeatures',
        'ProductStatus',
        'CreatedBy',
        'UpdatedBy'
    ];
}
