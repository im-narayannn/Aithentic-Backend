<?php

namespace App\Services\Traits\v8;

use App\Exceptions\CustomException;
use App\Models\Clients\Client;
use App\Models\MetadataAssets\AssetValidationMessage;
use App\Models\MetadataAssets\MetaDataAssetTemp;
use App\Models\MetadataAssets\MetaDataValidationMessageLink;
use App\Models\Technology\PaymentPeriod;
use App\Models\Technology\PaymentType;
use App\Repository\MetaDataAssetTempRepository;
use App\Repository\User\UserRepository;
use App\Services\v8\Technology;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

trait ValidateBulkUploadFileTrait {
    use TechnologyBulkAssetTraits;

    private array $existingMessages = [];
    private array $newMessagesToInsert = [];
    private array $messageLinkRows = [];

    private function validateAssets($data, $clientId, $userId) {
        try {
            $userRepository = new UserRepository();
            $user = $userRepository->getUserById($userId);
            $assetConfig = $user->userClientLink->userClient->AssetIdConfig;
            Log::channel(BULK_FILE_UPLOAD)->info('Validating assets data', [
                'clientId' => $clientId,
                'userId' => $userId,
                'assetConfig' => $assetConfig
            ]);
            $startTime = microtime(true);
            $processedPayload = $this->transformRequestData($data);
            $endTime = microtime(true);
            $timeTaken = $endTime - $startTime;
            Log::channel(BULK_FILE_UPLOAD)->info('Time taken to transform request data (seconds): ' . $timeTaken);
            return $this->validateAssetsData(
                $data,
                $processedPayload,
                $assetConfig,
                $clientId,
                $user
            );
        } catch (\Exception $e) {
            throw new CustomException('Error validating assets: ' . $e->getMessage());
        }
    }

    private function transformRequestData($data) {
        try {
            // Wrap in a collection
            $col = collect($data);

            $serialNumbers = $col->map(fn($item) => json_decode($item['DynamicAttributes'], true)['Serial Number'] ?? null)
            ->filter(fn($sn) => !is_null($sn) && $sn !== '')
            ->unique()
            ->values()
            ->all();
            //Get all unique Brands
            $uniqueBrands = $col->pluck('Brand')->unique()->values()->all();
            $uniqueProducts = $col->pluck('Product')->unique()->values()->all();
            $uniqueSuppliers = $col->pluck('Supplier')->unique()->values()->all();
            $uniqueSupportPartners = $col->pluck('SupportPartner')->unique()->values()->all();
            $uniqueStatus = $col->pluck('LifeCycleStatus')->unique()->values()->all();
            $uniqueAssetIds = $col->pluck('AssetId')->unique()->values()->all();
            $uniqueAssignees = $col->pluck('AssignTo')->unique()->values()->all();
            $uniqueLocationNames = $col->pluck('LocationName')->unique()->values()->all();
            $uniqueDepartmentNames = $col->pluck('DepartmentName')->unique()->values()->all();
            $uniqueBudgetCurrency = $col->pluck('BudgetCurrency')->unique()->values()->all();
            $uniqueActualCurrency = $col->pluck('ActualCurrency')->unique()->values()->all();

            return [
                'uniqueBrands' => $uniqueBrands,
                'uniqueProducts' => $uniqueProducts,
                'uniqueSuppliers' => $uniqueSuppliers,
                'uniqueSupportPartners' => $uniqueSupportPartners,
                'uniqueStatus' => $uniqueStatus,
                'uniqueAssetIds' => $uniqueAssetIds,
                'uniqueAssignees' => $uniqueAssignees,
                'uniqueLocationNames' => $uniqueLocationNames,
                'uniqueDepartmentNames' => $uniqueDepartmentNames,
                'uniqueBudgetCurrency' => $uniqueBudgetCurrency,
                'uniqueActualCurrency' => $uniqueActualCurrency,
                'serialNumbers' => $serialNumbers,
            ];
        } catch (\Exception $e) {
            Log::channel(BULK_FILE_UPLOAD)->error('Error transforming request data: ' . $e->getMessage());
        }
    }

