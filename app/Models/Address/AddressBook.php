<?php

namespace App\Models\Address;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\Location\LocationHierarchy;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class AddressBook extends Model {
    use SoftDeletes , HasFactory;

    protected $table = 'AddressBook';
    protected $primaryKey = 'AddressBookId';
    protected $hidden = [
        'timestamp',
        'CreatedAt',
        'UpdatedAt',
        'DeletedAt'
    ];

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const DELETED_AT = 'DeletedAt';
    const PARTNER_ADR = 5;
    const OFFICE_ADR = 2;

    protected $fillable = [
        'LocationTypeId',
        'BuildingName',
        'BuildingNo',
        'Floor',
        'Room',
        'StreetAddress1',
        'StreetAddress2',
        'City',
        'State',
        'Zip',
        'Country',
        'LocationReference',
        'UserId',
        'CountryIso',
        'Email',
        'PhoneNumber',
        'CostCenter',
        'DeletedAt',
    ];

    // Get address
    public function location() {
        return $this->hasOne(
            'App\Models\LocationType',
            'LocationTypeId',
            'LocationTypeId'
        );
    }

    // Get address
    public function phone() {
        return $this->hasOne(
            'App\Models\Address\AddressPhone',
            'AddressBookId',
            'AddressBookId'
        );
    }

    // Get address
    public function email() {
        return $this->hasOne(
            'App\Models\Address\AddressEmail',
            'AddressBookId',
            'AddressBookId'
        );
    }

    // Get address
    public function Partner() {
        return $this->hasOne(
            'App\Models\Address\Partner',
            'AddressBookId',
            'AddressBookId'
        );
    }

    // Get team member
    public function teamMember() {
        return $this->hasOne(
            'App\Models\User\User',
            'UserId',
            'UserId'
        );
    }

    // Get technology
    public function technology() {
        return $this->hasMany(
            'App\Models\Technology\ItemTech',
            'AddressBookId',
            'AddressBookId'
        )->where('ItemTechStatus', '<>', 'Deleted')
            ->whereNotIn('ItemTech.LifeCycleStatusId', [5, 7, 10, 11, 13, 15]);
    }
    
    public function ipsubnet() {
        return $this->hasMany(
            'App\Models\Address\AddressBookIPSubnetLink',
            'AddressBookId',
            'AddressBookId'
        )->where('Status', '=', 'Active');
    }

    // Define the relationship for parent departments
    public function parentLocation() {
        return $this->hasOne(LocationHierarchy::class, 'AddressBookChildId', 'AddressBookId')
                    ->leftJoin('AddressBook as ab', 'ab.AddressBookId', '=', 'LocationHierarchy.AddressBookParentId')
                    ->leftJoin('LocationType as lt', 'lt.LocationTypeId', '=', 'ab.LocationTypeId')
                    ->where('LocationHierarchy.Status', 'Active')
                    ->whereNotNull('LocationHierarchy.AddressBookParentId')
                    ->select([
                        'LocationHierarchy.AddressBookChildId',
                        'LocationHierarchy.AddressBookParentId',
                        'lt.LocationTypeName'
                    ]);
    }
    

    // Define the relationship for child departments
    public function childLocations() {
        return $this->hasMany(LocationHierarchy::class, 'AddressBookParentId', 'AddressBookId')
        ->leftJoin('AddressBook as ab', 'ab.AddressBookId', '=', 'LocationHierarchy.AddressBookChildId')
                    ->leftJoin('LocationType as lt', 'lt.LocationTypeId', '=', 'ab.LocationTypeId')
                    ->where('LocationHierarchy.Status', 'Active')
                    ->whereNotNull('LocationHierarchy.AddressBookChildId')
                    ->select([
                        'LocationHierarchy.AddressBookChildId',
                        'LocationHierarchy.AddressBookParentId',
                        'lt.LocationTypeName'
                    ]);
    }
}
