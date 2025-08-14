<?php

namespace App\Models\Technology;

use Illuminate\Database\Eloquent\Model;

class Currency extends Model
{
    protected $table = 'Currency';
    protected $primaryKey = 'CurrencyId';

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const PAGE_COUNT_10 = 10;
    const DELETED = 'Deleted';
}