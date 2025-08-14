<?php

namespace App\Models\Company;

use Illuminate\Database\Eloquent\Model;

class CompanyDomain extends Model
{
    protected $fillable = ['CompanyDomainId', 'CompanyId', 'CompanyDomainName','ClientIdAddedBy','CompanyDomainStatus'];
    protected $table = 'CompanyDomain';
    protected $primaryKey = 'CompanyDomainId';
    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const ACTIVE = 'Active';

    protected $hidden = [
        'CreatedAt',
        'UpdatedAt'
    ];

    public function company()
    {
        return $this->hasOne('App\Models\Company\Company', 'CompanyId', 'CompanyId');
    }

    public function companyDomainClient() {
        return $this->hasMany('App\Models\Company\CompanyDomainClientLink', 'CompanyDomainId', 'CompanyDomainId');
    }
}
