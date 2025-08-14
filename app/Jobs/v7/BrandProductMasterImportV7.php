<?php

namespace App\Jobs\v7;

use App\Models\Technology\BrandProductMaster;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;

class BrandProductMasterImportV7 implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;


    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct()
    {
        //
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        // Define the chunk size (number of records to process per chunk)
        $chunkSize = 1000; // Adjust this based on your system's capabilities

         // Process records in chunks ordered by BrandProductId in descending order
        BrandProductMaster::orderBy('BrandProductId', 'desc')
            ->chunk($chunkSize, function ($records) {
                foreach ($records as $record) {
                    $id = $record->BrandProductId;

                    // Check if the record already exists in the search index
                    $existsInIndex = BrandProductMaster::search()->where('BrandProductId', $id)->first();

                    if ($existsInIndex) {
                        // If record already exists in index, skip processing
                        continue;
                    }

                    // Index the record using Laravel Scout
                    $record->searchable();
                }
            });
    }

    public function failed(Exception $e) {
        Log::channel('laravel')->info($e->getMessage());
    }
}
