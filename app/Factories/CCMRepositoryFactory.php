<?php

namespace App\Factories;

use App\Repository\CCM\AnomalyDetectionRepository;
use App\Repository\CCM\RightSizingRepository;
use App\Repository\CCM\DiscountCommitmentRepository;
use App\Repository\CCM\Compliance\ComplianceRepository;
use App\Repository\CCM\Compliance\ResourceOutcomesComplianceRepository;
use App\Repository\CCM\Compliance\RuleOutcomesComplianceRepository;
use App\Repository\CCM\Security\ResourceOutcomesSecurityRepository;
use App\Repository\CCM\Security\SecurityRepository;

class CCMRepositoryFactory
{
    public static function getRepository(string $moduleName, ?string $subModuleName = null)
    {
        switch ($moduleName) {
            case 'Rightsizing':
                $res =  new RightSizingRepository();
                break;
            case 'Discount-Commitments':
                $res = new DiscountCommitmentRepository();
                break;
            case 'Compliance':
                if ($subModuleName === 'RuleOutcomes') {
                    $res = new RuleOutcomesComplianceRepository();
                } elseif($subModuleName === 'ResourceOutcomes') {
                    $res = new ResourceOutcomesComplianceRepository();
                } else {
                    $res = new ComplianceRepository();
                }
                break;
            case 'Anomaly-Detection':
                $res = new AnomalyDetectionRepository();
                break;
            case 'Security':
                if ($subModuleName === 'ResourceOutcomes') {
                    $res = new ResourceOutcomesSecurityRepository();
                } else {
                    $res = new SecurityRepository();
                }
                break;
            default:
                throw new \InvalidArgumentException("Invalid module name");
        }
        return $res;
    }
}
