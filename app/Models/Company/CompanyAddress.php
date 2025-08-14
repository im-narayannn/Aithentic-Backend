<?php

namespace App\Models\Company;

use Illuminate\Database\Eloquent\Model;

class CompanyAddress extends Model
{
    protected $table = 'CompanyAddress';
    protected $primaryKey = 'CompanyAddressId';
    protected $fillable = ['CompanyId', 'AddressBookId', 'ClientIdAddedBy', 'CompanyAddressStatus', 'CreatedBy', 'UpdatedBy', 'AddressTypeId'];
    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';

    /**
     * @var int
     */
    const PAGE_COUNT = 20;
    const DELETED = 'Deleted';

    protected $appends = ['isEditable'];

    protected $hidden = [
        'CreatedAt',
        'UpdatedAt'
    ];

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasOne
     */
    public function companyAddress()
    {
        return $this->hasOne('App\Models\Address\AddressBook', 'AddressBookId', 'AddressBookId');
    }

    /**
     * @return bool
     */
    public function getIsEditableAttribute()
    {
        return ($this->ClientIdAddedBy == auth('api')->user()->userClientLink->ClientId) ? true :false;
    }


}
