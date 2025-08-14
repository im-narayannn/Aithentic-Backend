<?php

namespace App\Console\Commands\Base;

use App\Models\Address\AddressBook;
use App\Models\Technology\ItemAssigned;
use App\Models\Technology\ItemTech;
use App\Services\Traits\v8\TechnologyTrait;
use App\Services\v8\Modules\Exports\Services\TechExportService;
use App\Services\v8\Technology;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;


/**
 *
 * php:S112 => This rule raises an issue when a generic exception (such as ErrorException, RuntimeException or Exception) is thrown.
 * Throwing generic exceptions such as Error, RuntimeException, Throwable, and Exception will have a negative impact on any code trying to catch these exceptions.
 * From a consumer perspective, it is generally a best practice to only catch exceptions you intend to handle.
 * Other exceptions should ideally be let to propagate up the stack trace so that they can be dealt with appropriately. When a generic exception is thrown, it forces consumers to catch exceptions they do not intend to handle, which they then have to re-throw.
 *
 * @SuppressWarnings("php:S112")
 */
class BaseTechnology
{
    use TechnologyTrait;
    /**
     * @var
     */
    public $request;

    /**
     * @var string
     */
    public $module = '';

    /**
     * @var string
     */
    protected const DATE_COLUMN = "Date";

    protected $limit;
    protected $offset;

    // Define a constant for module types
    private const TECHNOLOGY_MODULES = [
        TECHNOLOGY,
        TECHNOLOGY_DETAILS
    ];

    private const DATE_COLUMNS = [
        'WarrantyEndDt',
        'PurchaseDt',
        'EndOfLife',
        'FirstPaymentDate',
        'RenewalDate',
        'LastPaymentDate'
    ];

    /**
     * @var array
     */
    public $heading = [];
    /**
     *  This return Technology All module response.
     *
     * @param $request
     * @param $module
     * @return array
     * @throws \Exception
     *
     */
    public function parse($request, $module, $limit = 5000, $offset = 0)
    {
        try {
            $this->limit = $limit;
            $this->offset = $offset;
            $this->request = $request;
            $this->module = $module;
            if (isset($request->KeyFilters)) {
                $this->request->KeyFilters = (array)$request->KeyFilters;
            }

            $techListing = TechExportService::export($this->request, $this->limit, $this->offset);
            $techAttributes = TechnologyTrait::getTechAttributes($this->request->ClientId);
            $costTypeAttributes = TechnologyTrait::getCostTypeAttributes($this->request->ClientId);

            $statusDates = DB::table('ItemTech')
                        ->join('LifeCycleStatus AS ls', 'ls.LifeCycleStatusId', '=', 'ItemTech.LifeCycleStatusId')
                        ->where('ItemTech.ClientId', $this->request->ClientId)
                        ->distinct()
                        ->pluck('ls.LifeCycleStatusName')
                        ->map(fn($status) => $status . ' ' . self::DATE_COLUMN)
                        ->toArray();

            $colIds = [];
            if (isset($this->request->columnState)) {
                $colIds = array_column($this->request->columnState, 'colId');
            }

            if (in_array($this->module, self::TECHNOLOGY_MODULES)) {
                $this->heading = array_merge(array_keys($costTypeAttributes), $statusDates, array_keys($techAttributes));
            }

            $res = [];
            foreach ($techListing as $tech) {
                $techInfo = $this->getTechInfo($tech);

                switch ($this->module) {
                    case TECHNOLOGY:
                    case TECHNOLOGY_DETAILS:
                        $finalArray = array_merge($techInfo, $this->getTechDetails($tech, $costTypeAttributes, $statusDates, $techAttributes));
                        $res[] = $finalArray;
                        break;
                    case TECHNOLOGY_ADVANCED_VIEW:
                        $res[] =  $this->getFilteredRowFromTech($tech, $colIds, $costTypeAttributes, $techAttributes);
                        break;
                    case TECHNOLOGY_PARTNER:
                        $res = array_merge($res, $this->getTechPartners($techInfo));
                        break;

                    case TECHNOLOGY_LOCATION:
                        $res[] = $this->getTechLocation($tech);
                        break;

                    case TECHNOLOGY_PARENT:
                    case TECHNOLOGY_COMPONENT:
                        $res = array_merge($res, $this->getTechHierarchy($tech, $techInfo));
                        break;
                    default:
                        $res;
                        break;
                }
            }

            return ['Response' => $res, 'Heading' => $this->heading];
        } catch (\Exception $e) {
            Log::channel(EXPORT_FILES_LOG_CHANNEL)->error("Error while parsing the technology export data", ['error' => $e->getMessage()]);
            throw new \Exception($e->getMessage());
        }
    }

