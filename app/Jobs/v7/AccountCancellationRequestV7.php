<?php

namespace App\Jobs\v7;

use App\Events\v7\ExportFilesV7 as ExportFiles;
use App\Models\Alerts\Alert;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

class AccountCancellationRequestV7 implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * @var string
     */
    protected $moduleName;

    /**
     * @var string
     */
    protected $clientId;

    /**
     * @var string
     */
    protected $currentUser;

    /**
     * @var string
     */
    protected $alertTypeId;

    /**
     * @var string
     */
    protected $ei;

    /**
     * @var string
     */
    protected $startDate;

    /**
     * @var string
     */
    protected $endDate;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($moduleName, $clientId, $currentUser, $alertTypeId, $ei, $startDate = null, $endDate = null)
    {
        $this->moduleName = $moduleName;
        $this->clientId = $clientId;
        $this->currentUser = $currentUser;
        $this->alertTypeId = $alertTypeId;
        $this->ei = $ei;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $template  = DB::table('AlertTemplate')->where('AlertSourceTypeId', $this->alertTypeId)->first()->TemplateDesc;
        $companyName = DB::table('Company')->where('CompanyId', $this->currentUser['userClientLink']['CompanyId'])->first()->CompanyName;
        if ($this->startDate != null) {
            $template = str_replace(['<User>', '<Date>'], [$companyName, $this->startDate], $template);
        } elseif ($this->endDate != null) {
            $template = str_replace(['<User>', '<Date>'], [$companyName, $this->endDate], $template);
        } else {
            $template = str_replace('<User>', $companyName, $template);
        }
        // Get all users linked with admin client id 
        $fetchUsersByClient = DB::table('UserClientLink as ucl')
                    ->join('User as u', 'ucl.UserId', 'u.UserId')
                    ->where(['ClientId' => ADMIN_CLIENT_ID, 'u.UserStatus' => ACTIVE])
                    ->get('u.UserId');
        foreach ($fetchUsersByClient as $val) {
            $data = Alert::create([
                'ClientId'          => $this->clientId,
                'UserId'            => $val->UserId,
                'AlertSourceTypeId' => $this->alertTypeId,
                'AlertType'         => 'Change',
                'IsRead'            => MESSAGE_UNREAD,
                'EntityId'          => $this->ei,
                'Content'           => $template,
                'CreatedAt'         => Carbon::now('UTC'),
                'UpdatedAt'         => Carbon::now('UTC')
            ]);
            $alertData = Alert::with('source')->where('AlertId', $data->AlertId)->selectRaw('UserId ,AlertId ,ClientId ,AlertSourceTypeId, EntityId as EI,IsRead ,Content , AlertType,Status,UpdatedAt,CreatedAt')->first()->toArray();
            ExportFiles::dispatch($this->moduleName, [], $this->currentUser['UserId'], $this->moduleName, $val->UserId, $alertData);
        }
    }
}