    private function validateAssetsData($data, $processedPayload, $assetConfig, $clientId, $user)
    {
        try {
            $metaAssetTempRepo = new MetaDataAssetTempRepository();
            $startPrepareCollections = microtime(true);
            $collections = $this->prepareCollections($processedPayload, $clientId, $user);
            $endPrepareCollections = microtime(true);
            $timeTakenPrepareCollections = $endPrepareCollections - $startPrepareCollections;
            Log::channel(BULK_FILE_UPLOAD)->info('Time taken to prepare collections (seconds): ' . $timeTakenPrepareCollections);

            $techTypeGroups = $collections['brandProductCollection']
                ->map(fn ($item) => [
                    'TechType' => $item->TechType,
                    'GroupName' => $item->GroupName,
                ])
                ->unique()
                ->values();
            $productAttributeCollection = [];
            foreach ($techTypeGroups as $techTypeGroup) {
                $productAttributeCollection[$techTypeGroup['TechType'] . '-' . $techTypeGroup['GroupName']] = Technology::getProductAttributes((object) $techTypeGroup);
            }
            $collections['productAttributeCollection'] = $productAttributeCollection;
            $uniqueAssetIds = [];

            // Initialize bulk handler
            $this->initBulkValidationHandler();

            $validationStartTime = microtime(true);
            foreach ($data as $row) {
                $context = [
                    'row' => $row,
                    'user' => $user,
                    'assetConfig' => $assetConfig,
                    'uniqueAssetIds' => &$uniqueAssetIds,
                    'collections' => $collections,
                    'errors' => [
                        'requiredFieldErrors' => [],
                        'invalidFieldErrors' => [],
                        'alreadyExistsErrors' => [],
                        'inactiveErrors' => [],
                        'invalidLengthErrors' => [],
                        'requiredWarnings' => [],
                        'invalidAttributeErrors' => [],
                        'invalidAttributeWarnings' => [],
                    ],
                    'ids' => [
                        'paymentTypeId' => '',
                        'costTypeId' => '',
                    ],
                    'techTypeGroup' => '',
                    'validationStatus' => 'Valid'
                ];

                $this->validateBrand($context);
                $this->validateProduct($context);
                $this->validateSupplier($context);
                $this->validateSupportPartner($context);
                $this->validateAssetId($context);
                $this->validateLifeCycleStatus($context);
                $this->validatePaymentValues($context);
                $this->validateCurrencies($context);
                $this->validateCostCenter($context);
                $this->validateLocation($context);
                $this->validateDepartment($context);
                $this->validateAssignTo($context);
                $this->validateCostType($context);
                $this->validatePaymentType($context);
                $this->validatePaymentPeriod($context);
                $this->validateLengths($context);
                $this->validateTechTypeAttributes($context);
                $this->validateCostTypeAttributes($context);

                $errors = $context['errors'];
                // Collect errors to bulk handler
                $this->collectValidationMessagesBulk($row, $user, $errors);

                // Collect MetaDataAssetTemp updates for bulk operation
                $metaAssetTempUpdates[] = [
                    'MetaDataAssetTempId' => $row['MetaDataAssetTempId'],
                    'Status' => MetaDataAssetTemp::STATUS_VALIDATED,
                    'ValidationStatus' => $context['validationStatus'],
                ];
            }
            $validationEndTime = microtime(true);
            $validationTimeTaken = $validationEndTime - $validationStartTime;
            Log::channel(BULK_FILE_UPLOAD)->info('Time taken to validate assets data (seconds): ' . $validationTimeTaken);

            // Bulk update MetaDataAssetTemp
            $updateMetaDataTempStartTime = microtime(true);
            $metaAssetTempRepo->bulkUpdateMetaDataTemp($metaAssetTempUpdates);
            $updateMetaDataTempEndTime = microtime(true);
            $updateMetaDataTempTimeTaken = $updateMetaDataTempEndTime - $updateMetaDataTempStartTime;
            Log::channel(BULK_FILE_UPLOAD)->info('Time taken to bulk update MetaDataAssetTemp (seconds): ' . $updateMetaDataTempTimeTaken);

            // Final bulk inserts
            $messageInsertionStartTime = microtime(true);
            $this->flushBulkValidationMessages();
            $messageInsertionEndTime = microtime(true);
            $messageInsertionTimeTaken = $messageInsertionEndTime - $messageInsertionStartTime;
            Log::channel(BULK_FILE_UPLOAD)->info('Time taken to insert validation messages (seconds): ' . $messageInsertionTimeTaken);

            return true;
        } catch (\Exception $e) {
            Log::channel(BULK_FILE_UPLOAD)->error('Error validating assets data: ' . $e->getMessage());
            throw new CustomException('Error validating assets data: ' . $e->getMessage());
        }
    }

    private function prepareCollections($processedPayload, $clientId, $user)
    {
        return [
            'brandCollection' => $this->getBrandTable($processedPayload['uniqueBrands']),
            'brandProductCollection' => $this->getBrandProductMasterTable($processedPayload['uniqueBrands'], $processedPayload['uniqueProducts']),
            'partnerCollection' => $this->getPartnerTable($clientId, $processedPayload['uniqueSuppliers'], $processedPayload['uniqueSupportPartners']),
            'itemTechCollection' => $this->getItemTechTable($clientId, $processedPayload['uniqueAssetIds']),
            'lifeCycleStatusCollection' => $this->getLifeCycleStatusTable($processedPayload['uniqueStatus']),
            'currencyCollection' => $this->getCurrencyTable($processedPayload['uniqueBudgetCurrency'], $processedPayload['uniqueActualCurrency']),
            'departmentCollection' => $this->getDepartmentTable($clientId, $processedPayload['uniqueDepartmentNames']),
            'getSerialNumberCollection' => $this->getItemTechAttributes($clientId, $processedPayload['serialNumbers']),
            'costTypeAttributeCollection' => $this->getCostTypeAttributeTable(),
            'costTypeViewCollection' => $this->getCostTypeView(),
            'paymentPeriodCollection' => $this->getPaymentPeriod(),
            'paymentAttributesCollection' => $this->fetchPaymentTypeAccCostType(),
            'locationCollection' => $this->getClientLocations($processedPayload['uniqueLocationNames'], $user),
            'assignees' => $this->getClientAssigness($clientId),
        ];
    }

