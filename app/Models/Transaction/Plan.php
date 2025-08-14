<?php

namespace App\Models\Transaction;

use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    protected $fillable = ['PlanName','PlanTypeId','Trial','ClientRoleId'];
    protected $table = 'Plan';
    protected $primaryKey = 'PlanId';
    protected $casts = [
        'Content' => 'array'
    ];

    const CREATED_AT = 'CreatedAt';
    const UPDATED_AT = 'UpdatedAt';
    const DELETED_AT = 'DeletedAt';
    const MONTH = "Monthly";
    const YEAR = "Yearly";
    const ENDUSER_PREMIUM = 5;
    const MANUFACTURER_PREMIUM = 6;
    const SUPPLIER_PREMIUM = 7;
    const SUPPORT_PREMIUM = 8;
    const SLOTTED = 1;

    public function planSlot(){
        return $this->hasMany('\App\Models\Transaction\PlanSlot','PlanId','PlanId')->where('PlanSlotStatus', ACTIVE);
    }
}
