<?php

namespace App\Jobs\v7;

use App\Events\v7\ExportFilesV7 as ExportFiles;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class GetMemberAndPartnerForSharedAssetsV7 implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * @var object
     */
    protected $user;

    /**
     * @var mixed
     */
    protected $partnerAndTeamMembers;

    /**
     * @var mixed
     */
    protected $itemTechId;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($currentUser, $partnerAndTeamMembers, $itemTechId)
    {
        $this->user = $currentUser;
        $this->partnerAndTeamMembers = $partnerAndTeamMembers;
        $this->itemTechId = $itemTechId;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        foreach (fetchUsersByClient($this->partnerAndTeamMembers) as $val) {
            ExportFiles::dispatch(TECHNOLOGY_LISTING, [], $this->user, TECHNOLOGY_LISTING, $val, $this->itemTechId);
        }
    }
}
