<?php

namespace App\Services\Traits\v8;

use App\Models\MetadataAssets\MetaDataAssetTemp;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

trait BulkUploadFileTrait {
    private function transformRow($row, $metaRequestId, $metaData): array
    {
        $dynamicColumns = array_diff(array_keys($row), getHelperFunctions()->bulkUploadStaticColumns());
        return [
            'ClientId' => $metaData->ClientId,
            'MetaRequestId' => $metaRequestId,
            'Brand' => $this->getField($row, 'Brand'),
            'Product' => $this->getField($row, 'Product'),
            'LocationName' => $this->getField($row, 'Location Name'),
            'DepartmentName' => $this->getField($row, 'Department Name'),
            'AssignTo' => $this->getField($row, 'Assign To'),
            'AssetId' => $this->getField($row, 'Asset Id'),
            'LifeCycleStatus' => $this->getField($row, 'Status'),
            'OrderNumber' => $row['Order Number'] ?? null,
            'PurchaseDate' => $this->parseDateToYmd($row['Purchase Date'] ?? null),
            'WarrantyEndDate' => $this->parseDateToYmd($row['Warranty End Date'] ?? null),
            'Comment' => $row['Comment'] ?? null,
            'CostType' => $row['Cost Type'] ?? null,
            'PaymentPartner' => $row['Payment Partner'] ?? null,
            'PaymentType' => $row['Payment Type'] ?? null,
            'PaymentPeriod' => $row['Payment Period'] ?? null,
            'FirstPaymentDate' => $this->parseDateToYmd($row['First Payment Date'] ?? null),
            'LastPaymentDate' => $this->parseDateToYmd($row['Last Payment Date'] ?? null),
            'RenewalDate' => $this->parseDateToYmd($row['Renewal Date'] ?? null),
            'BudgetCurrency' => $row['Budget Currency'] ?? null,
            'BudgetPaymentValue' => $row['Budget Payment Value'] ?? null,
            'ActualCurrency' => $row['Actual Currency'] ?? null,
            'ActualPaymentValue' => $row['Actual Payment Value'] ?? null,
            'CostCenter' => $row['Cost Center'] ?? null,
            'Supplier' => $row['Supplier'] ?? null,
            'SupportPartner' => $row['Support Partner'] ?? null,
            'DynamicAttributes' => json_encode(array_intersect_key($row, array_flip($dynamicColumns))),
            'CreatedBy' => $metaData->CreatedBy,
            'UpdatedBy' => $metaData->UpdatedBy,
        ];
    }

    private function parseDateToYmd(?string $date): ?string
    {
        // If the caller literally passed null (or an empty string), keep returning null.
        if (!$date) {
            return null;
        }

        $date = trim($date);               // normalise whitespace

        try {
            // Carbon will accept dozens of common formats (e.g. “27-06-25”, “06/27/2025”).
            return Carbon::parse($date)->format('Y-m-d');
        } catch (\Throwable $e) {
            // Couldn’t parse it – just return the original string.
            return $date;
        }
    }

    private function getField(array $row, string $field): ?string
    {
        // Try direct match
        if (isset($row[$field])) {
            return $row[$field];
        }

        // Try match with any variant (like with/without asterisk, extra space)
        foreach ($row as $key => $value) {
            $normalizedKey = strtolower(trim(str_replace('*', '', $key)));
            if ($normalizedKey === strtolower($field)) {
                return $value;
            }
        }

        return null;
    }
}