    private function validateBrand(&$context) {
        $row = $context['row'];
        $errors = &$context['errors'];
        $brandCollection = $context['collections']['brandCollection'];

        if (empty($row['Brand'])) {
            $errors['requiredFieldErrors']['Brand'] = 'Brand';
            $context['validationStatus'] = 'Invalid';
        } else {
            if ($brandCollection->where('BrandName', $row['Brand'])->isEmpty()) {
                $errors['invalidFieldErrors']['Brand'] = 'Brand';
                $context['validationStatus'] = 'Invalid';
            }
        }
    }

    private function validateProduct(&$context) {
        $row = $context['row'];
        $errors = &$context['errors'];
        $brandProductCollection = $context['collections']['brandProductCollection'];

        if (empty($row['Product'])) {
            $errors['requiredFieldErrors']['Product'] = 'Product';
            $context['brandProductMaster'] = null;
            $context['validationStatus'] = 'Invalid';
        } else {
            $brandProductMaster = $brandProductCollection->where('BrandName', $row['Brand'])
                ->where('ProductId', $row['Product'])->first();
            $context['techTypeGroup'] = $brandProductMaster?->TechType . '-' . $brandProductMaster?->GroupName;
            $context['brandProductMaster'] = $brandProductMaster;
            if (!$brandProductMaster) {
                $errors['invalidFieldErrors']['Product'] = 'Product';
                $context['validationStatus'] = 'Invalid';
            }
        }
    }

    private function validateSupplier(&$context) {
        $row = $context['row'];
        $errors = &$context['errors'];
        $partnerCollection = $context['collections']['partnerCollection'];

        if (empty($row['Supplier'])) {
            $errors['requiredWarnings'][] = 'Supplier';
        } else {
            $value = $partnerCollection->where('CompanyName', $row['Supplier'])->first();
            if (!$value) {
                $errors['invalidFieldErrors']['Supplier'] = 'Supplier';
                $context['validationStatus'] = 'Invalid';
            } else {
                if ($value->Status != ACTIVE) {
                    $errors['inactiveErrors']['Supplier'] = 'Supplier';
                }
            }
        }
    }

    private function validateSupportPartner(&$context) {
        $row = $context['row'];
        $errors = &$context['errors'];
        $partnerCollection = $context['collections']['partnerCollection'];

        if (empty($row['SupportPartner'])) {
            $errors['requiredWarnings']['SupportPartner'] = SUPPORT_PARTNER;
        } else {
            $value = $partnerCollection->where('CompanyName', $row['SupportPartner'])->first();
            if (!$value) {
                $errors['invalidFieldErrors']['SupportPartner'] = SUPPORT_PARTNER;
                $context['validationStatus'] = 'Invalid';
            } else {
                if ($value->Status != ACTIVE) {
                    $errors['inactiveErrors']['SupportPartner'] = SUPPORT_PARTNER;
                }
            }
        }
    }

    private function validateAssetId(&$context) {
        $row = $context['row'];
        $errors = &$context['errors'];
        $uniqueAssetIds = &$context['uniqueAssetIds'];
        $itemTechCollection = $context['collections']['itemTechCollection'];
        $assetConfig = $context['assetConfig'];
        $assetIdName = 'Asset Id';

        if (!empty($row['AssetId'])) {
            $value = $itemTechCollection->where('AssetId', $row['AssetId'])->first();
            if (in_array($row['AssetId'], $uniqueAssetIds) || $value) {
                $errors['alreadyExistsErrors']['AssetId'] = $assetIdName;
                $context['validationStatus'] = 'Invalid';
            }
            if (strlen($row['AssetId']) > 200) {
                $error = __('message.length_should_not_be_more_then', ['name' => $assetIdName, 'value' => '200']);
                $errors['invalidLengthErrors'][] = ['error' => $error, 'field' => 'AssetId'];
                $context['validationStatus'] = 'Invalid';
            }
            $uniqueAssetIds[] = $row['AssetId'];
        } else {
            if ($assetConfig == Client::COMPLETE) {
                $errors['requiredFieldErrors']['AssetId'] = $assetIdName;
                $context['validationStatus'] = 'Invalid';
            }
        }
    }

