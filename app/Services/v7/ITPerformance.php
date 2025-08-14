<?php

namespace App\Services\v7;

use App\Console\Commands\Base\BaseBrandReport;
use App\Console\Commands\Base\BaseITPerformance;
use App\Events\v8\ExportFiles;
use App\Services\v8\ComponentCache\ComponentCacheManager;
use App\Services\v8\ComponentCache\Components\BrandAndSupplierBudget;
use App\Services\v8\ComponentCache\Components\BrandBudget;
use App\Services\v8\ComponentCache\Components\CriticalAgedAssets;
use App\Services\v8\ComponentCache\Components\FiscalYearForecast;
use App\Services\v8\ComponentCache\Components\FiveYearForecast;
use App\Services\v8\ComponentCache\Components\ITSpendForecast;
use App\Services\v8\ComponentCache\Components\PastDueRenewals;
use App\Services\v8\ComponentCache\Components\SupplierAndLocationBudget;
use App\Services\v8\ComponentCache\Components\SupplierBudget;
use App\Services\v8\ComponentCache\Components\UpcomingEOLAssets;
use App\Services\v8\ComponentCache\Components\UpcomingRenewals;
use Exception;
use Symfony\Component\HttpFoundation\Response;

class ITPerformance
{
    /**
     * @var BaseITPerformance
     */
    protected $ITPerf;

    /**
     * @var BaseBrandReport
     */
    protected $BrandReport;

    /**
     * @var mixed
     */
    protected $response = [];

    /**
     * @var ComponentCacheManager
     */
    protected $componentCacheManager;

    /**
     * This constructor initializes instances of various report classes.
     *
     * @return void
     */
    public function __construct()
    {
        // Initialize an instance of the SupplierSupportBudget Report class
        $this->ITPerf = new BaseITPerformance();

        // Initialize an instance of the BaseBrandReport class
        $this->BrandReport = new BaseBrandReport();

        $this->componentCacheManager = new ComponentCacheManager();
    }

    public function getITPerformanceData($request)
    {
        try {
            switch ($request->SheetName) {
                case SUPPLIER_BUDGET_CHECK:
                    $this->response = $this->componentCacheManager->get(new SupplierBudget, $request->ClientId);
                    break;
                case SUPPORT_PARTNER_BUDGET_CHECK:
                    $this->response = $this->ITPerf->supportPartnerAndBudgetPaymentData($request);
                    break;
                case SUPPLIER_LOCATION_BUDGET_CHECK:
                    $this->response = $this->componentCacheManager->get(new SupplierAndLocationBudget, $request->ClientId);
                    break;
                case BRAND_BUDGET_CHECK:
                    $this->response = $this->componentCacheManager->get(new BrandBudget, $request->ClientId);
                    break;
                case BRAND_SUPPLIER_BUDGET_CHECK:
                    $this->response = $this->componentCacheManager->get(new BrandAndSupplierBudget, $request->ClientId);
                    break;
                case BRAND_SUPPORT_PARTNER_BUDGET_CHECK:
                    $this->response = $this->BrandReport->brandSupportPartnerBudgetData($request);
                    break;
                case FORECAST_AND_YTD_DATA:
                    $this->response = $this->componentCacheManager->get(new FiscalYearForecast, $request->ClientId);
                    break;
                case CRITICAL_AGED_ASSET:
                    $this->response = $this->componentCacheManager->get(new CriticalAgedAssets, $request->ClientId);
                    break;
                case PAST_DUE_RENEWALS_ASSET:
                    $this->response = $this->componentCacheManager->get(new PastDueRenewals, $request->ClientId);
                    break;
                case UPCOMING_RENEWALS_ASSET:
                    $this->response = $this->componentCacheManager->get(new UpcomingRenewals, $request->ClientId);
                    break;
                case UPCOMING_EOL_ASSET:
                    $this->response = $this->componentCacheManager->get(new UpcomingEOLAssets, $request->ClientId);
                    break;
                case TECHNOLOGY_SPEND_FORECAST:
                    $this->response = $this->componentCacheManager->get(new FiveYearForecast, $request->ClientId);
                    break;
                case IT_SPEND_FY:
                    $this->response = $this->componentCacheManager->get(new ITSpendForecast, $request->ClientId);
                    break;
            }
            return $this->response;
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }


    /**
     * export techonology performance data
     */
    public static function exportPerformanceData($request)
    {
        try {
            broadcast(new ExportFiles(PARTNER_SHEETS, (object)$request->all(), auth('api')->user()));
            return ['status' => Response::HTTP_OK];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * export techonology performance data for brands
     */
    public static function exportAgingAnalyticsSheets($request)
    {
        try {
            broadcast(new ExportFiles(AGING_ANALYTICS, (object)$request->all(), auth('api')->user()));
            return ['status' => Response::HTTP_OK];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * export techonology performance data
     */
    public static function exportSpendForecasts($request)
    {
        try {
            broadcast(new ExportFiles(SPEND_FORECAST, (object)$request->all(), auth('api')->user()));
            return ['status' => Response::HTTP_OK];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * export techonology performance data in zip format
     */
    public static function exportITPerformanceZipReports($request)
    {
        try {
            broadcast(new ExportFiles(ZIP_IT_REPORTS, (object)$request->all(), auth('api')->user()));
            return ['status' => Response::HTTP_OK];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }
}
