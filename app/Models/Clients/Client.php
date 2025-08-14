<?php

namespace App\Models\Clients;

use App\Models\TimeZone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Client extends Model
{
    use HasFactory;
    protected $table = 'Client';

    protected $fillable = [
        'ClientId',
        'RoleId',
        'ProfileComplete',
        'TimeZoneId',
        'ClientStatus'
    ];
    protected $primaryKey = 'ClientId';

    const INCOMPLETE = 0;
    const COMPLETE = 1;

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const DELETED_AT = 'DeletedAt';
    const CANCELLED = 'Cancelled';
    const SUSPENDED = 'Suspended';
    const ACTIVE = 'Active';

    protected $hidden = [
        'CreatedAt',
        'UpdatedAt',
        'DeletedAt'
    ];

    public function department() {
        return $this->hasOne(
            'App\Models\Department',
            'ClientId',
            'ClientId'
        );
    }

    public function companyClientLink() {
        return $this->hasOne(
            'App\Models\Company\CompanyClientLink',
            'ClientId',
            'ClientId'
        );
    }

    public function clientRole() {
        return $this->hasOne(
            'App\Models\Clients\ClientRole',
            'ClientRoleId',
            'RoleId'
        );
    }

    public function partnersCount() {
        return $this->hasMany(
            'App\Models\Partner\Partner',
            'ClientId',
            'ClientId'
        )->select('CompanyId', 'RoleId')->distinct();
    }

    /**
     * This used to get relationship with timezone model
     *
     * @param $value
     * @return \Illuminate\Database\Eloquent\Collection
     *     |\Illuminate\Database\Eloquent\Model
     *     |\Illuminate\Database\Eloquent\Relations\HasOne
     *     |\Illuminate\Database\Eloquent\Relations\HasOne[]|null
     */
    public function timezone() {
        return $this->hasOne(
            TimeZone::class,
            'TimeZoneId',
            'TimeZoneId'
        );
    }
}
