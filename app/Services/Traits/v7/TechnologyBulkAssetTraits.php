<?php

namespace App\Services\Traits\v7;

use App\Models\Clients\ClientDeptLink;
use App\Models\LocationType;
use App\Models\Technology\Currency;
use App\Models\Technology\TechAttributes;
use App\Services\v7\Location;
use Illuminate\Support\Facades\DB;

/**
 * @SuppressWarnings("php:S112")
 */
trait TechnologyBulkAssetTraits {
    const COST_PAYMENT_TYPE_LINK_ALIAS = "CostTypePaymentTypeLink as a2";

    private function getBrandTable($brandNames) {
        return DB::table('Brand')
            ->whereIn('BrandName', $brandNames)
            ->select('BrandId', 'BrandName')
            ->get();
    }

    private function getBrandProductMasterTable($brandNames, $productIds) {
        return DB::table('Brand as b')
            ->join('BrandProductMaster as bpm', 'b.BrandId', '=', 'bpm.BrandId')
            ->where(function ($query) use ($brandNames, $productIds) {
                foreach ($brandNames as $index => $brandName) {
                    if (isset($productIds[$index])) {
                        $query->orWhere(function ($subQuery) use ($brandName, $productIds, $index) {
                            $subQuery->where('b.BrandName', $brandName)
                                ->where('bpm.ProductId', $productIds[$index]);
                        });
                    }
                }
            })
            ->select(
                'b.BrandId',
                DB::raw('LOWER(b.BrandName) as BrandName'),
                DB::raw('LOWER(bpm.ProductId) as ProductId'),
                'bpm.BrandProductId',
                'bpm.TechTypesId',
                DB::raw('LOWER(bpm.ProductDescription) as ProductDescription')
            )
            ->get();
    }

    private function getPartnerTable($clientId, $supplierNames, $supportPartnerNames) {
        return DB::table('Company as c')
            ->join('Partner as p', function ($join) use ($clientId) {
                $join->on('c.CompanyId', '=', 'p.CompanyId')
                    ->where('p.ClientId', $clientId)
                    ->whereIn('p.RoleId', [3, 4]);
            })
            ->where(function ($q) use ($supplierNames, $supportPartnerNames) {
                $q->where('c.CompanyName', $supplierNames)
                    ->orWhere('c.CompanyName', $supportPartnerNames);
            })
            ->select('c.CompanyName', 'p.Status')
            ->get();
    }

    private function getItemTechTable($clientId, $assetIds) {
        return DB::table('ItemTech')
            ->whereIn('AssetId', $assetIds)
            ->where('ClientId', $clientId)
            ->select('AssetId', 'ItemTechStatus')
            ->get();
    }

    private function getLifeCycleStatusTable($statusNames) {
        return DB::table('LifeCycleStatus')
            ->whereIn('LifeCycleStatusName', $statusNames)
            ->select('LifeCycleStatusName')
            ->get();
    }

    private function getCurrencyTable($budgetCurrency, $actualPaymentCurrency) {
        return Currency::select('CurrencyCode')
            ->where(function ($q) use ($budgetCurrency, $actualPaymentCurrency) {
                $q->where('CurrencyCode', $budgetCurrency)
                    ->orWhere('CurrencyCode', $actualPaymentCurrency);
            })
            ->get();
    }

    private function getDepartmentTable($clientId, $departmentNames) {
        return ClientDeptLink::where('ClientDeptLink.ClientId', $clientId)
            ->select('DepartmentName')
            ->join(
                'Department as d',
                'd.DepartmentId',
                '=',
                'ClientDeptLink.DepartmentId'
            )
            ->whereNull('ClientDeptLink.DeletedAt')
            ->whereIn('d.DepartmentName', $departmentNames)
            ->get();
    }

    private function getMissingParameters($parameterName) {
        if (!isset($parameterName) || (isset($parameterName) && !$parameterName)) {
            return 'requiredFields.Assign To';
        }
    }

    private function getTechAttributeTable() {
        return TechAttributes::where('TechAttributesStatus', ACTIVE)
            ->select('AttributeName', 'TechAttributesId', 'IsMandatory', 'DataType')
            ->get();
    }

    private function getItemTechAttributes($clientId, $attributeValues) {
        return DB::table('TechAttributes as ta')
            ->join('ItemTechAttributes as ita', 'ita.AttributeId', '=', 'ta.TechAttributesId')
            ->join('ItemTech as it', 'it.ItemTechId', '=', 'ita.ItemTechId')
            ->where('it.ClientId', $clientId)
            ->whereIn('ta.AttributeName', [SERIAL_NUMBER])
            ->whereIn('ita.TechAttributeValue', $attributeValues)
            ->select('ta.TechAttributesId', 'ta.AttributeName', 'ita.TechAttributeValue')
            ->get();
    }