    private function getFilteredRowFromTech(object $tech, array $colIds, array $costTypeAttributes, array $techAttributes): array
    {
        $mergedData = array_merge(
            (array) $tech,
            $this->getItemTechAttributesValues($tech, $costTypeAttributes),
            $this->getItemTechAttributesValues($tech, $techAttributes)
        );

        $filteredRow = [];

        foreach ($colIds as $colId) {
            if (in_array($colId, self::DATE_COLUMNS)) {
                $filteredRow[$colId] = !empty($mergedData[$colId]) ? $this->formatDate($mergedData[$colId]) : '-';
            } else {
                $filteredRow[$colId] = !empty($mergedData[$colId]) ? $mergedData[$colId] : '-';
            }
        }

        return $filteredRow;
    }

    private function getTechInfo($tech)
    {
        return [
            'Group' => $tech->Item,
            'Brand' => $tech->Brand,
            'Product' => $tech->ProductId,
            'Status' => in_array($tech->ItemTechStatus, [ItemTech::INACTIVE, ItemTech::REMOVED]) ? $tech->ItemTechStatus : $tech->Status,
            'AssetId' => $tech->AssetId,
        ];
    }

    private function getTechDetails($tech, $costTypeAttributes, $statusDates, $techAttributes)
    {
        return array_merge([
            'Description' => $tech->ProductDescription ?? '-',
            'Features' => $tech->Features ?? '-',
            'Location' => $tech->LocationId ?? '-',
            'Department' => $tech->Department ?? '-',
            'Assignee' => $tech->AssignId ?? '-',
            'CostCenter' => $tech->CostCenter ?? '-',
            'Technology Type' => $tech->TechType,
            'Created Date' => $this->formatDataBaseDate($tech->CreatedAt),
            'Order Number' => $tech->PurchaseOrderNo ?? '-',
            'Purchase Date' => $this->formatDate($tech->PurchaseDt),
            'Warranty End Date' => $this->formatDate($tech->WarrantyEndDt),
            'End Of Life' => $this->formatDate($tech->EndOfLife),
            'Comment' => $tech->Comment ?? '-',
            'Payment Partner' => $tech->PaymentPartnerName ?? '-',
            'Cost Type' => $tech->CostTypeName ?? '-',
            'First Payment Date' => $this->formatDate($tech->FirstPaymentDate),
            'Renewal Date' => $this->formatDate($tech->RenewalDate),
            'Last Payment Date' => $this->formatDate($tech->LastPaymentDate),
            'Payment Type' => $tech->PaymentType ?? '-',
            'Payment Period' => $tech->PaymentPeriod ?? '-',
            'Budget Payment Currency' => $tech->BudgetCurrency ?? '-',
            'Budget Payment' => $tech->BudgetPaymentValue ?? '-',
            'Actual Payment Currency' => $tech->ActualCurrency ?? '-',
            'Actual Payment' => $tech->ActualPayment ?? '-'
        ],
            $this->getItemTechAttributesValues($tech, $costTypeAttributes),
            $this->statusChangeDateValues($tech, $statusDates),
            $this->getItemTechAttributesValues($tech, $techAttributes)
        );
    }

    private function formatDataBaseDate($date)
    {
        return Carbon::createFromFormat(DATE_FORMAT_DB, $date)->format(DATE_FORMAT_UI_US);
    }

    private function getTechPartners($techInfo)
    {
        $partners = [];
        $techPartners = (new Technology)->getAction($this->request, 'getTechnologyPartner');
        foreach ($techPartners as $partner) {
            $temp = [];
            $temp = array_merge($temp, $techInfo);
            $temp['Business Name'] = $partner->BusinessName;
            $temp['Partner Type'] = $partner->PartnerType;
            $temp['Contract Status'] = $partner->Status ?? '-';
            $temp['ContractId'] = $partner->ContractId ?? '-';
            if (is_null($partner->IsDynamic)) {
                $functionValue = '-';
            } else {
                $functionValue = $partner->IsDynamic ? 'Dynamic' : 'Static';
            }
            $temp['Function'] = $functionValue;
            $temp['ContractStartDate'] = $partner->ContractStartDate ? getHelperFunctions()->dateFormat($partner->ContractStartDate, DATE_FORMAT_UI_US) : '-';
            $temp['ContractEndDate'] = $partner->ContractSEndDate ? getHelperFunctions()->dateFormat($partner->ContractSEndDate, DATE_FORMAT_UI_US) : '-';
            array_push($partners, $temp);
        }
        return $partners;
    }

