<?php

namespace App\Models\Company;
use Illuminate\Database\Eloquent\Factories\HasFactory;

use Illuminate\Database\Eloquent\Model;

class Company extends Model
{
    use HasFactory;
    protected $table = 'Company';
    protected $fillable = ['CompanyName', 'AddressId', 'ClientId', 'CompanyStatus'];
    protected $primaryKey = 'CompanyId';
    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const ACTIVE = 'Active';
    const INVITED = 'Invited';
    const INACTIVE = 'Inactive';
    const DELETED = 'Deleted';
    const MANUFACTURER = 2;
    const PAGE = 10;
    const Supplier = 'Supplier';
    const Support_partner = 'SupportPartner';

    protected $hidden = [
        'CreatedAt',
        'UpdatedAt'
    ];

    // this is for end user an team members
    public function companyAddressLink()
    {
        return $this->hasMany('App\Models\Company\CompanyAddress', 'CompanyId', 'CompanyId')
                ->where('CompanyAddressStatus', '<>', 'Deleted');
    }

    // company brands list
    public function brands()
    {
        return $this->hasMany('App\Models\Company\CompanyBrand', 'CompanyId', 'CompanyId');
    }
}
