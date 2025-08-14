<?php

namespace App\Services\v8\ComponentCache\Components;

use App\Exceptions\CustomException;
use App\Models\Company\Company;
use App\Models\Technology\ItemTech;
use App\Services\v8\ComponentCache\ComponentCacheable;
use Illuminate\Support\Facades\DB;

class SupplierAndLocationBudget implements ComponentCacheable
{
    public function generate(int $clientId): array
    {
        try {
            $companyId = DB::table('CompanyClientLink')
                ->where('ClientId', $clientId)
                ->value('CompanyId');
            $response = [];
            $data = DB::table('v_it_pack_supplier_location_budget_check')
                ->select('ClientName', 'LocationName', 'GroupName', 'TechType', 'SupplierName', 'AssetCount', 'BudgetTotal')
                ->orderByRaw("SupplierName ASC, LocationName ASC, TechType ASC, GroupName ASC, AssetCount ASC, BudgetTotal ASC")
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
                ->selectRaw('it.ItemTechId, tc.BudgetPaymentValue, it.SupplierId, it.AddressBookId')->get();
            $noBudget = $totalAssets->where('BudgetPaymentValue', null)
                ->where('SupplierId', '<>', null)
                ->where('AddressBookId', '<>', null)
                ->count();
            $noSupplier = $totalAssets->where('SupplierId', null)
                ->where('BudgetPaymentValue', '<>', null)
                ->where('AddressBookId', '<>', null)
                ->count();
            $noLocation = $totalAssets->where('AddressBookId', null)
                ->where('SupplierId', '<>', null)
                ->where('BudgetPaymentValue', '<>', null)
                ->count();
            $noBudgetAndSupplier = $totalAssets->where('BudgetPaymentValue', null)
                ->where('SupplierId', null)
                ->where('AddressBookId', '<>', null)
                ->count();
            $nolocationAndSupplier = $totalAssets->where('AddressBookId', null)
                ->where('BudgetPaymentValue', '<>', null)
                ->where('SupplierId', null)
                ->count();
            $noBudgetAndLocation = $totalAssets->where('AddressBookId', null)
                ->where('BudgetPaymentValue', null)
                ->where('SupplierId', '<>', null)
                ->count();
            $noBudgetAndLocationAndSupplier = $totalAssets->where('AddressBookId', null)
                ->where('BudgetPaymentValue', null)
                ->where('SupplierId', null)
                ->count();
            $totalAssets = $noBudget + $noSupplier + $noBudgetAndSupplier + $noLocation + $nolocationAndSupplier + $noBudgetAndLocation + $noBudgetAndLocationAndSupplier;
            $companyName = Company::find($companyId)->CompanyName;

            $mainData = [];
            foreach ($data as $singleRow) {
                array_push($mainData, [$singleRow->SupplierName, $singleRow->LocationName, $singleRow->TechType, $singleRow->GroupName, $singleRow->AssetCount, $singleRow->BudgetTotal]);
            }
            $response['Data'] = $mainData;
            $response['totalAssets'] = $totalAssets;
            $response['Revenue'] = $revenue;
            $response['noBudget'] = $noBudget;
            $response['noSupplier'] = $noSupplier;
            $response['noLocation'] = $noLocation;
            $response['noBudgetAndSupplier'] = $noBudgetAndSupplier;
            $response['nolocationAndSupplier'] = $nolocationAndSupplier;
            $response['noBudgetAndLocation'] = $noBudgetAndLocation;
            $response['noBudgetAndLocationAndSupplier'] = $noBudgetAndLocationAndSupplier;
            $response['Industry'] = $industry;
            $response['CompanyName'] = $companyName;

            return $response;
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage());
        }
    }

    public function key(int $clientId): string
    {
        return "cache:client:{$clientId}:dashboard:it_performence:supplier_by_location";
    }

    public function ttl(): int
    {
        return 86400; // 24 hours in seconds
    }
}