    private function validateLifeCycleStatus(&$context) {
        $row = $context['row'];
        $errors = &$context['errors'];
        $lifeCycleStatusCollection = $context['collections']['lifeCycleStatusCollection'];

        if (!empty($row['LifeCycleStatus'])) {
            $value = $lifeCycleStatusCollection->where('LifeCycleStatusName', $row['LifeCycleStatus'])->first();
            if (!$value) {
                $errors['invalidFieldErrors']['LifeCycleStatus'] = 'Status';
                $context['validationStatus'] = 'Invalid';
            }
        } else {
            $errors['requiredFieldErrors']['LifeCycleStatus'] = 'Status';
            $context['validationStatus'] = 'Invalid';
        }
    }

    private function validatePaymentValues(&$context) {
        $row = $context['row'];
        $validationStatus = &$context['validationStatus'];

        $invalidFieldErrors = &$context['errors']['invalidFieldErrors'];
        $invalidLengthErrors = &$context['errors']['invalidLengthErrors'];
        $validationStatus = &$context['validationStatus'];

        if (!empty($row['BudgetPaymentValue'])) {
            $this->validateBudgetPaymentValue(
                'Budget payment value',
                'BudgetPaymentValue',
                $row['BudgetPaymentValue'],
                $invalidFieldErrors,
                $invalidLengthErrors,
                $validationStatus
            );
        }

        if (!empty($row['ActualPaymentValue'])) {
            $this->validateBudgetPaymentValue(
                'Actual payment value',
                'ActualPaymentValue',
                $row['ActualPaymentValue'],
                $invalidFieldErrors,
                $invalidLengthErrors,
                $validationStatus
            );
        }
    }

    private function validateBudgetPaymentValue($fieldName, $column, $value, &$invalidFieldErrors, &$invalidLengthErrors, &$validationStatus) {
        if (!is_numeric($value)) {
            $invalidFieldErrors[$column] = $fieldName;
            $validationStatus = 'Invalid';
        } else {
            $value = (string)$value;
            $decimalPosition = strpos($value, '.');
            $length = $decimalPosition ? 12 : 10;

            // Check if there's a trailing decimal point without digits
            if ($decimalPosition && strlen(substr($value, $decimalPosition + 1)) === 0) {
                array_push($invalidFieldErrors, $fieldName);
                $validationStatus = 'Invalid';
            }

            // Remove decimal point for length check
            $value = str_replace('.', '', $value);

            // Check if the length exceeds the allowed limit
            if (strlen($value) > $length) {
                $error = __(
                    'message.length_should_not_be_more_then',
                    ['name' => $fieldName, 'value' => $length]
                );
                $validationStatus = 'Invalid';
                $invalidLengthErrors[] = ['error' => $error, 'field' => $column];
            }
        }
    }

    private function validateCurrencies(&$context) {
        $row = $context['row'];
        $errors = &$context['errors'];
        $currencyCollection = $context['collections']['currencyCollection'];

        if (!empty($row['BudgetCurrency'])) {
            $currencyCode = $currencyCollection->where('CurrencyCode', strtoupper($row['BudgetCurrency']))->first();
            if (!$currencyCode) {
                $errors['invalidFieldErrors']['BudgetCurrency'] = 'Budget currency format';
                $context['validationStatus'] = 'Invalid';
            }
        } else {
            $errors['requiredWarnings']['BudgetCurrency'] = 'Budget currency format';
        }

        if (!empty($row['ActualCurrency'])) {
            $currencyCode = $currencyCollection->where('CurrencyCode', strtoupper($row['ActualCurrency']))->count();
            if (!$currencyCode) {
                $errors['invalidFieldErrors']['ActualCurrency'] = 'Actual currency format';
                $context['validationStatus'] = 'Invalid';
            }
        } else {
            $errors['requiredWarnings']['ActualCurrency'] = 'Actual currency format';
        }
    }

    private function validateCostCenter(&$context) {
        $row = $context['row'];
        $errors = &$context['errors'];

        if (empty($row['CostCenter'])) {
            $errors['requiredWarnings']['CostCenter'] = COST_CENTER;
        }
        if (!empty($row['CostCenter']) && strlen($row['CostCenter']) > 50) {
            $error = __('message.length_should_not_be_more_then', ['name' => COST_CENTER, 'value' => '50']);
            $errors['invalidLengthErrors'][] = ['error' => $error, 'field' => 'CostCenter'];
            $context['validationStatus'] = 'Invalid';
        }
    }

    private function validateLocation(&$context) {
        $row = $context['row'];
        $errors = &$context['errors'];
        $locationCollection = $context['collections']['locationCollection'];

        if (!empty($row['LocationName'])) {
            $location = $locationCollection->where('LocationTypeName', $row['LocationName'])->first();
            if (!$location) {
                $errors['invalidFieldErrors']['LocationName'] = 'Location';
                $context['validationStatus'] = 'Invalid';
            }
        } else {
            $errors['requiredFieldErrors']['LocationName'] = 'Location';
            $context['validationStatus'] = 'Invalid';
        }
    }

