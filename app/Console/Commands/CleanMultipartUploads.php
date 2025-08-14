<?php

namespace App\Console\Commands;

use Aws\S3\S3Client;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class CleanMultipartUploads extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'aithentic:s3-clean-multipart-uploads';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Clean up abandoned multipart uploads in the configured S3 bucket';

    /**
     * The S3 client instance.
     *
     * @var S3Client
     */
    protected $s3Client;

    /**
     * Create a new command instance.
     */
    public function __construct(S3Client $s3Client)
    {
        parent::__construct();
        $this->s3Client = $s3Client;
    }

    /**
     * Execute the console command.
     */
    public function handle(): void
    {
        $bucket = config('filesystems.disks.s3.bucket');

        if (!$bucket) {
            $this->error('No S3 bucket configured in filesystems.disks.s3.bucket.');
            return;
        }

        $this->info("Cleaning up multipart uploads in bucket: {$bucket}");

        try {
            // List all multipart uploads
            $uploads = $this->s3Client->listMultipartUploads([
                'Bucket' => $bucket,
            ])->toArray();

            $threshold = Carbon::now()->subDays(7); // Clean uploads older than 7 days
            $aborted = 0;

            foreach ($uploads['Uploads'] ?? [] as $upload) {
                $initiated = Carbon::parse($upload['Initiated']);

                // Check if the upload is older than the threshold
                if ($initiated->lessThan($threshold)) {
                    $this->s3Client->abortMultipartUpload([
                        'Bucket' => $bucket,
                        'Key' => $upload['Key'],
                        'UploadId' => $upload['UploadId'],
                    ]);

                    $this->info("Aborted upload: {$upload['Key']} (Upload ID: {$upload['UploadId']})");
                    Log::info("Aborted multipart upload: {$upload['Key']} (Upload ID: {$upload['UploadId']})");
                    $aborted++;
                }
            }

            $this->info("Completed. Aborted {$aborted} multipart upload(s).");
        } catch (\Exception $e) {
            $this->error("Error cleaning multipart uploads: {$e->getMessage()}");
            Log::error("Failed to clean multipart uploads: {$e->getMessage()}");
        }
    }
}