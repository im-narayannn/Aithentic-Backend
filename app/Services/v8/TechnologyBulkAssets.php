<?php

namespace App\Services\v8;

use App\Exceptions\CustomException;
use App\Models\Clients\Client;
use App\Models\DateFormat;
use App\Models\Technology\BulkAssetUploadTracker;
use App\Models\Technology\PaymentPeriod;
use App\Models\Technology\PaymentType;
use App\Repository\Technology\TechnologyRepository;
use App\Services\Traits\v8\CreateAssetTraits\CreateAssetTrait;
use App\Services\Traits\v8\TechnologyBulkAssetTraits;
use Exception;
use Illuminate\Database\Eloquent\Casts\Json;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Str;
use DateTime;

class TechnologyBulkAssets {
    use TechnologyBulkAssetTraits, CreateAssetTrait;

    private $loggedInUser;
    private $userId;
    private $clientId;
    private $technologyRepository;
    private $response = [];

    public function __construct(TechnologyRepository $technologyRepository) {
        $this->loggedInUser = auth('api')->user() ?? null;
        $this->userId = $this->loggedInUser?->UserId ?? null;
        $this->clientId = $this->loggedInUser?->userClientLink?->ClientId ?? null;
        $this->technologyRepository = $technologyRepository;
    }

    public function getAction($request, $action) {
        switch ($action) {
            case "validateBulkAssets":
                $this->response = $this->validateBulkAssets($request);
                break;
            case "transformRequestData":
                $this->response = $this->transformRequestData($request);
                break;
            case "insertBulkAssets":
                $this->response = $this->insertBulkAssets($request);
                break;
            default:
                $this->response = null;
        }
        return $this->response;
    }

