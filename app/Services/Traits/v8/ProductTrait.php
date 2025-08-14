<?php

namespace App\Services\Traits\v8;

use App\Models\Technology\ItemTech;
use App\Models\Technology\TechCost;
use Illuminate\Support\Facades\DB;
use App\Models\Contract\Contract;
use Illuminate\Support\Facades\Redis;
use App\Jobs\v8\AssetTriggerJob;
use App\Models\Brand;
use App\Models\Technology\BrandProductMaster;

trait ProductTrait {
    /**
     * function to update ItemTech Table to update technology detail while adding or update product
     */
    private static function updateItemTechTable(
        $request
    ) {
        try {
            $itemTech = ItemTech::where('BrandProductId', $request->BrandProductId);

            if (
                $request->TechGroupId &&
                $request->TechTypesId &&
                !$request->LifeCycleStatusId
            ) {
                $itemTech->update([
                    'BrandId' => $request->BrandId,
                    'TechGroupId' => $request->TechGroupId
                ]);
            } elseif (
                $request->TechTypesId &&
                $request->LifeCycleStatusId
            ) {
                $itemTech->update([
                    'BrandId' => $request->BrandId,
                    'TechGroupId' => $request->TechGroupId,
                    'TechTypesId' => $request->TechTypesId,
                    'LifeCycleStatusId' => $request->LifeCycleStatusId
                ]);
            } else {
                return null;
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); // NOSONAR
        }
    }

    /**
     * function to update tech cost details while adding or update product
     */
    private static function updateTechCostDetails(
        $updateItem,
        $costType,
        $paymentType,
        $paymentPeriod
    ) {
        try {
            foreach ($updateItem as $item) {
                if ($item->CostTypeId) {
                    TechCost::where('TechCostId', $item->TechCostId)
                        ->update([
                            'CostTypeId' => $costType->CostTypeId
                        ]);
                }

                if ($item->PaymentTypeId) {
                    TechCost::where('TechCostId', $item->TechCostId)
                        ->update([
                            'PaymentTypeId' => $paymentType->PaymentTypeId
                        ]);
                }

                if ($item->PaymentPeriodId) {
                    TechCost::where('TechCostId', $item->TechCostId)
                        ->update([
                            'PaymentPeriodId' => $paymentPeriod->PaymentPeriodId
                        ]);
                }
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); // NOSONAR
        }
    }

    /**
     * function to handle caching of group data while adding or update product
     */
    private static function cacheGroupData(
        $request
    ) {
        try {
            $techGroupName = DB::table('TechGroup')
                ->where('TechGroupId', $request->get('TechGroupId'))
                ->value('GroupName');

            $cachedGroupData = DB::table('query_1_20230430')
                ->where([
                    'GroupName' => $techGroupName,
                    'TechGroupId' => $request->get('TechGroupId'),
                    'BrandId' => $request->get('BrandId'),
                    'TechTypesId' => $request->get('TechTypesId')
                ])
                ->first();

            if (!$cachedGroupData) {
                DB::table('query_1_20230430')->insert([
                    'GroupName' => $techGroupName,
                    'TechGroupId' => $request->get('TechGroupId'),
                    'BrandId' => $request->get('BrandId'),
                    'TechTypesId' => $request->get('TechTypesId')
                ]);
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); // NOSONAR
        }
    }

