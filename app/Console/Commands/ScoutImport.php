<?php

namespace App\Console\Commands;

use App\Jobs\v8\BrandProductMasterImport;
use Illuminate\Console\Command;

class ScoutImport extends Command
{
    protected $signature = 'model:import';

    protected $description = 'Import a model using Laravel Scout';

    public function handle()
    {
        // Dispatch the UserImportJob
        BrandProductMasterImport::dispatch();

        $this->info('Job dispatched successfully.');
    }
}
