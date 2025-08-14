<?php

namespace App\Models\Transaction;

use Illuminate\Database\Eloquent\Model;

class PlanSlot extends Model
{
    protected $fillable = ['MaxAsset','MonthlyPrice','AnnualPrice','PlanId','Order'];
    protected $table = 'PlanSlot';
    protected $primaryKey = 'PlanSlotId';

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const DELETED_AT = 'DeletedAt';
}
