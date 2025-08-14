<?php

namespace App\Models\Company;

use Illuminate\Database\Eloquent\Model;

class CompanyIndustry extends Model
{
    protected $fillable = ['IndustryId', 'CompanyId', 'Q1End', 'Q2End', 'Q3End', 'Q4End', 'Q1Start', 'Q2Start', 'Q3Start', 'Q4Start', 'RevenueCurrencyId', 'Revenue', 'Employees'];
    protected $table = 'CompanyIndustry';
    protected $primaryKey = 'CompanyIndustryId';
    protected $hidden = [
        'CreatedAt',
        'UpdatedAt'
    ];

    const DATE_FORMAT_MDY = 'm/d/Y';
    const DATE_FORMAT_YMD = 'Y-m-d';

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
}
