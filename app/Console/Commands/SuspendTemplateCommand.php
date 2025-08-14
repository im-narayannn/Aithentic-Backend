<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use App\Models\Template;

class SuspendTemplateCommand extends Command {

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'suspend:template{flag}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'This command used to create new template in DB for Suspend User';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct() {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle() {
        $flag = $this->argument('flag');
        $template = ($flag == 'restore') ? $this->restoreTemplate() : $this->suspendTemplate();
        if ($template)
            $this->info('done!');
    }

    /**
     * @return bool
     */
    private function restoreTemplate() {
        $template = Template::where('Type', 'restoreAccount')->get();
        if ($template->count() < 1) {
            DB::table('Template')->insert([
                'TemplateId' => 17,
                'Title' => 'Restore Subscriber',
                'Subject' => 'Restore Subscriber',
                'Message' => '<p>Hi @name@ ,</p><p>Welcome back,Your account has been restored with Aithentic.</p><p>Pleas leave the reviews.we are happy to have you once again.</p><p>Regards,<br>aithentic</p>',
                'Type' => 'restoreAccount',
                'TemplateStatus' => 'Active',
            ]);
        }
        return true;
    }

    /**
     * @return bool
     */
    private function suspendTemplate() {
        $template = Template::where('Type', 'suspendAccount')->get();
        if ($template->count() < 1) {
            DB::table('Template')->insert([
                'TemplateId' => 16,
                'Title' => 'Suspend Subscriber',
                'Subject' => 'Suspend Subscriber',
                'Message' => '<p>Hi @name@ ,</p><p>Your account has been suspended with Aithentic.</p><p>Pleas leave the reviews.we wish you will join aithentic once again.</p><p>Regards,<br>aithentic</p>',
                'Type' => 'suspendAccount',
                'TemplateStatus' => 'Active',
            ]);
        }
        return true;
    }

}