    private function getTechLocation($tech)
    {
        $techLocation = $this->getTechnologyLocation($tech->AddressBookId);
        $getUser = ItemAssigned::where('ItemAssignedId', $tech->ItemAssignId)
                    ->selectRaw('AssignedEmail as Email, concat(FirstName," ",ifnull(LastName, "")) as Name')
                    ->first();

        return [
            'Group' => $tech->Item,
            'Product_name' => $tech->ProductId,
            'Brand' => $tech->Brand,
            'Asset ID' => $tech->AssetId,
            'Department ID' => $tech->DepartmentId,
            'Department Name' => $tech->Department,
            'Name' => $getUser->Name,
            'Email' => $getUser->Email,
            'Mobile Number' => $getUser->MobileNo ?? '-',
            'User Status' => $getUser->UserStatus ?? '-',
            'Position' => $getUser->Position ?? '-',
            'Employee ID' => $techLocation->AssignedId,
            'Location ID' => $techLocation->LocationTypeId,
            'LocationName' => $techLocation->location->LocationTypeName,
            'Building Name' => $techLocation->BuildingName ?? '-',
            'Building Number' => $techLocation->BuildingNo ?? '-',
            'Floor' => $techLocation->Floor ?? '-',
            'Room' => $techLocation->Room ?? '-',
            'Street Address 1' => $techLocation->StreetAddress1 ?? '-',
            'Street Address 2' => $techLocation->StreetAddress2 ?? '-',
            'City' => $techLocation->City ?? '-',
            'State  ' => $techLocation->State ?? '-',
            'Zip' => $techLocation->Zip ?? '-',
            'Country' => $techLocation->Country ?? '-',
        ];
    }

    private function getTechHierarchy($tech, $techInfo)
    {
        try {
            $techHierarchy = $this->module == TECHNOLOGY_PARENT ? Technology::getTechnologyParents($tech) : Technology::getTechnologyComponents($tech);
            $res = [];
            foreach ($techHierarchy as $parentArray) {
                foreach ($parentArray as $typeData) {
                    $res[] = array_merge($techInfo, [
                        'Brand Name' => $typeData->Brand,
                        'Component Type' => $typeData->TechnologyType,
                        'Product Name' => $typeData->ModelProductName,
                        'Parent AssetId' => $typeData->AssetId,
                        'Parent Status' => $typeData->Status,
                        'Description' => $typeData->Description ?? '-',
                        'Action Date' => $this->formatDataBaseDate($typeData->ActionDate),
                    ]);
                }
            }
            return $res;
        } catch (\Exception $e) {
            Log::channel(EXPORT_FILES_LOG_CHANNEL)->error("Error while getting the technology hierarchy export", [
                'error' => $e->getMessage()
            ]);
        }
    }

    private function formatDate($date)
    {
        return $date ? '="' . getHelperFunctions()->dateFormat($date, DATE_FORMAT_UI_US) . '"' : '-';
    }

    /**
     * get technology location
     */
    private function getTechnologyLocation($addressBookId) {
        try {
            return AddressBook::with('location')
                ->select(
                    'LocationTypeId',
                    'BuildingName',
                    'BuildingNo',
                    'Room',
                    'Floor',
                    'StreetAddress1',
                    'StreetAddress2',
                    'City',
                    'State',
                    'Zip',
                    'Country'
                )
                ->where('AddressBookId', $addressBookId)->first();
        } catch (\Exception $e) {
            Log::channel(EXPORT_FILES_LOG_CHANNEL)->error("Error while getting the technology location export",[
                'error' => $e->getMessage()
            ]);
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * get status change date values
     */
    private function statusChangeDateValues($techDetails, $statusDates) {
        $statusDatesValues = [];
        foreach ($statusDates as $date) {
            if ($date == $techDetails->Status . ' ' . self::DATE_COLUMN) {
                $statusDatesValues[$date] = $techDetails->StatusChangeDt ? $this->formatDate($techDetails->StatusChangeDt) : '-';
            } else {
                $statusDatesValues[$date] = '-';
            }
        }
        return $statusDatesValues;
    }

    /**
     * get status change date values
     */
    private function getItemTechAttributesValues($techDetails, $techAttributes) {
        $attributesValueArray = [];
        foreach ($techAttributes as $attribute => $dataType) {
            $attributesValueArray[$attribute] = $this->processAttribute($techDetails, $attribute, $dataType);
        }
        return $attributesValueArray;
    }

    private function processAttribute($techDetails, $attribute, $dataType) {
        $isDateTimeValid = $dataType === 'DateTime' && !empty($techDetails->{$attribute});
        if ($isDateTimeValid) {
            $date = date_create($techDetails->{$attribute});
            $date = '="' . date_format($date, DATE_FORMAT_UI_US) . '"';
            return $date;
        }
        if ($techDetails->{$attribute}) {
            return $techDetails->{$attribute};
        }
        return '-';
    }
}
