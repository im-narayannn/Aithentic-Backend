<?php

namespace App\Jobs\v7;

use App\Events\v7\ExportFilesV7 as ExportFiles;
use App\Models\Alerts\Alert;
use App\Models\ItemTechMacSourceLink;
use App\Models\MacAddressItemTechLink;
use App\Models\MacAddressModel;
use App\Models\User\UserClientLink;
use Carbon\Carbon;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class InsertMultiMacAddressJob implements ShouldQueue {
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $data;
    protected $clientId;
    protected $userId;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($data, $clientId, $userId) {
        $this->data = $data;
        $this->clientId = $clientId;
        $this->userId = $userId;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle() {
        foreach ($this->data as $val) {
            $macAddressIds = [];
            $entityId = $val['EntityId'];
            $itemTechId = $val['ItemTechId'];

            $networkTable = config('database.connections.mysql_ocs.database') . '.networks';
            $macAddresses = DB::table($networkTable)
                ->where('HARDWARE_ID', $entityId)
                ->where('IPMASK', '<>', 'ffff:ffff:ffff:ffff::') //NOSONAR
                ->where('MACADDR', '<>', config('app.invalid_mac_address'))
                ->where(macAddressFilter('MACADDR'))
                ->pluck('MACADDR');
            foreach ($macAddresses as $value) {
                $macAddressIds[] = MacAddressModel::firstOrCreate(
                    ['MacAddress' => $value, 'Status' => ACTIVE],
                    [
                        'Type'       => 'Physical',
                        'Status'     => ACTIVE,
                        'CreatedBy'  => $this->userId,
                        'UpdatedBy'  => $this->userId
                    ]
                )->MacAddressId;
            }
            foreach ($macAddressIds as $macAddressId) {
                $id = MacAddressItemTechLink::firstOrCreate(
                    [
                        'MacAddressId' => $macAddressId,
                        'ItemTechId'   => $itemTechId,
                        'Status'       => ACTIVE
                    ],
                    [
                        'ClientId'   => $this->clientId,
                        'CreatedBy'  => $this->userId,
                        'UpdatedBy'  => $this->userId
                    ]
                )->MacAddressItemTechLinkId;
                ItemTechMacSourceLink::updateOrCreate(
                    [
                        'DataSourceId'             => OCS_AGENT_SOURCE_ID,
                        'MacAddressItemTechLinkId' => $id
                    ],
                    [
                        'Status'    => ACTIVE,
                        'CreatedBy' => $this->userId,
                        'UpdatedBy' => $this->userId
                    ]
                );
            }
        }
    }

    public function failed(Exception $e) {
        Log::channel('queue_custom_channel')->info($e->getMessage());
    }
}
