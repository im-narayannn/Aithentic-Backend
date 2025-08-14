<?php

namespace App\Jobs\v8;

use App\Models\Department;
use App\Models\Technology\ItemAssigned;
use App\Models\User\User;
use App\Services\Traits\v8\CreateAssetTraits\ProcessAssetCreationJobTrait;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Request;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * @SuppressWarnings("php:S112")
 */
class ProcessItemTech implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, ProcessAssetCreationJobTrait;

    protected $requestData;
    protected $itemTechCreated;
    protected $itemTechAttributes;
    protected $userClientDetails;
    protected $isBulkUpload;
    protected $isBulkEdit;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($requestData, $itemTechCreated, $itemTechAttributes, $userClientDetails, $isBulkUpload, $isBulkEdit)
    {
        $this->requestData = $requestData;
        $this->itemTechCreated = $itemTechCreated;
        $this->itemTechAttributes = $itemTechAttributes;
        $this->userClientDetails = $userClientDetails;
        $this->isBulkUpload = $isBulkUpload;
        $this->isBulkEdit = $isBulkEdit;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        try {
            DB::beginTransaction();
            $request = new Request();
            $req = $request->replace($this->requestData);
            $itemTechCreated = (object) $this->itemTechCreated;
            $itemTechAttributes = $this->itemTechAttributes;
            $userClientDetails = $this->userClientDetails;
            $locationChange = false;

            $itemAssigned = ItemAssigned::where('ItemAssignedId', $itemTechAttributes['ItemAssignedId'])->first();

            if ($req->Type != UPDATE) {
                $itemTechId = $itemTechCreated->ItemTechId;
                self::sendAlertToAdmin($req, $userClientDetails['UserClientLink']);

                //calling job to call event for generating qr code.
                CreateItemTechQr::dispatch($itemTechCreated->ItemTechId);
            } else {
                $itemTechId = $req->ItemTechId;
                $department = Department::where('DepartmentId', $itemTechAttributes['DepartmentId'])->first()->DepartmentName;
                $assigned = $itemAssigned->FirstName
                    ? $itemAssigned->FirstName . ' ' . $itemAssigned->LastName
                    : User::find($itemAssigned->UserId)->FirstName . ' ' . User::find($itemAssigned->UserId)->LastName;
                $locationChange = self::saveUpdateTechLogs($req, $itemTechCreated, $itemTechAttributes, $assigned, $department);
                self::handlePartners($req, $itemTechCreated, $itemTechAttributes, $assigned, $department);
            }
            self::handleContracts($req, $itemTechCreated, $itemTechId, $this->isBulkUpload, $userClientDetails['User']);
            $savedFiles = self::handleDocuments($req, $itemTechCreated, $itemTechId, $this->isBulkUpload, $userClientDetails['User']);

            self::saveAttachmentLogs($req, $userClientDetails['User'], $savedFiles['oldFiles'], $savedFiles['newImages'], $savedFiles['fileNames'], $itemTechAttributes);

            if ($req->Type != UPDATE) {
                self::handleItemTechHierarchy($req, $itemTechCreated, $userClientDetails);
            }
            if(!$this->isBulkUpload) {
                self::updateRedisChart($userClientDetails['ClientId']);
            }
            DB::commit();
            self::sendTechAlert($req, $userClientDetails,  $itemTechCreated, $itemAssigned, $locationChange);
            self::sendPusherAlert($req, $itemTechCreated, $userClientDetails['User']);

            /**
             * This section of code checks the asset limit.
             * If the asset limit reaches a specific value (25, 50, 75, 90),
             * it will generate a new notification.
             */
            self::sendAssetLimitAlert($req, $userClientDetails['ClientId'], $userClientDetails['User']);
        } catch (\Exception $e) {
            DB::rollback();
            Log::channel('process-item-tech-job')->info('Error Occured while processing item tech job', [
                'Object' => $this->requestData,
                'Error' => $e,
                'Timestamp' => now('UTC')
            ]);
        }
    }
}
