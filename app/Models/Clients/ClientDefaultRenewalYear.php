<?php

namespace App\Models\Clients;

use Illuminate\Database\Eloquent\Model;

class ClientDefaultRenewalYear extends Model {
    protected $table = 'ClientDefaultRenewalYears';
    protected $fillable = [
        'ClientId',
        'TechTypesId',
        'TechGroupId',
        'Years',
        'RenewalYearsStatus',
        'CreatedBy',
        'UpdatedBy'
    ];
    protected $primaryKey = 'ClientDefaultRenewalYearsId';

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';

    /**
     * @var string[]
     */
    protected $hidden = [
        'CreatedAt',
        'UpdatedAt'
    ];
}
