<?php

namespace App\Repository\CCM;

use Illuminate\Support\Facades\DB;

/**
 * Class CCMColumns
 *
 * Provides a collection of static methods that return
 * column definitions and searchable fields used in various
 * compliance and security-related reports and queries.
 */
class CCMColumns
{
    /**
     * Get selected columns for compliance control data.
     *
     * @return array
     */
    public static function getComplianceColumns(): array
    {
        return [
            'ccs.ComplianceControlStatusId',
            'cc.ComplianceControlName AS Control',
            'cc.ComplianceControlId AS ComplianceControlId',
            'cs.ComplianceStandardName AS Standard',
            'ccs.ComplianceControlStatus AS Result',
            'ccs.ComplianceResourceAccountName AS AccountName',
            'ccs.ComplianceResourceAccountId'
        ];
    }

    /**
     * Get columns used for searching compliance control data.
     *
     * @return array
     */
    public static function getComplianceSearchColumns(): array
    {
        return [
            'cc.ComplianceControlName',
            'ccs.ComplianceControlStatus',
            'cs.ComplianceStandardName',
            'ccs.ComplianceResourceAccountName'
        ];
    }

    /**
     * Get selected columns for rule outcome compliance data.
     *
     * @return array
     */
    public static function getRuleOutcomesComplianceColumns(): array
    {
        return [
            'cr.ComplianceRuleName as Rule',
            'cr.ComplianceRulePriority as Priority',
            'ccrs.ComplianceRuleStatus as Result',
            'ccrs.ComplianceRuleStatusId as RuleStatusId',
            'ccrs.ComplianceRulesId',
        ];
    }

    /**
     * Get columns used for searching rule outcome compliance data.
     *
     * @return array
     */
    public static function getRuleOutcomesComplianceSearchColumns(): array
    {
        return [
            'cr.ComplianceRulePriority',
            'cr.ComplianceRuleName',
            'ccrs.ComplianceRuleStatus'
        ];
    }

    /**
     * Get selected columns for resource outcome compliance data.
     *
     * @return array
     */
    public static function getResourceOutcomesComplianceColumns(): array
    {
        return [
            'fcr.ComplianceResourceOutcome as Status',
            'fcr.ComplianceResourceRegion as Region',
            'fcr.ComplianceResourceDescription as Description',
            'fcr.ItemTechId as ItemTechId',
            'fcr.ComplianceResourceDisplayName as Product'
        ];
    }

    /**
     * Get columns used for searching resource outcome compliance data.
     *
     * @return array
     */
    public static function getResourceOutcomesComplianceSearchColumns(): array
    {
        return  [
            'fcr.ComplianceResourceOutcome',
            'fcr.ComplianceResourceRegion',
            'fcr.ComplianceResourceDescription',
            'pm.ProductDescription'
        ];
    }

    /**
     * Get selected columns for security recommendation data.
     *
     * @return array
     */
    public static function getSecurityColumns(): array
    {
        return [
            'sr.SecurityRecommendationId AS SecurityRecommendationId',
            'sr.SecurityRecommendationPriority AS Priority',
            'sc.SecurityCategoryName AS Category',
            'srl.SecurityServiceName AS Service',
            'sr.SecurityRecommendationTitle AS Action',
            'COUNT(srs.SecurityResourceId) AS Resources'
        ];
    }

    /**
     * Get columns used for searching security recommendation data.
     *
     * @return array
     */
    public static function getSecuritySearchColumns(): array
    {
        return [
            'Priority',
            'Category',
            'Service',
            'Action',
            'Resources'
        ];
    }

    /**
     * Get selected columns for security resource outcomes.
     *
     * @return array
     */
    public static function getResourceOutcomesSecurityColumns(): array
    {
        return [
            'srs.SecurityResourceOutcome as Status',
            'srs.SecurityResourceRegion as Region',
            'srs.ResourceDescription as Description',
            'srs.ItemTechId',
            'srs.SecurityResourceDisplayName as Product'
        ];
    }

    /**
     * Get columns used for searching security resource outcomes.
     *
     * @return array
     */
    public static function getResourceOutcomesSecuritySearchColumns(): array
    {
        return [
            'srs.SecurityResourceOutcome',
            'srs.SecurityResourceRegion',
            'srs.ResourceDescription',
            'srs.SecurityResourceDisplayName'
        ];
    }

    /**
     * Get selected columns for discount commitment data.
     *
     * @return array
     */
    public static function getDiscountCommitmentColumns(): array
    {
        return [
            'Id',
            'AccountName',
            'Family',
            'Term',
            'Region',
            'HourlyCommitment',
            'Utilization',
            'UpfrontCost',
            'SavingsAmount'
        ];
    }

    /**
     * Get columns used for searching discount commitment data.
     *
     * @return array
     */
    public static function getDiscountCommitmentSearchColumns(): array
    {
        return [
            'AccountName',
            'Family',
            'Term',
            'Region',
            'HourlyCommitment',
            'Utilization',
            'UpfrontCost',
            'SavingsAmount'
        ];
    }

    /**
     * Get selected columns for right-sizing recommendations.
     *
     * @return array
     */
    public static function getRightSizingColumns(): array
    {
        return [
            'sf.id as Id',
            'sf.AccountName as Account',
            'sf.ResizeTo as Resize-To',
            DB::raw('CEIL(sf.CurrentPrice * 10) / 10 AS `Current-Price`'),
            DB::raw('CEIL(sf.ProjectedPrice * 10) / 10 AS `Projected-Price`'),
            'sf.CurrentInstanceType as Product',
            DB::raw('null as `Group`'),
            DB::raw('null as `Asset-Id`'),
            DB::raw('null as `Assignee`'),
        ];
    }

    /**
     * Get columns used for searching right-sizing recommendations.
     *
     * @return array
     */
    public static function getRightSizingSearchColumns(): array
    {
        return [
            'Account',
            'Resize-To',
            'Current-Price',
            'Projected-Price',
            'Product',
            'Group',
            'Asset-Id',
            'Assignee'
        ];
    }
}
