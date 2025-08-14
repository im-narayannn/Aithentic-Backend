<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class LocationType extends Model
{
    use HasFactory;
    protected $table = 'LocationType';
    protected $primaryKey = 'LocationTypeId';
    protected $fillable = [
        'LocationTypeId',
        'LocationTypeName',
        'LocationTypeStatus'
    ];

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const PAGE_COUNT_10 = 10;
    const ALLLOCATION = 0;
    const ACTIVE = 'Active';
    const INACTIVE = 'Inactive';
    const DELETED = 'Deleted';

    // Get address
    public function address()
    {
        return $this->hasOne(
            'App\Models\Address\AddressBook',
            'LocationTypeId',
            'LocationTypeId'
        )->with('ipsubnet');
    }

    public function user()
    {
        return $this->hasMany(
            'App\Models\User\User',
            'LocationTypeId',
            'LocationTypeId'
        )->where('UserStatus', '<>', 'Deleted');
    }

    protected $hidden = [
        'CreatedAt',
        'UpdatedAt'
    ];
}
