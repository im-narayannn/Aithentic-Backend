<?php

namespace App\Console\Commands\Core;

class FileHeader
{

    /**
     * @var array
     */
    public $header = [];

    /**
     * @var string
     */
    protected $module;
    private $columns;

    public function __construct($dynamicHeader = [])
    {
        $this->columns = $dynamicHeader;
    }

    /**
     * @param $module
     * @return string[]|void
     */
    public function setHeader($module)
    {
        $this->module = $module;

        // Mapping of modules to methods
        $headerMethods = [
            LOCATION                 => 'locationHeading',
            TEAM_MEMBER              => 'teamHeading',
            TECHNOLOGY               => 'technologyHeading',
            TECHNOLOGY_ADVANCED_VIEW => 'advanceViewHeading',
            TECHNOLOGY_DETAILS       => 'technologyHeading',
            TECHNOLOGY_PARTNER       => 'technologyPartnerHeading',
            TECHNOLOGY_LOCATION      => 'technologyLocationHeading',
            TECHNOLOGY_PARENT        => 'technologyParentHeading',
            TECHNOLOGY_COMPONENT     => 'technologyParentHeading',
            PARTNER                  => 'partnerDetailHeading',
            PARTNER_LISTING          => 'partnerlistHeading',
            PARTNER_SHEETS           => 'partnersSheetHeading',
            SPEND_FORECAST           => 'spendForecastHeading',
            AGING_ANALYTICS          => 'agingAnalyticsHeading',
            ASSIGNED_USERS_EXPORT    => 'assignedUserHeading',
            ASSET_HISTORY_EXPORT     => 'assetHistoryHeading',
            ALERTS_EXPORT            => 'alertExportHeading',
            ASSET_LOGS               => 'assetLogsHeading',
            VULNERABILITIES_AND_EXPOSURES => 'cveReportingHeader',
            SOFTWARE_OBSOLESCENCE => 'softwareObsolescenceHeader',
            STRESS_DASHBOARD         => 'stressDashboardHeading',
        ];

        // Dynamically call the corresponding method if it exists, or set header to null
        $this->header = isset($headerMethods[$module]) ? $this->{$headerMethods[$module]}() : null;

        return $this->header;
    }

    /**
     * This used to setup location headings.
     *
     * @return string[]
     */
    private function locationHeading()
    {
        return [
            LOCATION_NAME,
            'Room',
            'Floor',
            'Building Name',
            'Address Line 1',
            'Address Line 2',
            'City',
            'State',
            'Zipcode',
            'Country',
            'Technology Count',
            'Status'

        ];
    }

    /**
     * This used to return team headings.
     *
     * @return string[]
     */
    private function teamHeading()
    {
        return [
            'First Name',
            'Last Name',
            'Assigned Assets',
            'Department',
            'Position',
            'Status',
            'Business Email',
            'Mobile Number',
            'Location',
            'Role',
            'Permission'
        ];
    }

    /**
     * return all the static heading of technology
     */
    private function technologyHeading()
    {
        return [
            'Group',
            'Brand',
            'Product',
            'Status',
            'AssetId',
            'Description',
            'Features',
            'Location',
            'Department',
            'Assignee',
            'CostCenter',
            'Technology Type',
            'Created Date',
            'Order Number',
            'Purchase Date',
            'Warranty End Date',
            'End of Life Date',
            'Comment',
            'Payment Partner',
            'Cost Type',
            'First Payment Date',
            RENEWAL_DATE,
            'Last Payment Date',
            'Payment Type',
            'Payment Period',
            'Budget Payment Currency',
            'Budget Payment',
            'Actual Payment Currency',
            'Actual Payment'
        ];
    }

    /**
     * return all the static heading of technology
     */
    private function technologyPartnerHeading()
    {
        return [
            'Group',
            'Brand',
            'Product',
            'Item Status',
            'AssetId',
            BUSINESS_NAME,
            PARTNER_TYPE,
            'Contract Status',
            'ContractId',
            'Function',
            'Contract Start Date',
            'Contract End Date'
        ];
    }

    /**
     * @return string[]
     */
    private function technologyLocationHeading()
    {
        return [
            'Group',
            PRODUCT_NAME,
            'Brand',
            ASSET_ID,
            'Department ID',
            'Department Name',
            'Name',
            'Email',
            'Mobile Number',
            'User Status',
            'Position',
            'Employee ID',
            'Location ID',
            LOCATION_NAME,
            'Building Name',
            'Building Number',
            'Floor',
            'Room',
            'Street Address 1',
            'Street Address 2',
            'City',
            'State',
            'Zip',
            'Country',
        ];
    }