    private function validateBulkAssets($request) {
        try {
            $loggedInUser = $this->loggedInUser;
            $clientId = $request->ClientId ?? $this->clientId;
            $assetConfig = $loggedInUser->userClientLink->userClient->AssetIdConfig;
            $dateFormat = DateFormat::find($loggedInUser->DateFormatId);
            $processedPayload = self::transformRequestData($request);
            return self::processRequestDataForValidation($request, $processedPayload, $clientId, $assetConfig, $dateFormat);
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    private function transformRequestData($request) {
        $brandNames = [];
        $productIds = [];
        $supplierNames = [];
        $supportPartnerNames = [];
        $productsDescription = [];
        $statusNames = [];
        $assetIds = [];
        $budgetCurrency = [];
        $actualPaymentCurrency = [];
        $locationNames = [];
        $departmentNames = [];
        $serialNumberValues = [];
        $getSerialNumberId = $this->getTechAttributeTable()
            ->where('AttributeName', SERIAL_NUMBER)
            ->value('TechAttributesId');
        foreach ($request->Data as $data) {
            if (isset($data['Brand']) && $data['Brand'] !== null) {
                $brandNames[] = $data['Brand'];
            }
            if (isset($data['Product']) && $data['Product'] !== null) {
                $productIds[] = $data['Product'];
            }
            if (isset($data['Supplier']) && $data['Supplier'] !== null) {
                $supplierNames[] = $data['Supplier'];
            }
            if (isset($data['SupportPartner']) && $data['SupportPartner'] !== null) {
                $supportPartnerNames[] = $data['SupportPartner'];
            }
            if (isset($data['ProductDesc']) && $data['ProductDesc'] !== null) {
                $productsDescription[] = $data['ProductDesc'];
            }
            if (isset($data['Status']) && $data['Status'] !== null) {
                $statusNames[] = $data['Status'];
            }
            if (isset($data['AssetId']) && $data['AssetId'] !== null) {
                $assetIds[] = $data['AssetId'];
            }
            if (isset($data['BudgetCurrency']) && $data['BudgetCurrency'] !== null) {
                $budgetCurrency[] = $data['BudgetCurrency'];
            }
            if (isset($data['ActualPaymentCurrency']) && $data['ActualPaymentCurrency'] !== null) {
                $actualPaymentCurrency[] = $data['ActualPaymentCurrency'];
            }
            if (isset($data['LocationName']) && $data['LocationName'] !== null) {
                $locationNames[] = $data['LocationName'];
            }
            if (isset($data['DepartmentName']) && $data['DepartmentName'] !== null) {
                $departmentNames[] = $data['DepartmentName'];
            }
            if (isset($data['DYNA_' . $getSerialNumberId]) && $data['DYNA_' . $getSerialNumberId] !== null) {
                $serialNumberValues[] = $data['DYNA_' . $getSerialNumberId];
            }
        }
        return [
            'brandNames' => $brandNames,
            'productIds' => $productIds,
            'supplierNames' => $supplierNames,
            'supportPartnerNames' => $supportPartnerNames,
            'productsDescription' => $productsDescription,
            'statusNames' => $statusNames,
            'assetIds' => $assetIds,
            'budgetCurrency' => $budgetCurrency,
            'actualPaymentCurrency' => $actualPaymentCurrency,
            'locationNames' => $locationNames,
            'departmentNames' => $departmentNames,
            'serialNumberValues' => $serialNumberValues,
        ];
    }

    /**
     * @SuppressWarnings("php:S126")
     * @SuppressWarnings("php:S134")
     * @SuppressWarnings("php:S1067")
     * @SuppressWarnings("php:S138")
     * @SuppressWarnings("php:S3776")
     * @SuppressWarnings("php:S1541")
     */
    private function processRequestDataForValidation($request, $processedPayload, $clientId, $assetConfig, $dateFormat) {
        try {
            $response = [];
            $uniqueAssetIds = [];
            $assetIdName = 'Asset Id';
            $isAnyError = true;
            $brandCollection = $this->getBrandTable($processedPayload['brandNames']);
            $brandProductCollection = $this->getBrandProductMasterTable($processedPayload['brandNames'], $processedPayload['productIds']);
            $partnerCollection = $this->getPartnerTable($clientId, $processedPayload['supplierNames'], $processedPayload['supportPartnerNames']);
            $itemTechCollection = $this->getItemTechTable($clientId, $processedPayload['assetIds']);
            $lifeCycleStatusCollection = $this->getLifeCycleStatusTable($processedPayload['statusNames']);
            $currencyCollection = $this->getCurrencyTable($processedPayload['budgetCurrency'], $processedPayload['actualPaymentCurrency']);
            $departmentCollection = $this->getDepartmentTable($clientId, $processedPayload['departmentNames']);
            $techAttributeCollection = $this->getTechAttributeTable();
            $getSerialNumberCollection = $this->getItemTechAttributes($clientId, $processedPayload['serialNumberValues']);
            $costTypeAttributeCollection = $this->getCostTypeAttributeTable();
            $costTypeViewCollection = $this->getCostTypeView();
            $paymentPeriodCollection = $this->getPaymentPeriod();
            $paymentAttributesCollection = $this->fetchPaymentTypeAccCostType();
            $locationCollection = $this->getLocationTable($request, $processedPayload['locationNames']);
            foreach ($request->Data as $data) {
                $paymentTypeId = '';
                $costTypeId = '';
                $requiredFieldErrors = [];
                $invalidFieldErrors = [];
                $alreadyExistsErrors = [];
                $inactiveErrors = [];
                $invalidLengthErrors = [];
                $validationError = [];
                $requiredWarnings = [];
                $validationWarning = [];

                if (!isset($data['Brand']) || (isset($data['Brand']) && !$data['Brand'])) {
                    array_push($requiredFieldErrors, 'Brand');
                } else {
                    $brand = $brandCollection->where('BrandName', $data['Brand'])->isEmpty();
                    if ($brand) {
                        array_push($invalidFieldErrors, 'Brand');
                    }
                }

                if (!isset($data['Product']) || (isset($data['Product']) && !$data['Product'])) {
                    array_push($requiredFieldErrors, 'Product');
                } else {
                    $brandProductMaster = $brandProductCollection->where('BrandName', $data['Brand'])
                        ->where('ProductId', $data['Product'])->first();
                }
                if (!$brandProductMaster) {
                    array_push($invalidFieldErrors, 'Product');
                }

                if (!isset($data[SUPPLIER])) {
                    array_push($requiredWarnings, SUPPLIER);
                } else {
                    $value = $partnerCollection->where(
                        'CompanyName', $data[SUPPLIER]
                    )->where(
                        'RoleId', Partner::SUPPLIER
                    )->first();
                    if (!$value) {
                        array_push($invalidFieldErrors, SUPPLIER);
                    } elseif ($value->Status != ACTIVE) {
                        array_push($inactiveErrors, SUPPLIER);
                    }
                }

                if (!isset($data['SupportPartner'])) {
                    array_push($requiredWarnings, SUPPORT_PARTNER);
                } else {
                    $value = $partnerCollection->where(
                        'CompanyName', $data['SupportPartner']
                    )->where(
                        'RoleId', Partner::SUPPORTPARTNER
                    )->first();
                    if (!$value) {
                        array_push($invalidFieldErrors, SUPPORT_PARTNER);
                    } elseif ($value->Status != ACTIVE) {
                        array_push($inactiveErrors, SUPPORT_PARTNER);
                    }
                }

                if (!($brandProductCollection->where('ProductDescription', $data['ProductDesc'])
                    ->first())) {
                    array_push($requiredWarnings, 'Product Description');
                }
                if (isset($data['AssetId']) && $data['AssetId']) {
                    $value = $itemTechCollection->where('AssetId', $data['AssetId'])->first();
                    if (in_array($data['AssetId'], $uniqueAssetIds) || $value) {
                        array_push($alreadyExistsErrors, $assetIdName);
                    }
                    if (isset($data['AssetId']) && strlen($data['AssetId']) > 200) {
                        $error = __(
                            'message.length_should_not_be_more_then',
                            ['name' => $assetIdName, 'value' => '200']
                        );
                        array_push($invalidLengthErrors, $error);
                    }
                    array_push($uniqueAssetIds, $data['AssetId']);
                } elseif (!isset($data['AssetId']) || (isset($data['AssetId']) && !$data['AssetId'])) {
                    if ($assetConfig != Client::COMPLETE) {
                        array_push($requiredFieldErrors, $assetIdName);
                    }
                }

                if (isset($data['Status']) && $data['Status']) {
                    $value = $lifeCycleStatusCollection->where('LifeCycleStatusName', $data['Status'])->first();
                    if (!$value) {
                        array_push($invalidFieldErrors, 'Status');
                    }
                } else {
                    array_push($requiredFieldErrors, 'Status');
                }

                if ((isset($data['TECHDYNA_12']) && $data['TECHDYNA_12'] != null) && $data['TECHDYNA_11'] == null) {
                    array_push($requiredFieldErrors, 'Contract End Date');
                }

                if (isset($data['BudgetPaymentValue']) && $data['BudgetPaymentValue'] != null) {
                    $this->validatePaymentValue('Budget payment value', $data['BudgetPaymentValue'], $invalidFieldErrors, $invalidLengthErrors);
                }

                if (isset($data['LastActualPaymentValue']) && $data['LastActualPaymentValue'] != null) {
                    $this->validatePaymentValue('Actual payment value', $data['LastActualPaymentValue'], $invalidFieldErrors, $invalidLengthErrors);
                }

                if (isset($data['BudgetCurrency']) && $data['BudgetCurrency']) {
                    $currencyCode = $currencyCollection->where('CurrencyCode', strtoupper($data['BudgetCurrency']))
                        ->first();
                    if (!$currencyCode) {
                        array_push($invalidFieldErrors, 'Budget currency format');
                    }
                } else {
                    array_push($requiredWarnings, 'Budget currency format');
                }

                if (isset($data['ActualPaymentCurrency']) && $data['ActualPaymentCurrency']) {
                    $currencyCode = $currencyCollection->where('CurrencyCode', strtoupper($data['ActualPaymentCurrency']))
                        ->count();
                    if (!$currencyCode) {
                        array_push($invalidFieldErrors, 'Actual currency format');
                    }
                } else {
                    array_push($requiredWarnings, 'Actual currency format');
                }

                if (!isset($data['CostCenter']) || (isset($data['CostCenter']) && !$data['CostCenter'])) {
                    array_push($requiredWarnings, 'Cost Center');
                }

                if (isset($data['LocationName']) && $data['LocationName']) {
                    $location = $locationCollection->where('LocationTypeName', $data['LocationName'])
                        ->first();
                    if (!$location) {
                        array_push($invalidFieldErrors, 'Location');
                    }
                } else {
                    array_push($requiredFieldErrors, 'Location');
                }

                if (isset($data['DepartmentName']) && $data['DepartmentName']) {
                    $department = $departmentCollection->where('DepartmentName', $data['DepartmentName'])
                        ->first();
                    if (!$department) {
                        array_push($invalidFieldErrors, 'Department');
                    }
                } else {
                    array_push($requiredFieldErrors, 'Department');
                }

                if (!isset($data['AssignTo']) || (isset($data['AssignTo']) && !$data['AssignTo'])) {
                    array_push($requiredFieldErrors, 'Assign To');
                }

                if ($brandProductMaster) {
                    if ($brandProductMaster->TechTypesId == 1 || $brandProductMaster->TechTypesId == 2) {
                        if (!isset($data['Brand']) && in_array("Brand", $data['mandatoryFields'])) {
                            array_push($requiredFieldErrors,  'Brand');
                        } elseif (!isset($data['Product']) && in_array("Product", $data['mandatoryFields'])) {
                            array_push($requiredFieldErrors, 'Product');
                        } elseif (!isset($data['Status']) && in_array("Status", $data['mandatoryFields'])) {
                            array_push($requiredFieldErrors, 'Status');
                        }
                    } elseif ($brandProductMaster->TechTypesId == 3 || $brandProductMaster->TechTypesId == 4) {
                        if (!isset($data['Brand']) && in_array("Brand", $data['mandatoryFields'])) {
                            array_push($requiredFieldErrors, 'Brand');
                        } elseif (!isset($data['Product']) && in_array("Product", $data['mandatoryFields'])) {
                            array_push($requiredFieldErrors, 'Product');
                        } elseif (!isset($data['Status']) && in_array("Status", $data['mandatoryFields'])) {
                            array_push($requiredFieldErrors, 'Status');
                        } elseif (!isset($data['Location']) && in_array("Location", $data['mandatoryFields'])) {
                            array_push($requiredFieldErrors, 'Location');
                        } elseif (!isset($data['Department']) && in_array("Department", $data['mandatoryFields'])) {
                            array_push($requiredFieldErrors, 'Department');
                        }
                    }
                }

                $techAttributes = preg_grep('/^DYNA_/', array_keys($data));
                foreach ($techAttributes as $val) {
                    $attributeId = str_replace('DYNA_', '', $val);
                    $attributeValue = $data[$val];
                    $attributeDetail = $techAttributeCollection->where('TechAttributesId', $attributeId)->first();
                    if (!$attributeDetail) {
                        continue; // Skip if attribute detail is not found
                    }
                    if (empty($attributeValue) && $attributeDetail->IsMandatory) {
                        array_push($requiredFieldErrors, $attributeDetail->AttributeName);
                    }
                    if ($attributeDetail->DataType == 'Decimal') {
                        $float_value = (float) $attributeValue;
                        $is_string_float = (strval($float_value) == $attributeValue);
                        if (!empty($attributeValue) && !$is_string_float && !$attributeDetail->IsMandatory) {
                            array_push($validationWarning, $attributeDetail->AttributeName . ' accept integer only');
                        } elseif (!empty($attributeValue) && !$is_string_float && $attributeDetail->IsMandatory) {
                            array_push($validationError, $attributeDetail->AttributeName . ' accept integer only');
                        }
                    } elseif ($attributeDetail->DataType == 'DateTime') {
                        $format = validateDate($attributeValue, $dateFormat->Format);
                        if (!empty($attributeValue) && !$format) {
                            array_push($validationError, $attributeDetail->AttributeName);
                        }
                    } elseif ($attributeDetail->DataType == 'Numeric') {
                        $int_value = (int) $attributeValue;
                        $is_string_int = (strval($int_value) == $attributeValue);
                        if (!empty($attributeValue) && !$is_string_int) {
                            array_push($invalidFieldErrors, "{$attributeDetail->AttributeName} format");
                        }
                    }
                    if (
                        $attributeDetail->AttributeName == SERIAL_NUMBER
                    ) {
                        $serialNoValues = $getSerialNumberCollection
                            ->where('TechAttributesId', $attributeId) // check only serial no/number
                            ->where('TechAttributeValue', '<>', null) // don't check against null values
                            ->where('TechAttributeValue', '<>', '')
                            ->pluck('TechAttributeValue')->toArray();
                        if (in_array($attributeValue, $serialNoValues)) {
                            array_push(
                                $validationError,
                                __(
                                    'message.already_exists',
                                    ['name' => $attributeDetail->AttributeName]
                                )
                            );
                        }
                    }
                }

                $exceptCost = preg_grep('/^TECHDYNA_/', array_keys($data));
                foreach ($exceptCost as  $val) {
                    $attributeId = str_replace('TECHDYNA_', '', $val);
                    $attributeValue = $data[$val] ?? '';
                    if (!empty($attributeValue) && array_key_exists($val, $data)) {
                        $attributeDetails = $costTypeAttributeCollection->where('CostTypeAttributeId', $attributeId)->first();
                        if (!$attributeDetails) {
                            continue; // Skip if attribute details are not found
                        }
                        if ($attributeDetails->DataType == 'DropDown') {
                            $acceptedValuesRecord = DB::table('CostTypeAttributeLink')
                                ->where('CostTypeAttributeId', $attributeDetails->CostTypeAttributeId)
                                ->where('Status', 'Active')
                                ->distinct()
                                ->first('ValueList');
                            $acceptedValues = array_map('trim', explode('|', $acceptedValuesRecord->ValueList));
                            if (!in_array($attributeValue, $acceptedValues)) {
                                array_push($invalidFieldErrors, $attributeDetails->CostTypeAttributeName);
                            }
                        }
                        // Decimal Validation
                        if ($attributeDetails->DataType == 'Decimal') {
                            $float_value = (float) $attributeValue;
                            $is_string_float = (strval($float_value) == $attributeValue);
                            if (!empty($attributeValue) && !$is_string_float) {
                                array_push($invalidFieldErrors, "{$attributeDetails->CostTypeAttributeName} format");
                            }
                        }
                        // Numeric Validation
                        if ($attributeDetails->DataType == 'Numeric') {
                            $int_value = (int) $attributeValue;
                            $is_string_int = (strval($int_value) == $attributeValue);
                            if (!empty($attributeValue) && !$is_string_int) {
                                array_push($invalidFieldErrors, "{$attributeDetails->CostTypeAttributeName}  format");
                            }
                        }
                        // Varchar Validation
                        if ($attributeDetails->DataType == 'Varchar') {
                            $maxLength =  $attributeDetails->max_length;
                            if (!is_string($attributeValue) || empty(trim($attributeValue))) {
                                array_push($invalidFieldErrors, $attributeDetails->CostTypeAttributeName . ' format');
                            } elseif (strlen($attributeValue) > $maxLength) {
                                array_push($invalidLengthErrors, __('message.length_should_not_be_more_then', [
                                    'name' => $attributeDetails->CostTypeAttributeName,
                                    'value' => $maxLength
                                ]));
                            }
                        }
                        // DateTime Validation
                        if ($attributeDetails->DataType == 'DateTime') {
                            $formatDyna = validateDate($attributeValue, $dateFormat->Format);
                            if (!empty($attributeValue) && !$formatDyna) {
                                array_push($invalidFieldErrors, $attributeDetails->CostTypeAttributeName . ' format');
                            }
                        }
                    }
                }

                if (isset($data['WarrantyEndDt']) && $data['WarrantyEndDt']) {
                    $format = validateDate($data['WarrantyEndDt'], $dateFormat->Format);
                    if (!empty($data['WarrantyEndDt']) && !$format) {
                        array_push($invalidFieldErrors, 'Warranty end date format');
                    }
                }

                if (isset($data['PurchaseDt']) && $data['PurchaseDt']) {
                    $format = validateDate($data['PurchaseDt'], $dateFormat->Format);
                    if (!empty($data['PurchaseDt']) && !$format) {
                        array_push($invalidFieldErrors, 'Purchase date format');
                    }
                }
                if (isset($data['RenewalDate']) && $data['RenewalDate']) {
                    $format = validateDate($data['RenewalDate'], $dateFormat->Format);
                    if (!empty($data['RenewalDate']) && !$format) {
                        array_push($invalidFieldErrors, 'Renewal date format');
                    }
                }
                if (isset($data['FirstPaymentDate']) && $data['FirstPaymentDate']) {
                    $format = validateDate($data['FirstPaymentDate'], $dateFormat->Format);
                    if (!empty($data['FirstPaymentDate']) && !$format) {
                        array_push($invalidFieldErrors, 'First Payment date format');
                    }
                }
                if (isset($data['LastPaymentDate']) && $data['LastPaymentDate']) {
                    $format = validateDate($data['LastPaymentDate'], $dateFormat->Format);
                    if (!empty($data['LastPaymentDate']) && !$format) {
                        array_push($invalidFieldErrors, 'Last Payment date format');
                    }
                }
                /**
                 * add validation warning on renewal date, first payment date and last payment date
                 */
                if (!isset($data['RenewalDate']) || (isset($data['RenewalDate']) && !$data['RenewalDate'])) {
                    array_push($requiredWarnings, 'Renewal date');
                }
                if (!isset($data['FirstPaymentDate']) || (isset($data['FirstPaymentDate']) && !$data['FirstPaymentDate'])) {
                    array_push($requiredWarnings, 'First Payment date');
                }
                if (
                    (isset($data['CostType']) && $data['CostType']) &&
                    (!isset($data['LastPaymentDate']) ||
                        (isset($data['LastPaymentDate']) && !$data['LastPaymentDate']))
                ) {
                    array_push($requiredWarnings, 'Last Payment date');
                }

                if (!isset($data['CostType']) || (isset($data['CostType']) && !$data['CostType'])) {
                    array_push($requiredWarnings, 'Cost type');
                } else {
                    $costType = $costTypeViewCollection->where('TechTypesId', $brandProductMaster?->TechTypesId)
                        ->pluck('CostTypeId', 'CostTypeName')->toArray();
                    if (!in_array($data['CostType'], array_keys($costType))) {
                        array_push($invalidFieldErrors, 'Cost type');
                    } else {
                        $costTypeId = $costType[$data['CostType']] ?? '';
                    }
                }
                if (!isset($data['PaymentType']) || (isset($data['PaymentType']) && !$data['PaymentType'])) {
                    array_push($requiredWarnings, PaymentType::ATTRIBUTE);
                } else {
                    $paymentTypesDetails = $paymentAttributesCollection
                        ->where('TechTypesId', $brandProductMaster?->TechTypesId)
                        ->when($costTypeId && array_key_exists($data['CostType'], $costType), function ($query) use ($costTypeId) {
                            return $query->where('CostTypeId', $costTypeId);
                        })->pluck('PaymentTypeId', 'PaymentTypeName')->toArray();
                    if (!empty($paymentTypesDetails) && !in_array($data['PaymentType'], array_keys($paymentTypesDetails))) {
                        $types = implode(', ', array_keys($paymentTypesDetails));
                        array_push(
                            $validationError,
                            __(
                                'message.invalid_please_enter_valid',
                                [
                                    'name' => PaymentType::ATTRIBUTE,
                                    'attribute' => PaymentType::ATTRIBUTE,
                                    'type' => $types
                                ]
                            )
                        );
                    } else {
                        $paymentTypeId = $paymentTypesDetails[$data['PaymentType']] ?? '';
                    }
                }
                if (!isset($data['PaymentPeriod']) || (isset($data['PaymentPeriod']) && !$data['PaymentPeriod'])) {
                    array_push($requiredWarnings, 'Payment period');
                } else {
                    $paymentPeriods = $paymentPeriodCollection
                        ->where('TechTypesId', $brandProductMaster?->TechTypesId)
                        ->when($costTypeId && in_array($data['CostType'], array_keys($costType)), function ($query) use ($costTypeId) {
                            return $query->where('CostTypeId', $costTypeId);
                        })
                        ->when($paymentTypeId && in_array($data['PaymentType'], array_keys($paymentTypesDetails)), function ($query) use ($paymentTypeId) {
                            return $query->where('PaymentTypeId', $paymentTypeId);
                        })
                        ->pluck('PaymentTypeId', 'PaymentPeriodName')
                        ->toArray();
                    if (
                        !empty($paymentPeriods) &&
                        !in_array($data['PaymentPeriod'], array_keys($paymentPeriods))
                    ) {
                        $types = implode(', ', array_keys($paymentPeriods));
                        array_push(
                            $validationError,
                            __(
                                'message.invalid_please_enter_valid',
                                [
                                    'name' => PaymentPeriod::ATTRIBUTE,
                                    'attribute' => PaymentPeriod::ATTRIBUTE,
                                    'type' => $types
                                ]
                            )
                        );
                    }
                }

                if (isset($data['CostCenter']) && strlen($data['CostCenter']) > 50) {
                    $error = __('message.length_should_not_be_more_then', ['name' => 'Cost Center', 'value' => '50']);
                    array_push($invalidLengthErrors, $error);
                }

                if (isset($data['PurchaseOrderNo']) && strlen($data['PurchaseOrderNo']) > 125) {
                    $error = __('message.length_should_not_be_more_then', ['name' => 'Order No', 'value' => '125']);
                    array_push($invalidLengthErrors, $error);
                }

                if (isset($data['Comment']) && strlen($data['Comment']) > DEFAULT_LENGTH_FOR_ASSET_COMMENT) {
                    $error = __('message.length_should_not_be_more_then', ['name' => 'Comment', 'value' => DEFAULT_LENGTH_FOR_ASSET_COMMENT]);
                    array_push($invalidLengthErrors, $error);
                }
                if (isset($data['TECHDYNA_10']) && isset($data['TECHDYNA_11'])) {
                    $contractDateValidation = validateContractDate(
                        $data['TECHDYNA_10'],
                        $data['TECHDYNA_11'],
                        $dateFormat->Format
                    );
                    if ($contractDateValidation !== null) {
                        array_push($validationError, $contractDateValidation);
                    }
                }
                if ($request['Upload']) {
                    $data['Upload'] = __('message.upload_prepared');
                    $data['Validation'] = "";
                    $data['BrandProductId'] = $brandProductMaster?->BrandProductId;
                } else {
                    if (count($requiredFieldErrors)) {
                        $isAnyError = false;
                        array_push($validationError, __('message.combined_required_field_validation', ['name' => implode(', ', $requiredFieldErrors)]));
                    }
                    if (count($invalidFieldErrors)) {
                        $isAnyError = false;
                        array_push($validationError, __('message.is_invalid', ['name' => implode(', ', $invalidFieldErrors)]));
                    }
                    if (count($alreadyExistsErrors)) {
                        $isAnyError = false;
                        array_push($validationError, __('message.already_exists', ['name' => implode(', ', $alreadyExistsErrors)]));
                    }
                    if (count($invalidLengthErrors)) {
                        $isAnyError = false;
                        array_push($validationError, implode(', ', $invalidLengthErrors));
                    }
                    if (count($inactiveErrors)) {
                        $isAnyError = false;
                        array_push($validationError, __('message.is_inactive', ['name' => implode(', ', $inactiveErrors)]));
                    }
                    if (count($requiredWarnings)) {
                        $isAnyError = false;
                        array_push($validationWarning, __('message.warnings_field_validation', ['name' => implode(', ', $requiredWarnings)]));
                    }
                    $data['ValidationError'] = implode(', ', $validationError);
                    $data['ValidationWarning'] = implode(', ', $validationWarning);
                    array_push($response, $data);
                }
            }
            return [
                'response' => $response,
                'upload' => $isAnyError
            ];
        } catch (Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }

    private function insertBulkAssets(Object $data): JsonResponse {
        try {
            // Step 1: Prepare common metadata
            $now = getUTCTimestamp();
            $uuid = (string) Str::uuid(); // Unique batch ID if needed for tracking

            $userClientDetails = self::getUserClientDetails($data);
            $createdByUpdatedBy = self::getCreatedByUpdatedBy($data);

            $assetCount = count($data->Data);
            $user = $userClientDetails['User'];
            $clientId = $userClientDetails['ClientId'];

            // Step 2: Get the last AssetId after reserving 'n' new asset IDs for bulk insert
            $latestAssetId = self::getAssetId($data, $user, $clientId, '', $assetCount);
            if (gettype($latestAssetId) !== 'string') {
                $trackerTableArray['Status'] = FAILED;
                $this->technologyRepository->manageBulkUploadTrackerTable([
                    'BatchUUID' => $uuid
                ], $trackerTableArray);
                $this->insertLogs("error", "Invalid AssetId format", ['AssetId' => $latestAssetId]);
                throw new CustomException('Invalid AssetId format.', Response::HTTP_BAD_REQUEST);
            }

            // Step 3: Calculate the starting incremental number for this batch
            $assetIdStartNumber = $this->getAssetIdStartCount($latestAssetId, $assetCount);

            // Step 4: Update the metadata in the tracker table
            // Initial status - IN_PROGRESS
            $trackerTableArray = [
                'ClientId' => $clientId,
                'TotalRecords' => $assetCount,
                'Status' => IN_PROGRESS,
                'CreatedBy' => $createdByUpdatedBy['CreatedBy'],
                'UpdatedBy' => $createdByUpdatedBy['UpdatedBy']
            ];
            $this->technologyRepository->manageBulkUploadTrackerTable([
                'BatchUUID' => $uuid
            ], $trackerTableArray);

            // Step 5: Preload required reference data
            $techAttributesTableCache = $this->technologyRepository->techAttributesTable()->get();
            $costTypeAttributeTableCache = $this->technologyRepository
                ->costTypeAttributeTable(['CostTypeAttributeId', 'DataType'])
                ->where('DataType', 'DateTime')
                ->get();

            // Step 6: Prepare insert arrays
            $itemTechData = [];
            $techCostData = [];
            $itemTechLogsData = [];
            $itemTechHierarchyData = [];
            $itemTechAttributesData = [];

            $assets = $data->Data;
            foreach ($assets as $index => $item) {
                $finalAssetId = $this->determineAssetId($item, $clientId, $assetIdStartNumber, $index);
                $assets[$index]['AssetId'] = $finalAssetId;

                $budgetValue = $item['BudgetPaymentValue'] ?? null;
                $actualValue = $item['LastActualPaymentValue'] ?? null;

                // Shared audit info
                $audit = [
                    'CreatedBy' => $createdByUpdatedBy['CreatedBy'],
                    'UpdatedBy' => $createdByUpdatedBy['UpdatedBy'],
                    'CreatedAt' => $now,
                    'UpdatedAt' => $now,
                ];

                // Prepare ItemTech table data
                $itemTechData[] = array_merge([
                    'BatchId'          => $uuid,
                    'ClientId'          => $clientId,
                    'BrandProductId'    => $item['BrandProductId'] ?? null,
                    'BrandId'           => $item['BrandId'] ?? null,
                    'TechTypesId'       => $item['TechTypesId'] ?? null,
                    'TechGroupId'       => $item['TechGroupId'] ?? null,
                    'AssetId'           => $finalAssetId,
                    'PurchaseOrderNo'   => $item['PurchaseOrderNo'] ?? null,
                    'PurchaseDt'        => $item['PurchaseDt'] ?? null,
                    'WarrantyEndDt'     => $item['WarrantyEndDt'] ?? null,
                    'LifeCycleStatusId' => $item['LifeCycleStatusId'] ?? null,
                    'StatusChangeDt'    => $item['StatusChangeDt'] ?? null,
                    'AddressBookId'     => $item['AddressBookId'] ?? null,
                    'DepartmentId'      => $item['DepartmentId'] ?? null,
                    'ItemAssignedId'    => $item['ItemAssignedId'] ?? null,
                    'Comment'           => $item['ItemAssignedId'] ?? null,
                    'SupplierId'        => $item['SupplierId'] ?? null,
                    'SupportPartnerId'  => $item['SupportPartnerId'] ?? null,
                    'CostCenter'        => $item['CostCenter'] ?? null,
                    'ItemTechStatus'    => $item['ItemTechStatus'] ?? ACTIVE,
                ], $audit);

                // Prepare TechCost table data
                $techCostData[] = [
                    'ClientId'                => $clientId,
                    'BatchId'                 => $finalAssetId,
                    'CostTypeId'              => $item['CostTypeId'] ?? null,
                    'PaymentTypeId'           => $item['PaymentTypeId'] ?? null,
                    'PaymentPeriodId'         => $item['PaymentPeriodId'] ?? null,
                    'FirstPaymentDate'        => $item['FirstPaymentDate'] ?? null,
                    'LastPaymentDate'         => $item['LastPaymentDate'] ?? null,
                    'BudgetPaymentValue'      => $budgetValue ? (float) str_replace(',', '', $budgetValue) : null,
                    'LastActualPaymentValue'  => $actualValue ? (float) str_replace(',', '', $actualValue) : null,
                    'ActualPaymentCurrencyID' => $item['ActualPaymentCurrencyID'] ?? null,
                    'BudgetCurrencyID'        => $item['BudgetCurrencyID'] ?? null,
                    'RenewalDate'             => $item['RenewalDate'] ?? null,
                    'PaymentPartnerId'        => $item['PaymentPartnerId'] ?? null,
                    'Status'                  => ACTIVE,
                ];
            }


            // Database transaction start
            DB::beginTransaction();

            // -- Step 6: Bulk insert into ItemTech
            $this->technologyRepository->saveItemTechData($itemTechData);
            $this->technologyRepository->saveTechCostData($techCostData);

            // Step 7: Retrieve inserted ItemTechIds and TechCostIds
            $insertedItemTechIds = $this->technologyRepository->getItemTechTable(['BatchId' => $uuid])
                ->pluck('ItemTechId', 'AssetId');
            $insertedTechCostIds = $this->technologyRepository->getTechCostTable(['BatchId' => $uuid])
                ->pluck('TechCostId', 'BatchId');

            // Step 8: Loop again for related child tables
            foreach ($assets as $index => $item) {
                $currentObjectAssetId = $item['AssetId'];
                $itemTechId = $insertedItemTechIds[$currentObjectAssetId] ?? null;

                if (isset($itemTechId)) {

                    // Prepare ItemTech Logs Data
                    $itemTechLogsData[] = [
                        'ItemTechId' => $itemTechId,
                        'AreaChanged' => 'Created At',
                        'ItemTechStatus' => $item['LifeCycleStatusId'],
                        'Comment' => $item['Comment'] ?? null,
                        'UpdatedBy' => $createdByUpdatedBy['UpdatedBy'],
                        'UpdatedAt' => $now,
                        'OldValue' => null,
                        'OldEntityId' => null,
                        'NewValue' => $now,
                        'NewEntityId' => null,
                        'AssignedTo' => $item['ItemAssignedId'],
                        'Department' => '',
                        'IsUpdate' => '1'
                    ];

                    // Prepare ItemTech Hierarchy Data
                    $itemTechHierarchyData[] = [
                        'ClientId' => $clientId,
                        'ItemTechParentId' => null,
                        'ItemTechChildId' => $itemTechId,
                        'CreatedBy' => $createdByUpdatedBy['CreatedBy'],
                        'UpdatedBy' => $createdByUpdatedBy['UpdatedBy'],
                        'ItemTechHierarchyStatus' => ACTIVE
                    ];

                    // Prepare Tech Attributes Data
                    $itemTechAttributesData = array_merge(
                        $itemTechAttributesData,
                        $this->prepareTechAttributesData($item, $itemTechId, $currentObjectAssetId, $techAttributesTableCache, $now)
                    );
                }
            }

            // Bulk insert for child tables
            $this->technologyRepository->saveItemTechLogData($itemTechLogsData);
            $this->technologyRepository->saveItemTechHierarchyData($itemTechHierarchyData);
            $this->technologyRepository->saveItemTechAttributesData($itemTechAttributesData);

            DB::commit();
            return response()->json([
                'message' => 'Bulk upload successful',
                'total_assets' => $assetCount,
                'starting_asset_number' => $assetIdStartNumber,
                'latest_asset_id' => $latestAssetId,
            ]);
        } catch (Exception $e) {
            DB::rollBack();
            $trackerTableArray['Status'] = FAILED;
            $this->technologyRepository->manageBulkUploadTrackerTable([
                'BatchUUID' => $uuid
            ], $trackerTableArray);
            $this->insertLogs("error", "Bulk asset upload failed", ['error' => $e->getMessage()]);
            return response()->json(['message' => 'Bulk upload failed', 'error' => $e->getMessage()], 500);
        }
    }

    private function getAssetIdStartCount(string $latestAssetId, int $bulkCount): int {
        if (!Str::contains($latestAssetId, '-')) {
            $this->insertLogs("error", "Invalid AssetId format", ['AssetId' => $latestAssetId]);
            throw new \InvalidArgumentException("Invalid AssetId format: {$latestAssetId}");
        }

        $latestCount = (int) Str::after($latestAssetId, '-');

        return $latestCount - $bulkCount + 1;
    }

    private function determineAssetId($item, $clientId, $assetIdStartNumber, $index): string {
        if (isset($item->AssetId) && $item->AssetId) {
            return (string) $item->AssetId;
        }
        $sequentialId = $assetIdStartNumber + $index;
        return "{$clientId}-{$sequentialId}";
    }

    private function prepareTechAttributesData(array $item, int $itemTechId, string $assetId, $techAttributesTableCache, string $now): array {
        $attributesData = [];

        $dynaKeys = preg_grep('/^DYNA_/', array_keys($item));

        foreach ($dynaKeys as $key) {
            $attributeId = str_replace('DYNA_', '', $key);
            $value = $item[$key] ?? null;

            $attributeDetail = $techAttributesTableCache->firstWhere('TechAttributesId', $attributeId);

            if (!$attributeDetail) {
                $this->insertLogs('error', "TechAttribute not found for ID: {$attributeId}", [
                    'AssetId'      => $assetId,
                    'AttributeKey' => $key,
                ]);
                throw new CustomException("TechAttribute not found for ID: {$attributeId}");
            }

            $attributesData[] = [
                'ItemTechId'         => $itemTechId,
                'AttributeId'        => $attributeId,
                'TechAttributeValue' => $value,
                'UnitOfMeasure'      => $attributeDetail->UnitOfMeasure,
                'CreatedAt'          => $now,
                'UpdatedAt'          => $now,
            ];
        }

        return $attributesData;
    }
}
