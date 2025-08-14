<?php

namespace App\Models\Technology;

use App\Models\User\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class ItemTechLog extends Model
{
    protected $table = 'ItemTechLog';
    protected $primaryKey = 'Id';
    protected $fillable = [
        'ItemTechId',
        'AreaChanged',
        'ItemTechStatus',
        'Comment',
        'UpdatedBy',
        'UpdatedAt',
        'OldValue',
        'NewValue',
        'IsUpdate',
        'AssignedTo',
        'Department',
        'OldEntityId',
        'NewEntityId'
    ];

    const CREATED_AT = 'LogCreatedAt';
    const UPDATED_AT = 'LogUpdatedAt';
    const PAGE_COUNT_10 = 10;
    const UPDATE = 1;
    const ACTIVE = 'Active';
    const NOTUPDATE = 0;

    public function setAreaChangedAttribute($value) {
        $res = '';
        switch($value) {
            case 'PurchaseDt' : $res = 'Purchase Date';
            break;
            case 'WarrantyEndDt' : $res = 'Warranty End Date';
            break;
            case 'LifeCycleStatusId' : $res = 'Status';
            break;
            case 'AddressBookId' : $res = 'Location';
            break;
            case 'StatusChangeDt' : $res = 'Status Date';
            break;
            case 'DepartmentId' : $res = 'Department';
            break;
            case 'PurchaseOrderNo' : $res = 'Order Number';
            break;
            case 'ItemAssignedId' : $res = 'Assigned To';
            break;
            case 'SupportPartnerId' : $res = 'Support Partner';
            break;
            case 'SupplierId' : $res = 'Supplier';
            break;
            case 'CostTypeId' : $res = 'Cost Type';
            break;
            case 'PaymentTypeId' : $res = 'Payment Type';
            break;
            case 'PaymentPeriodId' : $res = 'Payment Period';
            break;
            case 'FirstPaymentDate' : $res = 'First Payment Date';
            break;
            case 'LastPaymentDate' : $res = 'Last Payment Date';
            break;
            case 'BudgetPaymentValue' : $res = 'Budget Payment';
            break;
            case 'LastActualPaymentValue' : $res = 'Actual Payment';
            break;
            case 'ActualPaymentCurrencyID' : $res = 'Actual Payment Currency';
            break;
            case 'BudgetCurrencyID' : $res = 'Budget Currency';
            break;
            case 'RenewalDate' : $res = 'Renewal Date';
            break;
            case 'PaymentPartnerId' : $res = 'Payment Partner';
            break;
            case 'BrandId' : $res = 'Brand';
            break;
            case 'BrandProductId' : $res = 'Product';
            break;
            case 'TechTypesId' : $res = 'Technology Type';
            break;
            case 'TechGroupId' : $res = 'Technology Group';
            break;
            default : $res = $value;
            break;
        }

        if(str_ends_with($res, '$$Add')) {
            $res = str_replace('$$Add', ' Added', $res);
        }

        if(str_ends_with($res, '$$Del')) {
            $res = str_replace('$$Del', ' Deleted', $res);
        }

        $this->attributes['AreaChanged'] = $res;
    }

    public static function setValue($key, $value) {
        $res = '';
        switch($key) {
            case 'DepartmentId' : $res = DB::table('Department')
                                        ->where('DepartmentId', $value)
                                        ->first()
                                        ->DepartmentName;
            break;
            case 'ItemAssignedId' : $res = DB::table('ItemAssigned')->where('ItemAssignedId', $value)->first();
            if(is_null($res->FirstName)) {
                $res = User::find($res->UserId);
                $res = $res->FirstName.' '.$res->LastName;
            } else {
                $res = $res->FirstName.' '.$res->LastName;
            }
            break;
            case 'SupportPartnerId':
            case 'SupplierId':
            case 'PaymentPartnerId':
                $res = $value
                        ? DB::table('Company')->where('CompanyId', $value)->first()->CompanyName
                        : '';
            break;
            case 'Components':
            case 'BrandProductId':
                $res = $value
                ? DB::table('BrandProductMaster')
                    ->where('BrandProductId', $value)
                    ->first()
                    ->ProductId : '';
            break;
            case 'CostTypeId' : $res = $value ? CostType::find($value)->CostTypeName : '';
            break;
            case 'PaymentTypeId' : $res = $value ? PaymentType::find($value)->PaymentTypeName : '';
            break;
            case 'PaymentPeriodId' : $res = $value ? PaymentPeriod::find($value)->PaymentPeriodName : '';
            break;
            case 'ActualPaymentCurrencyID' : $res = $value ? Currency::find($value)->Name : '';
            break;
            case 'BudgetCurrencyID' : $res = $value ? Currency::find($value)->Name : '';
            break;
            case 'ItemTechStatus' :
                $res = $value
                ? DB::table('ItemTech')
                    ->where('ItemTechId', $value)
                    ->first()
                    ->ItemTechStatus
                : '';
            break;
            case 'BrandId' : $res = $value ? DB::table('Brand')->where('BrandId', $value)->first()->BrandName : '';
            break;
            case 'TechTypesId' :
                $res = $value
                ? DB::table('TechTypes')
                    ->where('TechTypesId', $value)
                    ->first()
                    ->TechType
            : '';
            break;
            case 'TechGroupId' :
                $res = $value
                ? DB::table('TechGroup')
                    ->where('TechGroupId', $value)
                    ->first()
                    ->GroupName
            : '';
            break;
            case 'UpdatedBy' :
                $res = $value
                ? DB::table('User')
                        ->selectRaw('concat(FirstName," ",LastName) as Name')
                        ->where('UserId', $value)
                        ->first()
                        ->Name
                : '';
            break;
            default : $res = $value ? $value : '';
            break;
        }
        return $res;
    }
}
