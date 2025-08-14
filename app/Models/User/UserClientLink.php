<?php

namespace App\Models\User;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class UserClientLink extends Model
{

    protected $table = 'UserClientLink';
    protected $fillable = ['UserId','ClientId','CompanyId','DeletedAt'];

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const DELETED_AT = 'DeletedAt';

    protected $hidden = [
        'CreatedAt',
        'UpdatedAt',
        'DeletedAt'
    ];

    public function userClient()
    {
        return $this->hasOne('App\Models\Clients\Client','ClientId','ClientId');
    }

    public function department()
    {
        return $this->hasOne('App\Models\Clients\ClientDeptLink','ClientId','ClientId');
    }

    // change this to hasmany
    public function company()
    {
        return $this->hasOne('App\Models\Company\CompanyClientLink','CompanyId','CompanyId');
    }

    /**
     * get company from clientId
     *
     * @return HasOne
     */
    public function companyClient(): HasOne
    {
        return $this->hasOne('App\Models\Company\CompanyClientLink','ClientId', 'ClientId');
    }

    public function userCompany()
    {
        return $this->hasOne('App\Models\Company\Company','CompanyId','CompanyId');
    }

    public function subscription() {
        return $this->hasOne('App\Models\Transaction\Subscription', 'ClientId', 'ClientId');
    }

    public function user() {
        return $this->hasOne('App\Models\User\User', 'UserId', 'UserId');
    }
}
