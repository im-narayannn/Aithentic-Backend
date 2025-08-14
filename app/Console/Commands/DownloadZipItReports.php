<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use ZipArchive;

class DownloadZipItReports extends Command
{
     /**
     * @var string
     */
    protected $module = '';

    /**
     * @var array
     */
    protected $data = [];

    /**
     * @var object
     */
    protected $user;

    /**
     * @var request
     */
    protected $request;

     /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'aithentic:export-file
                            {--name="" : this used to get module name}
                            {--mode="" : this used to get export type}
                            {--request=[] : This used to apply filters}
                            {--user="" : This used to get requested User}
                            ';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'This command used to export it performance sheets in a zip folder';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct($moduleName = null, $request = null, $user = null)
    {
        parent::__construct();
        $this->module = $moduleName;
        $this->request = $request;
        $this->user = $user;
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        try {
            return $this->exportReportsAsZipFile();
        } catch (\Exception $e) {
            broadcast(new \App\Events\v8\ExportFiles(null, $this->user->UserId, $this->module . '.' . $this->request->ExportType, Response::HTTP_INTERNAL_SERVER_ERROR));
        }
    }

    /**
     * Export multiple reports as a zip file to AWS S3.
     *
     * This function generates URLs for exporting different modules, downloads them, creates a zip file,
     * uploads the zip file to AWS S3, and cleans up local storage.
     *
     * @return string|null The temporary URL of the uploaded zip file on success, or null on failure.
     *
     * @throws \Exception If an error occurs during the export process.
     */
    public function exportReportsAsZipFile() {
       try {
            $timestamp = now()->timestamp;
            $sheetUrls = [];

            // Generate URLs for exporting different modules
            $sheetUrls[] = (new RequestExportModuleCommand(PARTNER_SHEETS, $this->request, $this->user))->handle();
            $sheetUrls[] = (new RequestExportModuleCommand(SPEND_FORECAST, $this->request, $this->user))->handle();
            $sheetUrls[] = (new RequestExportModuleCommand(AGING_ANALYTICS, $this->request, $this->user))->handle();
            $parentFolder = 'IT-Reports/';

            // AWS S3 Directory Path
            $s3 = Storage::disk(S3_PRIVATE_BUCKET);

            // Create a unique directory name based on module, timestamp, and export type
            $newDirectoryName = $this->module . '_' . now()->format(DATE_FORMAT_FILE_EXPORT) . '_' . $timestamp . '.' . $this->request->ExportType;
            $newDirectoryPath = $parentFolder . $newDirectoryName;

            // Create a new zip instance
            $zip = new ZipArchive;

            // Store newly created zip file in local storage
            $zipFileLocalPath = public_path('IT-Reports/IT-Reports.zip');
            if ($zip->open($zipFileLocalPath, ZipArchive::CREATE) === true) {
                // Local Directory Path

                foreach ($sheetUrls as $url) {
                    // Parse the URL to get the path
                    $urlParts = parse_url($url);

                    // Extract the filename using pathinfo
                    $filename = pathinfo($urlParts['path'], PATHINFO_BASENAME);
                    $file_contents = file_get_contents($url);
                    $localFilePath = public_path($parentFolder) . $filename;

                    // Save file in local directory
                    file_put_contents($localFilePath, $file_contents);

                    // Add the file to the zip archive
                    $zip->addFile($localFilePath, $filename);
                }

                $zip->close();

                // Upload the zip file to AWS S3
                $response = $s3->put($newDirectoryPath . '/IT-Reports.zip', file_get_contents($zipFileLocalPath), 'private');

                // Delete the zip file from local storage
                unlink(public_path('IT-Reports/IT-Reports.zip'));

                $directoryPath = public_path('IT-Reports');

                // Ensure the directory exists
                if (File::isDirectory($directoryPath)) {
                    // Get all files in the directory
                    $files = File::allFiles($directoryPath);

                    // Loop through and delete each file
                    foreach ($files as $file) {
                        File::delete($file);
                    }
                }

                if ($response == true) {
                    // Generate a temporary URL for the uploaded zip file
                    return $s3->temporaryUrl($newDirectoryPath. '/IT-Reports.zip', now()->addMinutes(S3_EXPORT_FILE_EXP_TIME));
                }
            }

            return null;

        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }
}
