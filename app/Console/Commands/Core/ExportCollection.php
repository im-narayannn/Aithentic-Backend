<?php
namespace App\Console\Commands\Core;
ini_set('memory_limit',-1);

use App\Console\Commands\collection;
use App\Console\Commands\ITPerformance\BrandBudgetData;
use App\Console\Commands\ITPerformance\BrandSupplierBudgetData;
use App\Console\Commands\ITPerformance\BrandSupportPartnerBudgetData;
use App\Console\Commands\ITPerformance\CriticalAgedAssets;
use App\Console\Commands\ITPerformance\ForecastAndYTDData;
use App\Console\Commands\ITPerformance\ITSpendAssetsFY;
use App\Console\Commands\ITPerformance\PastDueRenewalAssets;
use App\Console\Commands\ITPerformance\SupplierBudgetCheck;
use App\Console\Commands\ITPerformance\SupplierLocationBudgetCheck;
use App\Console\Commands\ITPerformance\SupportPartnerBudgetCheck;
use App\Console\Commands\ITPerformance\TechnologySpendForecast;
use App\Console\Commands\ITPerformance\UpcomingEOLForecast;
use App\Console\Commands\ITPerformance\UpcomingRenewalAssets;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use function App\Console\Commands\sizeof;

/**
  | This class used to create multiple sheets
  | returning object of sheets array
 */
class ExportCollection implements WithMultipleSheets
{
    /**
     * @var collection
     */
    public $collection;

    /**
     * @var string
     */
    public $filePath = '';

    /**
     * @var array
     */
    public $heading = [];

    /**
     * @var string
     */
    public $mode = 'bulk';

    /**
     * @var string
     */
    public $module = '';

    /**
     * @var array
     */
    public $data = [];

    /**
     * @var int
     */
    public $year;

    /**
     * @var array
     */
    protected $sheets =[];

    /**
     * @param $collection
     * @param $heading
     */
    public function __construct($collection, $heading, $module = null, $data =[])
    {
        $this->collection = $collection;
        $this->heading = $heading;
        $this->data = $data;
        $this->year = Carbon::now()->year;
        $this->module = $module;
    }

    /**
     * @return array
     */
    public function sheets(): array {
        $excludedModules = [PARTNER_SHEETS, AGING_ANALYTICS, SPEND_FORECAST, TECHNOLOGY_TEMPLATE, SOFTWARE_OBSOLESCENCE];
        if (!in_array($this->module, $excludedModules)) {
            $this->sheets[] = new BaseCollectionParse($this->year, 0, $this->heading, $this->data->toArray(), RECORDS_COUNT);
        } elseif ($this->module == SOFTWARE_OBSOLESCENCE) {
            $this->sheets['Expired'] = new BaseCollectionParse($this->year, 0, $this->heading, $this->data['Expired'], RECORDS_COUNT, 'Expired');
            $this->sheets['Upcoming'] = new BaseCollectionParse($this->year, 0, $this->heading, $this->data['Upcoming'], RECORDS_COUNT, 'Upcoming');
        } elseif ($this->module == TECHNOLOGY_TEMPLATE) {
            $this->sheets[] = new DownloadTemplate($this->year, 0, $this->heading, $this->data->toArray(), RECORDS_COUNT);
        } else {
            foreach ($this->data as $key => $value) {
                switch ($key) {
                    case SUPPLIER_BUDGET_CHECK:
                        $this->sheets[$key] = new SupplierBudgetCheck($this->heading, $value);
                        break;
                    case SUPPORT_PARTNER_BUDGET_CHECK:
                        $this->sheets[$key] = new SupportPartnerBudgetCheck($this->heading, $value);
                        break;
                    case SUPPLIER_LOCATION_BUDGET_CHECK:
                        $this->sheets[$key] = new SupplierLocationBudgetCheck($this->heading, $value);
                        break;
                    case FORECAST_AND_YTD_DATA:
                        $this->sheets[$key] = new ForecastAndYTDData($this->heading, $value);
                        break;
                    case BRAND_BUDGET_CHECK:
                        $this->sheets[$key] = new BrandBudgetData($this->heading, $value);
                        break;
                    case BRAND_SUPPLIER_BUDGET_CHECK:
                        $this->sheets[$key] = new BrandSupplierBudgetData($this->heading, $value);
                        break;
                    case BRAND_SUPPORT_PARTNER_BUDGET_CHECK:
                        $this->sheets[$key] = new BrandSupportPartnerBudgetData($this->heading, $value);
                        break;
                    case CRITICAL_AGED_ASSET:
                        $this->sheets[$key] = new CriticalAgedAssets($this->heading, $value);
                        break;
                    case PAST_DUE_RENEWALS_ASSET:
                        $this->sheets[$key] = new PastDueRenewalAssets($this->heading, $value);
                        break;
                    case UPCOMING_RENEWALS_ASSET:
                        $this->sheets[$key] = new UpcomingRenewalAssets($this->heading, $value);
                        break;
                    case UPCOMING_EOL_ASSET:
                        $this->sheets[$key] = new UpcomingEOLForecast($this->heading, $value);
                        break;
                    case TECHNOLOGY_SPEND_FORECAST:
                        $this->sheets[$key] = new TechnologySpendForecast($this->heading, $value);
                        break;
                    case IT_SPEND_FY:
                        $this->sheets[$key] = new ITSpendAssetsFY($this->heading, $value);
                        break;
                    default:
                        $this->sheets = [];
                }
            }

        }
        return $this->sheets;
    }
}
