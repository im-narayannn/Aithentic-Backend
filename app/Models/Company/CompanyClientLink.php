<?php

namespace App\Models\Company;

use App\Models\TimeZone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class CompanyClientLink extends Model
{
    use SoftDeletes;
    protected $fillable = ['CompanyId','ClientId'];
    protected $table = 'CompanyClientLink';
    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const DELETED_AT = 'DeletedAt';

    protected $hidden = [
        'CreatedAt',
        'UpdatedAt',
        'DeletedAt'
    ];
    
    public function company()
    {
        return $this->hasOne('App\Models\Company\Company','CompanyId','CompanyId');
    }

    public function clientRole()
    {
        return $this->hasOne('App\Models\Clients\Client','ClientId','ClientId');
    }
}
