<?php

namespace App\Models\Technology;

use App\Models\Company\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class ItemTechView extends Model
{
    protected $table = 'ItemTech'; // Original table name (if needed)

    /**
     * Get asset data with all required joins.
     */
    public static function getAssetData($clientId = null, $itemTechId = null)
    {
        // Fetch dynamic headers for attributes
        $headers = self::fetchDynamicHeadersForAttributes($clientId);

        // Fetch dynamic headers for attributes
        $costTypeHeaders = self::fetchDynamicHeadersForCostAttributes($clientId);

        // Get attributes subquery
        $attributesSubQuery = self::getAttributesSubQuery($headers, $clientId);

        //Get cost type attributes subquery
        $costTypeAttributesSubQuery = self::getCostTypeAttributesSubQuery($costTypeHeaders, $clientId);

        // Create the main subquery with all joins and filters
        $subQuery = DB::table('ItemTech as it')
            ->selectRaw("
                tg.GroupName AS Item,
                tg.GroupName AS GroupName,
                b.BrandName AS Brand,
                mas.ProductId AS ProductId,
                it.ItemTechStatus AS ItemTechStatus,
                sta.LifeCycleStatusName AS Status,
                it.AssetId AS AssetId,
                lty.LocationTypeName AS LocationId,
                lty.LocationTypeName AS LocationName,
                dept.DepartmentName AS Department,
                assign.AssignedName AS AssignId,
                it.CostCenter AS CostCenter,
                tt.TechType AS TechType,
                it.CreatedAt AS CreatedAt,
                mas.ProductDescription AS ProductDescription,
                mas.ProductFeatures AS Features,
                it.PurchaseOrderNo AS PurchaseOrderNo,
                it.PurchaseDt AS PurchaseDt,
                it.WarrantyEndDt AS WarrantyEndDt,
                it.StatusChangeDt AS StatusChangeDt,
                mas.EndOfLife AS EndOfLife,
                it.Comment AS Comment,
                c.CompanyName AS PaymentPartnerName,
                ct.CostTypeName AS CostTypeName,
                tc.FirstPaymentDate AS FirstPaymentDate,
                tc.LastPaymentDate AS LastPaymentDate,
                tc.RenewalDate AS RenewalDate,
                pt.PaymentTypeName AS PaymentType,
                pp.PaymentPeriodName AS PaymentPeriod,
                cur1.CurrencyCode AS BudgetCurrency,
                tc.BudgetPaymentValue AS BudgetPaymentValue,
                cur2.CurrencyCode AS ActualCurrency,
                tc.LastActualPaymentValue AS ActualPayment,
                COALESCE(ai.TAG) AS Agent,
                attr.*,
                costattr.*,
                it.ClientId AS ClientId,
                it.ItemAssignedId AS ItemAssignId,
                a.AddressBookId AS AddressBookId,
                dept.DepartmentId AS DepartmentId,
                it.TechTypesId AS TechTypesId,
                tg.TechGroupId AS TechGroupId,
                it.SupplierId AS SupplierId,
                it.SupportPartnerId AS SupportPartnerId
            ")
            ->join('Brand as b', 'b.BrandId', '=', 'it.BrandId')
            ->join('TechTypes as tt', 'tt.TechTypesId', '=', 'it.TechTypesId')
            ->join('TechGroup as tg', 'tg.TechGroupId', '=', 'it.TechGroupId')
            ->join('LifeCycleStatus as sta', function ($join) {
                $join->on('sta.LifeCycleStatusId', '=', 'it.LifeCycleStatusId')
                    ->on('sta.TechTypesId', '=', 'it.TechTypesId');
            })
            ->leftJoin('TechCostItemTechLink as tcitl', 'tcitl.ItemTechId', '=', 'it.ItemTechId')
            ->leftJoin('TechCost as tc', 'tc.TechCostId', '=', 'tcitl.TechCostId')
            ->leftJoin('CostType as ct', 'ct.CostTypeId', '=', 'tc.CostTypeId')
            ->leftJoin('PaymentType as pt', 'pt.PaymentTypeId', '=', 'tc.PaymentTypeId')
            ->leftJoin('PaymentPeriod as pp', 'pp.PaymentPeriodId', '=', 'tc.PaymentPeriodId')
            ->leftJoin('Company as c', 'c.CompanyId', '=', 'tc.PaymentPartnerId')
            ->leftJoin('Company as com', function ($join) {
                $join->on('com.CompanyId', '=', 'it.SupplierId')
                     ->whereIn('com.CompanyStatus', [Company::ACTIVE, Company::INVITED]);
            })
            ->leftJoin('Company as com1', function ($join) {
                $join->on('com1.CompanyId', '=', 'it.SupportPartnerId')
                     ->whereIn('com1.CompanyStatus', [Company::ACTIVE, Company::INVITED]);
            })
            ->leftJoin('Currency as cur1', 'cur1.CurrencyId', '=', 'tc.BudgetCurrencyID')
            ->leftJoin('Currency as cur2', 'cur2.CurrencyId', '=', 'tc.ActualPaymentCurrencyID')
            ->join('Department as dept', 'dept.DepartmentId', '=', 'it.DepartmentId')
            ->join('v_ItemAssigned as assign', 'assign.ItemAssignedId', '=', 'it.ItemAssignedId')
            ->join('BrandProductMaster as mas', 'mas.BrandProductId', '=', 'it.BrandProductId')
            ->join('AddressBook as a', 'a.AddressBookId', '=', 'it.AddressBookId')
            ->join('LocationType as lty', 'lty.LocationTypeId', '=', 'a.LocationTypeId')
            ->leftJoinSub($attributesSubQuery, 'attr', function ($join) {
                $join->on('it.ItemTechId', '=', 'attr.ItemTechId');
            })
            ->leftJoinSub($costTypeAttributesSubQuery, 'costattr', function ($join) {
                $join->on('it.ItemTechId', '=', 'costattr.CostItemTechId');
            })
            ->leftJoin(DB::raw("
                (
                    SELECT
                        EntityId,
                        ItemTechId,
                        DataSourceId,
                        MatchedAssetsStatus,
                        ClientId,
                        row_number() OVER (PARTITION BY ItemTechId ORDER BY UpdatedAt DESC) AS rn
                    FROM MatchedAssets
                    WHERE ClientId = {$clientId} AND MatchedAssetsStatus = 'Active'
                ) AS ma
            "), function ($join) {
                $join->on('ma.ItemTechId', '=', 'it.ItemTechId')
                    ->where('ma.rn', '=', 1);
            })
            ->leftJoin(config('database.connections.mysql_ocs.database') . '.accountinfo as ai', function ($join) use ($clientId) {
                $join->on('ma.EntityId', '=', 'ai.HARDWARE_ID')
                    ->where('ma.ClientId', '=', $clientId)
                    ->where('ma.DataSourceId', '=', 1);
            });

        // Use fromSub to wrap the main query as a subquery
        return DB::table(DB::raw("({$subQuery->toSql()}) as vd"))
            ->mergeBindings($subQuery)
            ->when($itemTechId, function ($query) use ($itemTechId) {
                return $query->where('vd.ItemTechId', '=', $itemTechId);
            });
    }


    /**
     * Subquery to get attribute data.
     */
    private static function getAttributesSubQuery($headers, $clientId)
    {
        $mandatoryAttributes = self::fetchMandatoryAttributes();

        $columns = collect($mandatoryAttributes)->map(function ($attribute) {
            $customName = match (strtolower($attribute->AttributeName)) {
                'static ip address' => 'IP Address',
                default => $attribute->AttributeName,
            };

            return "MAX(CASE WHEN AttributeId = '{$attribute->TechAttributesId}' THEN TechAttributeValue END) AS `{$customName}`";
        });

        if (!empty($headers)) {
            $columns = $columns->merge(explode(', ', $headers));
        }

        $selectColumns = $columns->implode(', ');

        return DB::table(DB::raw("
            (
                SELECT
                    ita.ItemTechId,
                    $selectColumns
                FROM ItemTechAttributes ita
                JOIN ItemTech it ON it.ItemTechId = ita.ItemTechId
                WHERE it.ClientId = ?
                GROUP BY ita.ItemTechId
            ) as attr
        "))->addBinding($clientId, 'select');
    }

    /**
     * Subquery to get cost type attribute data.
     */
    private static function getCostTypeAttributesSubQuery($headers, $clientId)
    {
        $columns = collect(explode(', ', $headers));

        $selectColumns = $columns->implode(', ');

        return DB::table(DB::raw("
            (
                SELECT
                    tcitl.ItemTechId as CostItemTechId,
                    $selectColumns
                FROM TechCostAttribute tca
                JOIN TechCost tc on tca.TechCostId = tc.TechCostId and tca.ClientId = ? and tc.ClientId = ?
                JOIN TechCostItemTechLink tcitl on tcitl.TechCostId = tc.TechCostId and tc.ClientId = ? and tcitl.ClientId = ?
                GROUP BY tcitl.ItemTechId
            ) as costattr
        "))->addBinding([$clientId, $clientId, $clientId, $clientId], 'select');
    }


    /**
     * Fetch mandatory attribute IDs dynamically.
     */
    public static function fetchMandatoryAttributes()
    {
        $mandatoryNames = [MACADDRESS, SERIALNUMBER, HOSTNAME, STATIC_IP_ADDRESS, PRODUCT_VERSION, VERIFIED_DATE];

        return DB::table('TechAttributes')
            ->where('TechAttributesStatus', ACTIVE)
            ->whereIn('AttributeName', $mandatoryNames)
            ->get(['TechAttributesId', 'AttributeName'])
            ->toArray();
    }

    /**
     * Subquery to get attribute data with mandatory attributes.
     */
    public static function fetchDynamicHeadersForAttributes($clientId)
    {
        $clientId = (int) $clientId;

        // Fetch dynamic headers for attributes only if available in ItemTechAttributes
        return DB::table('TechAttributes AS ta')
            ->join('ItemTechAttributes AS ita', 'ita.AttributeId', '=', 'ta.TechAttributesId')
            ->where('TechAttributesStatus', ACTIVE)
            ->whereNotIn('AttributeName', [MACADDRESS, SERIALNUMBER, HOSTNAME, STATIC_IP_ADDRESS, PRODUCT_VERSION, VERIFIED_DATE])
            ->whereExists(function ($query) use ($clientId) {
                $query->select(DB::raw(1))
                    ->from('ItemTech AS it')
                    ->whereRaw('ita.ItemTechId = it.ItemTechId')
                    ->where('it.ClientId', $clientId);
            })
            ->selectRaw("
                GROUP_CONCAT(
                    DISTINCT CONCAT(
                        'MAX(CASE WHEN AttributeId = ''', ta.TechAttributesId, ''' THEN TechAttributeValue END) AS \"', ta.AttributeName, '\"'
                    ) SEPARATOR ', '
                ) AS headers
            ")
            ->value('headers');
    }

    public static function fetchDynamicHeadersForCostAttributes()
    {
        return DB::table('CostTypeAttribute as cta')
            ->join('TechCostAttribute as tca', 'tca.CostTypeAttributeId', '=', 'cta.CostTypeAttributeId')
            ->where('cta.Status', ACTIVE)
            ->selectRaw("
                GROUP_CONCAT(
                    DISTINCT CONCAT(
                        'MAX(CASE WHEN CostTypeAttributeId = ''', tca.CostTypeAttributeId, ''' THEN tca.CostTypeAttributeValue END) AS \"', cta.CostTypeAttributeName, '\"'
                    ) SEPARATOR ', '
                ) AS headers
            ")
            ->value('headers');
    }
}