    private function validateDepartment(&$context) {
        $row = $context['row'];
        $errors = &$context['errors'];
        $departmentCollection = $context['collections']['departmentCollection'];

        if (!empty($row['DepartmentName'])) {
            $department = $departmentCollection->where('DepartmentName', $row['DepartmentName'])->first();
            if (!$department) {
                $errors['invalidFieldErrors']['DepartmentName'] = 'Department';
                $context['validationStatus'] = 'Invalid';
            }
        } else {
            $errors['requiredFieldErrors']['DepartmentName'] = 'Department';
            $context['validationStatus'] = 'Invalid';
        }
    }

    private function validateAssignTo(&$context) {
        $row = $context['row'];
        $errors = &$context['errors'];

        if (empty($row['AssignTo'])) {
            $errors['requiredFieldErrors']['AssignTo'] = 'Assign To';
            $context['validationStatus'] = 'Invalid';
        } else {
            $assignee = $context['collections']['assignees']->where('AssignTo', $row['AssignTo'])->first();
            if (!$assignee) {
                $errors['invalidFieldErrors']['AssignTo'] = 'Assign To';
                $context['validationStatus'] = 'Invalid';
            }
        }
    }

    private function validateCostType(&$context) {
        $row = $context['row'];
        $errors = &$context['errors'];
        $brandProductMaster = $context['brandProductMaster'] ?? null;
        $costTypeViewCollection = $context['collections']['costTypeViewCollection'];
        $ids = &$context['ids'];

        if (empty($row['CostType'])) {
            $errors['requiredWarnings']['CostType'] = 'Cost type';
        } else {
            $costType = $costTypeViewCollection->where('TechTypesId', $brandProductMaster?->TechTypesId)
                ->pluck('CostTypeId', 'CostTypeName')->toArray();
            if (!in_array($row['CostType'], array_keys($costType))) {
                $errors['invalidFieldErrors']['CostType'] = 'Cost type';
                $context['validationStatus'] = 'Invalid';
            } else {
                $ids['costTypeId'] = $costType[$row['CostType']] ?? '';
                $context['costType'] = $costType;
            }
        }
    }

    private function validatePaymentType(&$context) {
        $row = $context['row'];
        $errors = &$context['errors'];
        $brandProductMaster = $context['brandProductMaster'] ?? null;
        $costTypeId = $context['ids']['costTypeId'] ?? '';
        $costType = $context['costType'] ?? [];
        $paymentAttributesCollection = $context['collections']['paymentAttributesCollection'];
        $ids = &$context['ids'];

        if (empty($row['PaymentType'])) {
            $errors['requiredWarnings']['PaymentType'] = PaymentType::ATTRIBUTE;
        } else {
            $paymentTypesDetails = $paymentAttributesCollection
                ->where('TechTypesId', $brandProductMaster?->TechTypesId)
                ->when($costTypeId && array_key_exists($row['CostType'], $costType), function ($query) use ($costTypeId) {
                    return $query->where('CostTypeId', $costTypeId);
                })->pluck('PaymentTypeId', 'PaymentTypeName')->toArray();
            if (!empty($paymentTypesDetails) && !in_array($row['PaymentType'], array_keys($paymentTypesDetails))) {
                $types = implode(', ', array_keys($paymentTypesDetails));
                $errors['invalidAttributeErrors'][] = [
                    'field' => 'PaymentType',
                    'error' => __('message.invalid_please_enter_valid', [
                        'name' => PaymentType::ATTRIBUTE,
                        'attribute' => PaymentType::ATTRIBUTE,
                        'type' => $types
                    ])
                ];
                $context['validationStatus'] = 'Invalid';
            } else {
                $ids['paymentTypeId'] = $paymentTypesDetails[$row['PaymentType']] ?? '';
                $context['paymentTypesDetails'] = $paymentTypesDetails;
            }
        }
    }

    private function validatePaymentPeriod(&$context) {
        $row = $context['row'];
        $errors = &$context['errors'];
        $brandProductMaster = $context['brandProductMaster'] ?? null;
        $costTypeId = $context['ids']['costTypeId'] ?? '';
        $costType = $context['costType'] ?? [];
        $paymentTypeId = $context['ids']['paymentTypeId'] ?? '';
        $paymentTypesDetails = $context['paymentTypesDetails'] ?? [];
        $paymentPeriodCollection = $context['collections']['paymentPeriodCollection'];

        if (empty($row['PaymentPeriod'])) {
            $errors['requiredWarnings']['PaymentPeriod'] = 'Payment period';
        } else {
            $paymentPeriods = $paymentPeriodCollection
                ->where('TechTypesId', $brandProductMaster?->TechTypesId)
                ->when($costTypeId && in_array($row['CostType'], array_keys($costType)), function ($query) use ($costTypeId) {
                    return $query->where('CostTypeId', $costTypeId);
                })
                ->when($paymentTypeId && in_array($row['PaymentType'], array_keys($paymentTypesDetails)), function ($query) use ($paymentTypeId) {
                    return $query->where('PaymentTypeId', $paymentTypeId);
                })
                ->pluck('PaymentTypeId', 'PaymentPeriodName')
                ->toArray();
            if (!empty($paymentPeriods) && !in_array($row['PaymentPeriod'], array_keys($paymentPeriods))) {
                $types = implode(', ', array_keys($paymentPeriods));
                $errors['invalidAttributeErrors'][] = [
                    'error' => __('message.invalid_please_enter_valid', [
                        'name' => PaymentPeriod::ATTRIBUTE,
                        'attribute' => PaymentPeriod::ATTRIBUTE,
                        'type' => $types
                    ]),
                    'field' => 'PaymentPeriod'
                ];
                $context['validationStatus'] = 'Invalid';
            }
        }
    }

