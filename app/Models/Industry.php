<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Industry extends Model
{
    protected $fillable = ['IndustryCode', 'IndustryName', 'ISOCountry', 'SpendPercentageIT', 'IndustryStatus'];
    protected $table = 'Industry';
    protected $primaryKey = 'IndustryId';
    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const ACTIVE = 'Active';

    protected $hidden = [
        'CreatedAt',
        'UpdatedAt'
    ];
}
