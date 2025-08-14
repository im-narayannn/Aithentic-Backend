<?php

namespace App\Models\Company;

use Illuminate\Database\Eloquent\Model;

class CompanyContact extends Model
{
    protected $table = 'CompanyContact';
    protected $primaryKey = 'CompanyContactId';
    protected $fillable = ['CompanyId', 'ContactName', 'ContactEmail', 'ContactPhone', 'CompanyContactStatus', 'ClientId', 'CountryIso', 'ClientIdAddedBy'];
    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const DELETED = 'Deleted';
    const ACTIVE = 'Active';

    protected $hidden = [
        'CreatedAt',
        'UpdatedAt'
    ];

    public function companyAddressContactLink()
    {
        return $this->hasOne('App\Models\Company\CompanyAddressCompanyContact', 'CompanyContactId', 'CompanyContactId');
    }


    public function company()
    {
        return $this->hasOne('App\Models\Company\Company', 'CompanyId', 'CompanyId');
    }
}