    private function validateLengths(&$context) {
        $row = $context['row'];
        $errors = &$context['errors'];

        if (!empty($row['PurchaseOrderNo']) && strlen($row['PurchaseOrderNo']) > 125) {
            $error = __('message.length_should_not_be_more_then', ['name' => 'Order No', 'value' => '125']);
            $errors['invalidLengthErrors']['PurchaseOrderNo'] = ['error' => $error, 'field' => 'Order No'];
            $context['validationStatus'] = 'Invalid';
        }
        if (!empty($row['Comment']) && strlen($row['Comment']) > 250) {
            $error = __('message.length_should_not_be_more_then', ['name' => 'Comment', 'value' => '250']);
            $errors['invalidLengthErrors']['Comment'] = ['error' => $error, 'field' => 'Comment'];
            $context['validationStatus'] = 'Invalid';
        }
    }

    private function validateTechTypeAttributes(&$context) {
        $row = $context['row'];
        $errors = &$context['errors'];
        $techTypeGroup = $context['techTypeGroup'];
        $productAttributeCollection = $context['collections']['productAttributeCollection'][$techTypeGroup] ?? [];
        $serialNumberCollection = $context['collections']['getSerialNumberCollection'];
        $dynamicAttributesValues = json_decode($row['DynamicAttributes'], true);
        foreach ($productAttributeCollection as $attribute) {
            $attributeValue = $dynamicAttributesValues[$attribute->Name] ?? null;
            if (empty($attributeValue)) {
                if ($attribute->Mandatory) {
                    $errors['requiredFieldErrors'][$attribute->Name] = $attribute->Name;
                }
            } else {
                $this->validateAttributeDataType($attribute, $attributeValue, $errors);
                $this->validateSerialNumberAttribute($attribute, $attributeValue, $serialNumberCollection, $errors);
            }
        }
    }

    private function validateAttributeDataType($attribute, $attributeValue, &$errors) {
        if ($attribute->Type == 'Decimal') {
            $this->validateDecimalAttribute($attribute, $attributeValue, $errors);
        } elseif ($attribute->Type == 'DateTime') {
            $format = $this->validateDateAttribute($attributeValue);
            if (!empty($attributeValue) && !$format) {
                $error = __('message.invalid_date', ['name' => $attribute->Name]);
                $errors['invalidAttributeErrors'][] = ['error' => $error, 'field' => $attribute->Name];
            }
        } elseif ($attribute->Type == 'Varchar') {
            $this->validateVarcharAttribute($attribute, $attributeValue, $errors);
        } else {
            if ($attribute->Type == 'Numeric') {
                $this->validateNumericAttribute($attribute, $attributeValue, $errors);
            }
        }
    }

    private function validateDecimalAttribute($attribute, $attributeValue, &$errors) {
        $float_value = (float) $attributeValue;
        $is_string_float = (strval($float_value) == $attributeValue);
        if (!empty($attributeValue) && !$is_string_float && !$attribute->Mandatory) {
            $errors['invalidAttributeWarnings'][] = [
                'field' => $attribute->Name,
                'error' => $attribute->Name . ' accept integer only'
            ];
        } elseif (!empty($attributeValue) && !$is_string_float && $attribute->Mandatory) {
            $errors['invalidAttributeErrors'][] = [
                'field' => $attribute->Name,
                'error' => $attribute->Name . ' accept integer only'
            ];
        }
    }

    private function validateNumericAttribute($attribute, $attributeValue, &$errors) {
        $int_value = (int) $attributeValue;
        $is_string_int = (strval($int_value) == $attributeValue);
        if (!empty($attributeValue) && !$is_string_int) {
            $error = __('message.invalid_numeric_format', ['name' => $attribute->Name]);
            $errors['invalidAttributeErrors'][] = ['error' => $error, 'field' => $attribute->Name];
        }
    }

    private function validateVarcharAttribute($attribute, $attributeValue, &$errors) {
        $maxLength =  $attribute->maxlength;
        if (!empty($attributeValue) && !is_string($attributeValue)) {
            $error = __('message.invalid_varchar_format', ['name' => $attribute->Name]);
            $errors['invalidAttributeErrors'][] = ['error' => $error, 'field' => $attribute->Name];
        } elseif (strlen($attributeValue) > $maxLength) {
            $error = __('message.length_should_not_be_more_then', [
                'name' => $attribute->Name,
                'value' => $maxLength
            ]);
            $errors['invalidLengthErrors'][] = ['error' => $error, 'field' => $attribute->Name];
        }
    }

