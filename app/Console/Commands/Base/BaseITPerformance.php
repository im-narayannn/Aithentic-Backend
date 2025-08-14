<?php

namespace App\Console\Commands\Base;

use App\Models\Company\Company;
use App\Models\Technology\ItemTech;
use Illuminate\Support\Facades\DB;

class BaseITPerformance
{
    /**
     * @var object
     */
    public $request;

    /**
     * @param $request
     * @return array
     */
    public function supportPartnerAndBudgetPaymentData($request)
    {
        try {
            $this->request = $request;
            $response = [];
            $data = DB::table('v_it_pack_support_partner_budget_check')
                        ->select('ClientName', 'GroupName', 'TechType', 'SupportPartnerName', 'AssetCount', 'BudgetTotal')
                        ->orderByRaw("SupportPartnerName ASC, TechType ASC, GroupName ASC, AssetCount ASC, BudgetTotal ASC")
                        ->where('ClientId', $this->request->ClientId)->get();
            $industry = industry($this->request->CompanyId);
            $revenue = $industry ? $industry->Revenue : 0;
            $totalAssets = \DB::table(V_ITEM_TECH_ALIAS)
                                ->join('TechCostItemTechLink as tcl', 'it.ItemTechId', '=', 'tcl.ItemTechId')
                                ->join('TechCost as tc', 'tc.TechCostId', '=', 'tcl.TechCostId')
                                ->whereRaw('it.ClientId = ?', [$this->request->ClientId])
                                ->whereRaw('it.ItemTechStatus = ?', [ACTIVE])
                                ->whereNotIn('it.LifeCycleStatusName', [
                                    ItemTech::DISPOSEDNAME,
                                    ItemTech::CANCELLEDNAME,
                                    ItemTech::NOTREQUIRED
                                ])
                                ->selectRaw('it.ItemTechId, tc.BudgetPaymentValue, it.SupportPartnerId')->get();
            $noBudget = $totalAssets->where('BudgetPaymentValue', null)->where('SupportPartnerId', '<>', null)->count();
            $noSupportPartner = $totalAssets->where('SupportPartnerId', null)->where('BudgetPaymentValue', '<>', null)->count();
            $noBudgetAndSupportPartner = $totalAssets->where('BudgetPaymentValue', null)->where('SupportPartnerId', null)->count();
            $totalAssets = $noBudget + $noSupportPartner + $noBudgetAndSupportPartner;
            $companyName = Company::find($this->request->CompanyId)->CompanyName;

            $mainData = [];
            foreach($data as $singleRow) {
                array_push($mainData, [$singleRow->SupportPartnerName, $singleRow->TechType, $singleRow->GroupName, $singleRow->AssetCount, $singleRow->BudgetTotal]);
            }
            $response['Data'] = $mainData;
            $response['totalAssets'] = $totalAssets;
            $response['Revenue'] = $revenue;
            $response['noBudget'] = $noBudget;
            $response['noSupportPartner'] = $noSupportPartner;
            $response['noBudgetAndSupportPartner'] = $noBudgetAndSupportPartner;
            $response['Industry'] = $industry;
            $response['CompanyName'] = $companyName;
            return $response;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }
}
