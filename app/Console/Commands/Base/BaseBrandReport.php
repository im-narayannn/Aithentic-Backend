<?php

namespace App\Console\Commands\Base;

use App\Models\Company\Company;
use App\Models\Technology\ItemTech;
use Illuminate\Support\Facades\DB;

class BaseBrandReport
{
 /**
     * @var object
     */
    public $request;

    /**
     * @var array
     */
    public $response=[];

    /**
     * @param $request
     * @return array
     */
    public function brandSupportPartnerBudgetData($request)
    {
        try {
            $this->request = $request;
            $response = [];
            $data = DB::table('v_it_pack_brand_support_partner_budget_check')
                        ->select('ClientName', 'BrandName', 'GroupName', 'TechType', 'SupportPartnerName', 'AssetCount', 'BudgetTotal')
                        ->orderByRaw("BrandName ASC, SupportPartnerName ASC, TechType ASC, GroupName ASC, AssetCount ASC, BudgetTotal ASC")
                        ->where('ClientId', $this->request->ClientId)->get();
            $industry = industry($this->request->CompanyId);
            $revenue = $industry ? $industry->Revenue : 0;
            $totalAssets = DB::table('v_ItemTech as it')
                                ->join('TechCostItemTechLink as tcl', 'it.ItemTechId', '=', 'tcl.ItemTechId')
                                ->join('TechCost as tc', 'tc.TechCostId', '=', 'tcl.TechCostId')
                                ->whereRaw('it.ClientId = ?', [$this->request->ClientId])
                                ->whereRaw('it.ItemTechStatus = ?', [ACTIVE])
                                ->whereNotIn('it.LifeCycleStatusName', [
                                    ItemTech::DISPOSEDNAME,
                                    ItemTech::CANCELLEDNAME,
                                    ItemTech::NOTREQUIRED
                                ])
                                ->selectRaw('it.ItemTechId, tc.BudgetPaymentValue, it.SupportPartnerId, it.BrandId')->get();
            $noBudget = $totalAssets->where('BudgetPaymentValue', null)->where('SupportPartnerId', '<>', null)->where('BrandId', '<>', null)->count();
            $noSupportPartner = $totalAssets->where('SupportPartnerId', null)->where('BudgetPaymentValue', '<>', null)->where('BrandId', '<>', null)->count();
            $noBrand = $totalAssets->where('BrandId', null)->where('SupportPartnerId', '<>', null)->where('BudgetPaymentValue', '<>', null)->count();
            $noBudgetAndSupportPartner = $totalAssets->where('BudgetPaymentValue', null)->where('SupportPartnerId', null)->where('BrandId', '<>', null)->count();
            $noBrandAndSupportPartner = $totalAssets->where('BrandId', null)->where('BudgetPaymentValue', '<>', null)->where('SupportPartnerId', null)->count();
            $noBudgetAndBrand = $totalAssets->where('BrandId', null)->where('BudgetPaymentValue', null)->where('SupportPartnerId', '<>', null)->count();
            $noBudgetAndBrandAndSupportPartner = $totalAssets->where('BrandId', null)->where('BudgetPaymentValue', null)->where('SupportPartnerId', null)->count();
            $totalAssets = $noBudget + $noSupportPartner + $noBudgetAndSupportPartner + $noBrand + $noBrandAndSupportPartner + $noBudgetAndBrand + $noBudgetAndBrandAndSupportPartner;
            $companyName = Company::find($this->request->CompanyId)->CompanyName;

            $mainData = [];
            foreach($data as $singleRow) {
                array_push($mainData, [$singleRow->BrandName, $singleRow->SupportPartnerName, $singleRow->TechType, $singleRow->GroupName, $singleRow->AssetCount, $singleRow->BudgetTotal]);
            }
            $response['Data'] = $mainData;
            $response['totalAssets'] = $totalAssets;
            $response['Revenue'] = $revenue;
            $response['noBudget'] = $noBudget;
            $response['noSupportPartner'] = $noSupportPartner;
            $response['noBrand'] = $noBrand;
            $response['noBudgetAndSupportPartner'] = $noBudgetAndSupportPartner;
            $response['noBrandAndSupportPartner'] = $noBrandAndSupportPartner;
            $response['noBudgetAndBrand'] = $noBudgetAndBrand;
            $response['noBudgetAndBrandAndSupportPartner'] = $noBudgetAndBrandAndSupportPartner;
            $response['Industry'] = $industry;
            $response['CompanyName'] = $companyName;

            return $response;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }
}