    /**
     * function to update tech chart and trigger asset job while adding or update product
     */
    private static function updateTechChartAndTriggerJob(
        $clientId
    ) {
        try {
            $clients = Contract::where('ClientIdFrom', $clientId)
                ->whereIn(
                    'ContractStatusId',
                    [
                        Contract::ACCEPTED,
                        Contract::ACTIVE,
                        Contract::REACTIVATED
                    ]
                )
                ->pluck('ClientIdTo')
                ->toArray();

            Redis::set(
                'updateTechChart: ' . $clientId,
                json_encode($clients)
            );

            Redis::set(
                'updateSharedTechChart: ' . $clientId,
                json_encode($clients)
            );

            AssetTriggerJob::dispatch($clientId);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); // NOSONAR
        }
    }

    /**
     * *  PRODUCT BULK
     */

    /**
     * function to get product for bulk import products and bulk edit
     */
    private static function getProductDetails(
        $data,
        $brand
    ) {
        try {
            return BrandProductMaster::where([
                'ProductId' => $data->ProductName,
                'BrandId' => $brand ? $brand->BrandId : null
            ])
                ->where('ProductStatus', '<>', BrandProductMaster::DELETED)
                ->when(
                    isset($data->BrandProductId),
                    fn($q) => $q->where(
                        'BrandProductId',
                        '<>',
                        $data->BrandProductId
                    )
                )
                ->first();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); // NOSONAR
        }
    }

    /**
     * Function to Check if array keys exist or not.
     */
    private static function checkProductDataFields(
        &$data
    ) {
        try {
            $fields = [
                'Brand',
                'ProductDescription',
                'ProductFeatures',
                'ProductName',
                'ProductStatus',
                'TechGroup',
                'TechType'
            ];

            foreach ($fields as $field) {
                $data->$field ??= null;
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); // NOSONAR
        }
    }

    /**
     *Checks if a product already exists in the brand products error array.
     * If the product exists, it returns true. Otherwise, it updates the
     * array with the product details and returns false.
     */
    private static function checkProductExistence(
        $data,
        &$brandProductsErr
    ) {
        try {
            if (
                array_key_exists($data->Brand, $brandProductsErr) &&
                $brandProductsErr[$data->Brand] == $data->ProductName
            ) {
                return true;
            } else {
                $brandProductsErr[$data->Brand] = $data->ProductName;
                return false;
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); // NOSONAR
        }
    }

    /**
     * Checks if a product can be edited based on its current clients and status.
     * If the product is associated with clients other than the current client and
     * is not marked as deleted, it returns a message indicating the product cannot
     * be edited.
     */
    private static function checkProductEditability(
        $data,
        $clientId,
        $productName
    ) {
        try {
            if (isset($data->BrandProductId)) {
                $clients = ItemTech::where('BrandProductId', $data->BrandProductId)
                    ->where('ClientId', '!=', $clientId)
                    ->where('ItemTechStatus', '<>', ItemTech::DELETED)
                    ->select('ClientId')
                    ->get();

                if (count($clients) > 0) {
                    return __('message.cannot_edit', [
                        'name' => $productName
                    ]);
                }
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); // NOSONAR
        }
    }

    /**
     * Validates various aspects of product data and returns arrays of errors and warnings.
     * This method performs several validation checks on the provided product data and
     * collects errors and warnings based on the validation results.
     */
    private static function validateProductData(
        $data,
        $product,
        $clientId,
        $brand,
        $productExistInGrid
    ) {
        try {
            $errors = [];
            $warnings = [];

            self::validateRequiredFields($data, $errors);
            self::validateProductStatus($data, $errors);
            self::validateTechTypeAndGroup($data, $errors);
            self::validateProductBrand($data, $brand, $errors);
            self::validateProductAndClient($product, $clientId, $warnings);
            self::validateWarningFields($data, $warnings);
            self::productExistGrid(
                $data,
                $product,
                $productExistInGrid,
                $errors
            );

            return [
                'errors' => $errors,
                'warnings' => $warnings
            ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); // NOSONAR
        }
    }

    /**
     * Validates that all required fields in the product data are provided.
     * This method checks if the necessary fields are present and not empty in the
     * provided data object. If any required fields are missing, it adds them to the
     * errors array under 'requiredFields'.
     */
    private static function validateRequiredFields($data, &$errors) {
        try {
            $requiredFields = [
                'ProductName' => 'Product Name',
                'ProductStatus' => 'Status',
                'TechType' => 'Technology Type',
                'TechGroup' => 'Technology Group',
                'Brand' => 'Brand'
            ];

            foreach ($requiredFields as $field => $label) {
                if (empty($data->$field)) {
                    $errors['requiredFields'][] = $label;
                }
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * This method checks if the product status is not empty and whether it
     * belongs to a predefined set of valid statuses. If the status is invalid,
     * it adds an error message to the errors array.
     */
    private static function validateProductStatus($data, &$errors) {
        try {
            if (
                !empty($data->ProductStatus) &&
                !in_array(
                    $data->ProductStatus,
                    [
                        BrandProductMaster::ACTIVE,
                        BrandProductMaster::INACTIVE
                    ]
                )
            ) {
                $errors['invalidErr'][] = 'Status';
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); // NOSONAR
        }
    }

    /**
     * Validates the technology type and group provided in the product data.
     * This method checks if the `TechType` and `TechGroup` fields in the data object
     * exist in their respective database tables. If either of these fields is invalid
     * it adds an error message to the errors array.
     */
    private static function validateTechTypeAndGroup($data, &$errors) {
        try {
            if (!empty($data->TechType)) {
                $techType = DB::table('TechTypes')
                    ->where('TechType', $data->TechType)
                    ->first();

                if (!$techType) {
                    $errors['invalidErr'][] = TECHNOLOGY_TYPE;
                }
            }

            if (!empty($data->TechGroup)) {
                $techGroup = DB::table('TechGroup')
                    ->where('GroupName', $data->TechGroup)
                    ->first();

                if (!$techGroup) {
                    $errors['invalidErr'][] = 'Technology Group';
                }
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); // NOSONAR
        }
    }

    /**
     * This method checks if the `Brand` field in the data object is valid based on the
     * provided `brand` object. It adds error messages to the errors array if the brand
     * is not found, is inactive, or has been deleted.
     */
    private static function validateProductBrand($data, $brand, &$errors) {
        try {
            if (!empty($data->Brand)) {
                if (!$brand) {
                    $errors['invalidErr'][] = 'Brand';
                } elseif ($brand->BrandStatus === Brand::INACTIVE) {
                    $errors['inactiveErr'][] = 'Brand';
                } elseif ($brand->BrandStatus === Brand::DELETED) { //NOSONAR
                    $errors['deletedErr'][] = 'Brand';
                }
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * This method checks if the provided product is associated with a different client
     * than the one specified by `clientId`. If so, it adds a warning message to the
     * warnings array indicating that the product is available and can be found in the technology.
     */
    private static function validateProductAndClient($product, $clientId, &$warning) {
        try {
            if ($product && $product->ClientId != $clientId) {
                $warning['shareableWarning'] =
                    'product_avaiable_and_can_find_in_technology';
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }


    /**
     * Function to check if the product exist in grid or not
     */
    private static function productExistGrid($data, $product, $productExistInGrid, &$errors) {
        try {
            if ($product || $productExistInGrid) {
                $errors['duplicateErr'][] = 'Product ' . $data->ProductName;
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
    /**
     * Validates that all required fields for warnings in the product data are provided.
     * This method checks if the necessary warning fields are present and not empty in the
     * provided data object. If any required fields are missing, it adds them to the
     * warnings array under 'requiredWarnings'.
     */
    private static function validateWarningFields($data, &$warning) {
        try {
            $requiredWarning = [
                'ProductDescription' => 'Description',
                'ProductFeatures' => 'Features'
            ];

            foreach ($requiredWarning as $field => $label) {
                if (empty($data->$field)) {
                    $warning['requiredWarnings'][] = $label;
                }
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
}
