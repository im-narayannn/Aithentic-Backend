<?php

namespace App\Services\v8\ComponentCache\Components;

use App\Exceptions\CustomException;
use App\Models\Company\Company;
use App\Models\Technology\ItemTech;
use App\Services\v8\ComponentCache\ComponentCacheable;
use Illuminate\Support\Facades\DB;

class SupplierBudget implements ComponentCacheable
{
    public function generate(int $clientId): array
    {
        try {
            $companyId = DB::table('CompanyClientLink')
                ->where('ClientId', $clientId)
                ->value('CompanyId');
            $response = [];
            $data = DB::table('v_it_pack_supplier_budget_check')
                ->select('ClientName', 'GroupName', 'TechType', 'SupplierName', 'AssetCount', 'BudgetTotal')
                ->orderByRaw("SupplierName ASC, TechType ASC, GroupName ASC, AssetCount ASC, BudgetTotal ASC")
                ->where('ClientId', $clientId)->get();
            $industry = industry($companyId);
            $revenue = $industry ? $industry->Revenue : 0;
            $totalAssets = DB::table(V_ITEM_TECH_ALIAS)
                ->join('TechCostItemTechLink as tcl', 'it.ItemTechId', '=', 'tcl.ItemTechId')
                ->join('TechCost as tc', 'tc.TechCostId', '=', 'tcl.TechCostId')
                ->whereRaw('it.ClientId = ?', [$clientId])
                ->whereRaw('it.ItemTechStatus = ?', [ACTIVE])
                ->whereNotIn('it.LifeCycleStatusName', [
                    ItemTech::DISPOSEDNAME,
                    ItemTech::CANCELLEDNAME,
                    ItemTech::NOTREQUIRED
                ])
                ->where('TechTypesId', '<>', ItemTech::FREEWARE)
                ->selectRaw('it.ItemTechId, tc.BudgetPaymentValue, it.SupplierId')->get();
            $noBudget = $totalAssets->where('BudgetPaymentValue', null)
                ->where('SupplierId', '<>', null)->count();
            $noSupplier = $totalAssets->where('SupplierId', null)
                ->where('BudgetPaymentValue', '<>', null)->count();
            $noBudgetAndSupplier = $totalAssets->where('BudgetPaymentValue', null)
                ->where('SupplierId', null)->count();
            $totalAssets = $noBudget + $noSupplier + $noBudgetAndSupplier;
            $companyName = Company::find($companyId)->CompanyName;

            $mainData = [];
            foreach ($data as $singleRow) {
                array_push($mainData, [$singleRow->SupplierName, $singleRow->TechType, $singleRow->GroupName, $singleRow->AssetCount, $singleRow->BudgetTotal]);
            }
            $response['Data'] = $mainData;
            $response['totalAssets'] = $totalAssets;
            $response['Revenue'] = $revenue;
            $response['noBudget'] = $noBudget;
            $response['noSupplier'] = $noSupplier;
            $response['noBudgetAndSupplier'] = $noBudgetAndSupplier;
            $response['Industry'] = $industry;
            $response['CompanyName'] = $companyName;
            return $response;
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }

    public function key(int $clientId): string
    {
        return "cache:client:{$clientId}:dashboard:it_performence:supplier_budget";
    }

    public function ttl(): int
    {
        return 86400; // 24 hours in seconds
    }
}