    /**
     * return all the static heading of technology
     */
    private function technologyParentHeading()
    {
        return [
            'Group',
            'Item Brand',
            'Product',
            'Item Status',
            'Item AssetId',
            BRAND_NAME,
            $this->module == TECHNOLOGY_COMPONENT
                ? 'Component Type'
                : 'Parent Type',
            PRODUCT_NAME,
            $this->module == TECHNOLOGY_COMPONENT
                ? 'Component Asset Id'
                : 'Parent Asset Id',
            $this->module == TECHNOLOGY_COMPONENT
                ? 'Component Status'
                : 'Parent Status',
            'Description',
            'Action Date',
        ];
    }


    /**
     * @return string[]
     */
    private function partnerDetailHeading()
    {
        return [
            PARTNER_TYPE,
            BUSINESS_NAME,
            'Country'
        ];
    }

    /**
     * @return string[]
     */
    private function partnerlistHeading()
    {
        return [
            BUSINESS_NAME,
            PARTNER_TYPE,
            'Technology',
            'Added On',
            'Status'
        ];
    }

    /**
     * @return string[]
     */
    private function partnersSheetHeading()
    {
        return [
            'SupplierBudgetCheck' => [
                SUPPLIER_NAME,
                TECH_TYPE,
                GROUP_NAME,
                ASSET_COUNT,
                'Budget',
            ],
            'SupportPartnerCheck' => [
                'Support Partner Name',
                TECH_TYPE,
                GROUP_NAME,
                ASSET_COUNT,
                'Budget',
            ],
            'SupplierLocationCheck' => [
                SUPPLIER_NAME,
                LOCATION_NAME,
                TECH_TYPE,
                GROUP_NAME,
                ASSET_COUNT,
                'Budget',
            ],
            'AssetsDataheading' => [
                '',
                TOTAL_QTY,
                TOTAL_COST,
            ],
            'ForecastYTD' => [
                '',
                FY_YTD,
                'FY - Forecast',
                'FY - Total',
            ],
            'BrandBudgetCheck' => [
                BRAND_NAME,
                TECH_TYPE,
                GROUP_NAME,
                ASSET_COUNT,
                'Budget',
            ],
            'BrandSupplierBudgetCheck' => [
                BRAND_NAME,
                SUPPLIER_NAME,
                TECH_TYPE,
                GROUP_NAME,
                ASSET_COUNT,
                'Budget',
            ],
            'BrandSupportPartnerBudgetCheck' => [
                BRAND_NAME,
                'Support Partner Name',
                TECH_TYPE,
                GROUP_NAME,
                ASSET_COUNT,
                'Budget',
            ],
        ];
    }

    /**
     * @return string[]
     */
    private function spendForecastHeading()
    {
        return [
            'AssetsDataheading' => [
                TOTAL_QTY,
                TOTAL_COST,
            ],
            'AssetsReportDataheading' => [
                TECH_TYPE,
                'Top Tech Groups',
                BRAND_NAME,
            ],
            'ForecastYTD' => [
                '',
                FY_YTD,
                'FY- Forecast',
                'FY - Total',
                'Forecast Spend as % of Revenue',
            ],
            'TechnologySpendForecast' => [
                TECH_TYPE,
                'Tech Group',
                'Brand',
                'Supplier',
                'Expense Type',
                'Current Q ( = today between QX)',
                'Next Q (QX+1 Where Qx+1<5)',
                'Total Current FY',
                'Total Current FY+ 1',
                'Total Current FY +2',
                'Total Current FY+3',
                'Total Current FY + 4',
            ],
            'ITSpendAssetsHeading1' => [
                '',
                'Previous',
                'Previous',
                'Current',
                'Current',
            ],
            'ITSpendAssetsHeading2' => [
                '',
                'Fiscal Year',
                'YTD',
                FY_YTD,
                'FY- Forecast',
                '% Change',
                'Total Change as % of Revenue',
                'Total Spend as % of Revenue',
            ],
        ];
    }

    /**
     * @return string[]
     */
    private function agingAnalyticsHeading()
    {
        return [
            'AssetsDataheading' => [
                TOTAL_QTY,
                TOTAL_COST,
            ],
            'AssetsReportDataheading' => [
                TECH_TYPE,
                'Top Tech Groups',
                BRAND_NAME,
            ],
            'CriticalAgedAsset' => [
                'Over 5 years',
                '',
                'Between 3 and 5 years',
                '',
                'Less than 3 years',
                '',
                'Unknown Age',
            ],
            'PastDueRenewalAsset' => [
                'Over 12 months',
                '',
                '9-12 Months',
                '',
                '6-9 months',
                '',
                '3-6 months',
                '',
                '1-3 Months',
                '',
                '0-1 Month',
                '',
                UNKNOWN_DATE,
            ],
            'UpcomingRenewalAsset' => [
                '30 days',
                '',
                '60 days',
                '',
                '90 days',
                '',
                '120 days',
                '',
                UNKNOWN_DATE,
            ],
            'UpcomingEOLAsset' => [
                '90 days',
                '',
                '180 days',
                '',
                '270 days',
                '',
                '360 days',
                '',
                UNKNOWN_DATE,
            ],
        ];
    }