    protected function validateDateAttribute($value)
    {
        $parsedDate = \DateTime::createFromFormat(DATE_FORMAT_DATABASE, $value);
        return $parsedDate && $parsedDate->format(DATE_FORMAT_DATABASE) === $value;
    }

    private function validateSerialNumberAttribute($attribute, $attributeValue, $serialNumberCollection, &$errors) {
        if ($attribute->Name == SERIAL_NUMBER) {
            $serialNoValues = $serialNumberCollection
                ->where('TechAttributesId', $attribute->TechAttributeId)
                ->where('TechAttributeValue', '<>', null)
                ->where('TechAttributeValue', '<>', '')
                ->pluck('TechAttributeValue')->toArray();
            if (in_array($attributeValue, $serialNoValues)) {
                $errors['invalidAttributeErrors'][] = [
                    'field' => $attribute->Name,
                    'error' => __('message.already_exists', ['name' => $attribute->Name])
                ];
            }
        }
    }

    private function validateCostTypeAttributes(&$context) {
        $row = $context['row'];
        $errors = &$context['errors'];
        $costTypeId = $context['ids']['costTypeId'] ?? '';
        $costTypeAttributeCollection = $context['collections']['costTypeAttributeCollection'];
        $costTypeAttributes = $costTypeAttributeCollection->where('CostTypeId', $costTypeId)->all();
        $dynamicAttributesValues = json_decode($row['DynamicAttributes'], true);

        foreach ($costTypeAttributes as $attribute) {
            $attributeValue = $dynamicAttributesValues[$attribute->CostTypeAttributeName] ?? null;
            if (empty($attributeValue)) {
                if ($attribute->IsMandatory) {
                    $errors['requiredFieldErrors'][$attribute->CostTypeAttributeName] = $attribute->CostTypeAttributeName;
                }
            } else {
                $this->validateCostTypeAttributeByType($attribute, $attributeValue, $errors);
            }
        }
    }

    private function validateCostTypeAttributeByType($attribute, $attributeValue, &$errors) {
        switch ($attribute->DataType) {
            case 'DropDown':
                $this->validateCostTypeDropDown($attribute, $attributeValue, $errors);
                break;
            case 'Decimal':
                $this->validateCostTypeDecimal($attribute, $attributeValue, $errors);
                break;
            case 'Numeric':
                $this->validateCostTypeNumeric($attribute, $attributeValue, $errors);
                break;
            case 'Varchar':
                $this->validateCostTypeVarchar($attribute, $attributeValue, $errors);
                break;
            case 'DateTime':
                $this->validateCostTypeDateTime($attribute, $attributeValue, $errors);
                break;
            default:
                // Optionally handle unknown data types or leave empty
                break;
        }
    }

    private function validateCostTypeDropDown($attribute, $attributeValue, &$errors) {
        $acceptedValues = array_map('trim', explode('|', $attribute->ValueList));
        if (!in_array($attributeValue, $acceptedValues)) {
            $errors['invalidFieldErrors'][$attribute->CostTypeAttributeName] = $attribute->CostTypeAttributeName;
        }
    }

    private function validateCostTypeDecimal($attribute, $attributeValue, &$errors) {
        $float_value = (float) $attributeValue;
        $is_string_float = (strval($float_value) == $attributeValue);
        if (!empty($attributeValue) && !$is_string_float) {
            $error = __('message.invalid_decimal_format', ['name' => $attribute->CostTypeAttributeName]);
            $errors['invalidAttributeErrors'][] = ['error' => $error, 'field' => $attribute->CostTypeAttributeName];
        }
    }

    private function validateCostTypeNumeric($attribute, $attributeValue, &$errors) {
        $int_value = (int) $attributeValue;
        $is_string_int = (strval($int_value) == $attributeValue);
        if (!empty($attributeValue) && !$is_string_int) {
            $error = __('message.invalid_numeric_format', ['name' => $attribute->CostTypeAttributeName]);
            $errors['invalidAttributeErrors'][] = ['error' => $error, 'field' => $attribute->CostTypeAttributeName];
        }
    }

    private function validateCostTypeVarchar($attribute, $attributeValue, &$errors) {
        $maxLength = $attribute->max_length;
        if (!is_string($attributeValue)) {
            $error = __('message.invalid_varchar_format', ['name' => $attribute->CostTypeAttributeName]);
            $errors['invalidAttributeErrors'][] = ['error' => $error, 'field' => $attribute->CostTypeAttributeName];
        } elseif (strlen($attributeValue) > $maxLength) {
            $error = __('message.length_should_not_be_more_then', [
                'name' => $attribute->CostTypeAttributeName,
                'value' => $maxLength
            ]);
            $errors['invalidLengthErrors'][] = ['error' => $error, 'field' => $attribute->CostTypeAttributeName];
        }
    }

