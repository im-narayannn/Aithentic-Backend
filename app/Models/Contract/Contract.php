<?php

namespace App\Models\Contract;

use DateTime;
use Illuminate\Database\Eloquent\Model;

class Contract extends Model
{
    protected $table = 'Contract';
    protected $primaryKey = 'ContractId';

    protected $fillable = [
        'IsDynamic',
        'CompanyIdTo',
        'CompanyIdFrom',
        'ClientIdTo',
        'ClientIdFrom',
        'CompanyAddressClientRoleLinkId',
        'ContractStatusId',
        'ContractPermissionId',
        'ContractIdReference',
        'ContractDescription',
        'StartDate',
        'EndDate',
        'SubscriptionId',
        'ContractTypeId',
        'ContractTermId',
        'ClientFromAuthorized',
        'ClientFromAcknowledged',
        'ClientToAuthorized',
        'ClientToAcknowledged',
        'ReceivingUserIdTo',
        'AcceptingUserIdTo',
        'ReceivingCompanyContactIdTo',
        'CreatedBy',
        'UpdatedBy'
    ];

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const MANUFACTURER = 1;
    const SUPPORT = 2;
    const SUPPLIER = 3;
    const PAGE = 10;
    const ACTIVEID = 1;
    const REACTIVATED = 7;
    const ACCEPTED = 1;
    const PENDING = 3;
    const SUSPENDED = 5;
    const ACTIVE = 8;
    const INACTIVE = 9;
    const DECLINED = 4;
    const CANCEL_REQUEST = 10;
    const DELETED = 'Deleted';
    const READ = 1;
    const NOTREAD = 0;
    const DYNAMIC = 1;
    const STATIC = 0;
    const ENDUSER_TO_MANUFACTURER = 1;
    const ENDUSER_TO_SUPPLIER = 3;
    const ENDUSER_TO_SUPPORTPARTNER = 2;

    /**
     * @var array
     */
    protected $appends = ['ContractType', 'ContractLocation', 'ContractItemTech', 'ContractStatus', 'ContractBrand'];

    public function setStartDateAttribute($value)
    {
        $date = new DateTime($value);
        $this->attributes['StartDate'] = $date->format("Y-m-d");
    }

    public function setEndDateAttribute($value)
    {
        $date = new DateTime($value);
        $this->attributes['EndDate'] = $date->format("Y-m-d");
    }

    public static function contractStatus($value)
    {
        return \DB::table('ContractStatus')->where(['ContractStatusName' => $value, 'IsActive' => 1])->first()->ContractStatusId;
    }

    //brands
    public function brands()
    {
        return $this->hasMany('App\Models\Contract\ContractBrand', 'ContractId', 'ContractId');
    }

    //locations
    public function locations()
    {
        return $this->hasMany('App\Models\Contract\ContractLocation', 'ContractId', 'ContractId');
    }

    //locations
    public function technologies()
    {
        return $this->hasMany('App\Models\Contract\ContractItemTech', 'ContractId', 'ContractId');
    }

    //contract suspend
    public function suspend()
    {
        return $this->hasOne('App\Models\Contract\ContractSuspend', 'ContractId', 'ContractId');
    }

    /**
     * get contract type
     */
    public function getContractTypeAttribute()
    {
        return \DB::table('ContractType')->where('ContractTypeId', $this->ContractTypeId)->first();
    }

    /**
     * get contract location
     */
    public function getContractLocationAttribute()
    {
        $data = \DB::table('ContractLocation')->where('ContractId', $this->ContractId)->pluck('LocationTypeId')->toArray();
        sort($data);
        return $data;
    }

    /**
     * get contract item tech
     */
    public function getContractItemTechAttribute()
    {
        $data = \DB::table('ContractItemTech')->where('ContractId', $this->ContractId)->pluck('ItemTechId')->toArray();
        sort($data);
        return $data;
    }

    /**
     * get contract status
     */
    public function getContractStatusAttribute()
    {
        $data = \DB::table('ContractStatus')->where('ContractStatusId', $this->ContractStatusId)->first();
        return $data ? $data->ContractStatusName : null;
    }

    /**
     * get contract brands
     */
    public function getContractBrandAttribute()
    {
        $data = \DB::table('ContractBrand')->where('ContractId', $this->ContractId)->pluck('BrandId')->toArray();
        sort($data);
        return $data;
    }
}