    private function getValidationError(&$response, $data, $error) {
        $data['ValidationError'] = $error;
        array_push($response, $data);
        return $response;
    }

    private function getCostTypeAttributeTable() {
        return DB::table('CostTypeAttribute')
            ->where('Status', ACTIVE)
            ->select('CostTypeAttributeId', 'CostTypeAttributeName', 'DataType', 'max_length')
            ->get();
    }

    private function getCostTypeView() {
        return DB::table('v_TechTypeCostTypeLink')
            ->select('TechTypesId', 'TechType', 'CostTypeId', 'CostTypeName')
            ->get();
    }

    private function getCostTypePaymentTypeLink() {
        return DB::table('TechTypeCostTypeLink as ttctl')
            ->join(self::COST_PAYMENT_TYPE_LINK_ALIAS, 'ttctl.CostTypeId', 'a2.CostTypeId')
            ->join('PaymentType as a3', 'a3.PaymentTypeId', 'a2.PaymentTypeId')
            ->where('ttctl.Status', ACTIVE)
            ->where('a2.Status', ACTIVE)
            ->where('a3.Status', ACTIVE)
            ->select('a2.CostTypeId', 'ttctl.TechTypesId', 'a3.PaymentTypeId', 'a3.PaymentTypeName')
            ->get();
    }

    private function getPaymentPeriod() {
        return DB::table(TECHTYPECOSTTYPELINK_ALIAS)
            ->join(self::COST_PAYMENT_TYPE_LINK_ALIAS, 'ttctl.CostTypeId', 'a2.CostTypeId')
            ->join('PaymentTypePaymentPeriodLink as a3', 'a2.PaymentTypeId', 'a3.PaymentTypeId')
            ->join('PaymentPeriod as a4', 'a4.PaymentPeriodId', 'a3.PaymentPeriodId')
            ->where('ttctl.Status', ACTIVE)
            ->where('a2.Status', ACTIVE)
            ->where('a3.Status', ACTIVE)
            ->where('a4.Status', ACTIVE)
            ->select('ttctl.TechTypesId', 'a2.CostTypeId', 'a3.PaymentTypeId', 'a4.PaymentPeriodName')
            ->get();
    }

    private function fetchPaymentTypeAccCostType() {
        return DB::table(TECHTYPECOSTTYPELINK_ALIAS)
            ->join(self::COST_PAYMENT_TYPE_LINK_ALIAS, 'ttctl.CostTypeId', 'a2.CostTypeId')
            ->join('PaymentType as a3', 'a3.PaymentTypeId', 'a2.PaymentTypeId')
            ->where('ttctl.Status', ACTIVE)
            ->where('a2.Status', ACTIVE)
            ->where('a3.Status', ACTIVE)
            ->get();
    }

    private function getLocationTable($request, $locationNames) {
        $location =  new Location();
        $params = 'location-wizards';
        $allLocationIds = $location->getLocation((object)$request->all(), $params, $locationNames);
        return LocationType::whereIn('LocationTypeId', $allLocationIds)->select('LocationTypeName')->get();
    }

    private function validatePaymentValue($fieldName, $value, &$invalidFieldErrors, &$invalidLengthErrors) {
        if (!is_numeric($value)) {
            array_push($invalidFieldErrors, $fieldName);
        } else {
            $value = (string)$value;
            $decimalPosition = strpos($value, '.');
            $length = $decimalPosition ? 12 : 10;

            // Check if there's a trailing decimal point without digits
            if ($decimalPosition && strlen(substr($value, $decimalPosition + 1)) === 0) {
                array_push($invalidFieldErrors, $fieldName);
            }

            // Remove decimal point for length check
            $value = str_replace('.', '', $value);

            // Check if the length exceeds the allowed limit
            if (strlen($value) > $length) {
                $error = __(
                    'message.length_should_not_be_more_then',
                    ['name' => $fieldName, 'value' => $length]
                );
                array_push($invalidLengthErrors, $error);
            }
        }
    }

    private function validateDateField($fieldName, $value, $expectedFormat, &$invalidFieldErrors) {
        if (isset($value) && $value) {
            $isValid = validateDate($value, $expectedFormat);
            if (!empty($value) && !$isValid) {
                array_push($invalidFieldErrors, "$fieldName format");
            }
        }
    }
}