    /**
     * This used to return team headings.
     *
     * @return string[]
     */
    private function assignedUserHeading()
    {
        return [
            'Assignee Name',
            'Email Id',
            'Employee Id',
            'Assigned Assets'
        ];
    }

    /**
     * This used to return asset history headings.
     *
     * @return string[]
     */
    private function assetHistoryHeading()
    {
        return [
            ASSET_ID,
            'Group',
            'Brand',
            'Product',
            PRODUCT_DESCRIPTION,
            'Assigned Date',
        ];
    }

    /**
     * This used to setup alerts export headings.
     *
     * @return string[]
     */
    private function alertExportHeading()
    {
        return [
            'Alert',
            'Actioned By',
            'Created At'
        ];
    }

    /**
     * This used to setup alerts export headings.
     *
     * @return string[]
     */
    private function assetLogsHeading()
    {
        return [
            'AssetId' => ASSET_ID,
            'ProductName' => PRODUCT_NAME,
            'AreaChanged' => 'Area Changed',
            'UpdatedAt' => 'Updated At',
            'UpdatedBy' => 'Updated By',
            'ProductDescription' => PRODUCT_DESCRIPTION,
            'OldValue' => 'Old Value',
            'NewValue' => 'New Value',
            'Comment' => 'Comment',
            'LifeCycleStatus' => 'Life Cycle Status',
            'AssignedTo' => 'Assigned To',
            'Department' => 'Department',
            'Group' => 'Group',
            'Brand' => 'Brand',
            'Location' => 'Location',
            'TechnologyType' => 'Technology Type',
            'RenewalDate' => RENEWAL_DATE,
            'HostName' => 'Host Name',
            'SerialNumber' => 'Serial Number',
            'MacAddress' => 'Mac Address',
            'VersionNumber' => 'Version Number'
        ];
    }

    /**
     * This used to setup technology advanced view export headings.
     *
     * @return string[]
     */
    private function advanceViewHeading()
    {
        return [
            'GroupName' => 'Group',
            'Brand' => 'Brand',
            'ProductId' => 'Product',
            'ProductDescription' => PRODUCT_DESCRIPTION,
            'CreatedAt' => 'Created Date',
            'Agent' => 'Agent',
            'Status' => 'Status',
            'AssetId' => ASSET_ID,
            'AssignId' => 'Assign To',
            'LifeCycleStatus' => 'Life Cycle Status',
            'WarrantyEndDt' => 'Warranty End Date',
            'PurchaseDt' => 'Purchase Date',
            'EndOfLife' => 'End of Life',
            'RenewalDate' => RENEWAL_DATE,
            'Department' => 'Department Name',
            'TechType' => 'Tech Type',
            'Features' => 'Features',
            'Comment' => 'Comment',
            'StatusChangeDt' => 'Status Change Date',
            'PurchaseOrderNo' => 'Purchase Order No',
            'CostTypeName' => 'Cost Type Name',
            'CostCenter' => 'Cost Center',
            'FirstPaymentDate' => 'First Payment Date',
            'LastPaymentDate' => 'Last Payment Date',
            'PaymentType' => 'Payment Type',
            'PaymentPeriod' => 'Payment Period',
            'BudgetCurrency' => 'Budget Currency',
            'BudgetPaymentValue' => 'Budget Payment Value',
            'ActualCurrency' => 'Actual Currency',
            'ActualPayment' => 'Actual Payment Value',
            'ItemAssignId' => 'Assign Id',
        ];
    }

    /**
     * This used to setup software monitor export headings.
     *
     * @return string[]
     */
    private function cveReportingHeader()
    {
        return ['CVE', 'Publisher', 'Software', 'Installed Devices', 'Device Names'];
    }

    private function softwareObsolescenceHeader()
    {
        return ['Publisher', 'Software Name', 'Budget Payment Value', 'EOL Date', 'Status', 'Installed Devices'];
    }

    private function stressDashboardHeading()
    {


        $columnLabelMap = [
            'BrandName' => 'Brand',
            'ProductName' => 'Product',
            'AssetId' => 'Asset ID',
            'AssigneeName' => 'Assignee',
            'LocationName' => 'Location',
            'DepartmentName' => 'Department',
            'TechGroupName' => 'Tech Group',
            'StressLevel' => 'Stress Level',
            'HighStressCategory' => 'High Stress Category',
            'AvgScore' => 'Avg. Score',
            'MaxScore' => 'Max Score',
            'CpuLoadPercentage' => 'CPU Load (%)',
            'RamSize' => 'Ram Size (GB)',
            'RamUsagePercentage' => 'Ram Usage (%)',
            'DiskSpaceAvailablePercentage' => 'Available Disk Space (%)',
            'StorageQueueScore' => 'Storage Queue Score',
            'SampleCount' => 'Scand Count',
        ];
        $this->columns = collect($this->columns)
            ->map(fn($colId) => $columnLabelMap[$colId] ?? $colId)
            ->toArray();

        return [
            $this->columns
        ];
    }
}