    private function validateCostTypeDateTime($attribute, $attributeValue, &$errors) {
        $format = $this->validateDateAttribute($attributeValue);
        if (!empty($attributeValue) && !$format) {
            $error = __('message.invalid_date', ['name' => $attribute->CostTypeAttributeName]);
            $errors['invalidAttributeErrors'][] = ['error' => $error, 'field' => $attribute->CostTypeAttributeName];
        }
    }

    private function buildErrorGroups($errors)
    {
        return [
            ['fields' => $errors['requiredFieldErrors'], 'message_key' => 'required_field_validation', 'severity' => AssetValidationMessage::ERROR],
            ['fields' => $errors['invalidFieldErrors'], 'message_key' => 'is_invalid', 'severity' => AssetValidationMessage::ERROR],
            ['fields' => $errors['alreadyExistsErrors'], 'message_key' => 'already_exists', 'severity' => AssetValidationMessage::ERROR],
            ['fields' => $errors['inactiveErrors'], 'message_key' => 'is_inactive', 'severity' => AssetValidationMessage::ERROR],
            ['fields' => $errors['requiredWarnings'], 'message_key' => 'warnings_field_validation', 'severity' => AssetValidationMessage::WARNING],
        ];
    }

    private function buildAttributeErrorGroups($errors)
    {
        return [
            ['fields' => $errors['invalidAttributeErrors'], 'severity' => AssetValidationMessage::ERROR],
            ['fields' => $errors['invalidAttributeWarnings'], 'severity' => AssetValidationMessage::WARNING],
            ['fields' => $errors['invalidLengthErrors'], 'severity' => AssetValidationMessage::ERROR]
        ];
    }

    private function initBulkValidationHandler(): void
    {
        $this->existingMessages = AssetValidationMessage::query()
            ->select('AssetValidationMessageId', 'ColumnName', 'Message')
            ->get()
            ->keyBy(fn($item) => $item->ColumnName . '|' . $item->Message)
            ->toArray();

        $this->newMessagesToInsert = [];
    }

    private function collectValidationMessagesBulk(array $row, $user, array $errors): void
    {
        $allGroups = array_merge(
            $this->buildErrorGroups($errors),
            $this->buildAttributeErrorGroups($errors)
        );

        foreach ($allGroups as $group) {
            $this->processValidationGroup($group, $row, $user);
        }
    }

    private function processValidationGroup(array $group, array $row, $user): void
    {
        foreach ($group['fields'] as $key =>$fieldItem) {
            $field = is_array($fieldItem) ? ($fieldItem['field'] ?? null) : $key;
            $message = is_array($fieldItem)
                ? ($fieldItem['error'] ?? null)
                : __('message.' . ($group['message_key'] ?? 'unknown'), ['name' => $fieldItem]);

            if (!$field || !$message) {
                continue;
            }

            $key = $field . '|' . $message;

            if (!isset($this->existingMessages[$key]) && !isset($this->newMessagesToInsert[$key])) {
                $this->newMessagesToInsert[$key] = [
                    'ColumnName' => $field,
                    'Message' => $message,
                    'Severity' => $group['severity'],
                    'CreatedBy' => ADMIN_CLIENT_ID,
                    'UpdatedBy' => ADMIN_CLIENT_ID,
                ];
            }

            $this->messageLinkRows[] = [
                'MetaDataAssetTempId' => $row['MetaDataAssetTempId'],
                'ColumnName' => $field,
                'Message' => $message,
                'CreatedBy' => $user->UserId,
                'UpdatedBy' => $user->UserId,
            ];
        }
    }

    private function flushBulkValidationMessages(): void
    {
        // Insert new messages
        if (!empty($this->newMessagesToInsert)) {
            foreach (array_chunk($this->newMessagesToInsert, 1000) as $chunk) {
                DB::table('AssetValidationMessage')->insertOrIgnore($chunk);
            }

            // Refresh existing messages
            $this->initBulkValidationHandler(); // reloads message cache
        }

        // Insert message links
        if (!empty($this->messageLinkRows)) {
            $finalLinks = [];

            foreach ($this->messageLinkRows as $row) {
                $key = $row['ColumnName'] . '|' . $row['Message'];
                $messageId = $this->existingMessages[$key]['AssetValidationMessageId'] ?? null;

                if (!$messageId) {
                    continue;
                }

                $finalLinks[] = [
                    'MetaDataAssetTempId' => $row['MetaDataAssetTempId'],
                    'AssetValidationMessageId' => $messageId,
                    'CreatedBy' => $row['CreatedBy'],
                    'UpdatedBy' => $row['UpdatedBy'],
                ];
            }

            foreach (array_chunk($finalLinks, 1000) as $chunk) {
                DB::table('MetaDataValidationMessageLink')->insertOrIgnore($chunk);
            }
        }
    }
}
