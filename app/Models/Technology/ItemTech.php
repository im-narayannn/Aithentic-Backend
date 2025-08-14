<?php

namespace App\Models\Technology;

use Illuminate\Database\Eloquent\Model;

class ItemTech extends Model
{
    protected $table = 'ItemTech';
    protected $primaryKey = 'ItemTechId';
    protected $fillable = [
        'ClientId',
        'BrandProductId',
        'BrandId',
        'TechTypesId',
        'TechGroupId',
        'AssetId',
        'PurchaseOrderNo',
        'PurchaseDt',
        'WarrantyEndDt',
        'LifeCycleStatusId',
        'StatusChangeDt',
        'AddressBookId',
        'DepartmentId',
        'ItemAssignedId',
        'SupplierId',
        'SupportPartnerId',
        'CostCenter',
        'Comment',
        'CreatedBy',
        'UpdatedBy'
    ];

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const PAGE_COUNT_10 = 10;
    const DISPOSED = 5;
    const NOT_REQUIRED=9;
    const DELETED = 'Deleted';
    const REMOVED = 'Removed';
    const INACTIVE = 'Inactive';
    const ACTIVE = 'Active';
    const DISPOSEDNAME = 'Disposed';
    const CANCELLEDNAME = 'Cancelled';
    const NOTREQUIRED = 'Not Required';
    const HARDWARE = 1;
    const LICENSE = 2;
    const VM = 5;
    const SUBSCRIPTION = 3;
    const MAINTENANCE = 4;
    const CERTIFICATE = 7;
    const CANCELLED = 10;
    const FREEWARE = 6;

}
