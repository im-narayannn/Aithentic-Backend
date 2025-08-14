<?php

namespace App\Observers;

use App\Models\Contract\ContractLocation;
use App\Models\LocationType;
use App\Models\Partner\PartnerContactLocation;
use Illuminate\Support\Facades\Log;

class LocationObserver
{
    /**
     * @var object
     */
    protected $locationTypeId;

    /**
     * @var object
     */
    protected $query;

    /**
     * @param LocationType $locationType
     * @return void
     */
    public function deleted(LocationType $locationType)
    {
        $this->locationTypeId = $locationType->LocationTypeId;
        $this->deleteContractStatus();
        $this->updatePartnerStatus();
        Log::info('---partner and contract deleted.---');
    }

    /**
     * Remove ContractLocation
     *
     * @return bool
     */
    private function deleteContractStatus(): bool
    {
        $this->query = ContractLocation::where('LocationTypeId', $this->locationTypeId)->get()->count();
        if($this->query > 0 ) {
            $contractLocation = ContractLocation::where('LocationTypeId', $this->locationTypeId)
                ->update('ContractLocationStatus', ContractLocation::IS_DELETED);
            return ($contractLocation) ? true : false;
        }
        return false;
    }

    /**
     * Update count on Views for Contract Report.
     *
     * @return void
     */
    private function updatePartnerStatus()
    {
        $this->query = PartnerContactLocation::where('LocationTypeId', $this->locationTypeId)->get()->count();
        if($this->query > 0 ) {
            $partnerLocation = PartnerContactLocation::where('LocationTypeId', $this->locationTypeId)
                ->update('Status', PartnerContactLocation::IS_DELETED);
            return ($partnerLocation) ? true : false;
        }
        return false;
    }
}
