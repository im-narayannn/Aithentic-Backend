<?php

namespace App\Jobs\v8;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

use App\Console\Commands\Core\FileHeader;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Illuminate\Support\Facades\Mail;
use App\Models\User\User;
use Illuminate\Support\Facades\DB;
use App\Mail\StressDashboardExportMail;
use App\Services\v8\StorageService;
use App\Services\v8\StressDashboardService;

class StressDashboardExportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    private const SPREADSHEET_TYPES = ['xlsx', 'ods', 'csv', 'tsv'];

    protected $request;
    protected $user;

    private $timestamp;
    private $baseFilePath;
    private $finalFilePath;

    private $limit; // Number of records per chunk
    private $offset = 0; // Initial offset
    protected $headings = [];

    protected $stressDashboard;


    /**
     * Create a new job instance.
     */
    public function __construct($request, $user)
    {
        $this->limit = config('export.chunk_size');
        $this->request = $request;
        $this->user = $user;

        $this->timestamp = now()->timestamp;
        $this->baseFilePath = 'Exported-Files/' . encryptDecrypt('encrypt', $this->user->UserId) . '/stress-dashboard_' .
            now()->format(DATE_FORMAT_FILE_EXPORT) . '_' . $this->timestamp;
    }

    /**
     * Execute the job.
     */
    public function handle(StressDashboardService $stressDashboardService, StorageService $storageService): void
    {
        try {
            $this->prepareStressDashboard($stressDashboardService);

            $fileType = $this->request->ExportType ?? 'xlsx';
            $this->finalFilePath = $this->baseFilePath . '.' . $fileType;

            Log::channel(EXPORT_FILES_LOG_CHANNEL)->info("sd start");
            Log::channel(EXPORT_FILES_LOG_CHANNEL)->info($this->finalFilePath);

            $stream = fopen('php://temp', 'r+');

            $this->exportDataToStream($stream, $fileType);
            $this->uploadExportedFile($storageService, $fileType, $stream);

            fclose($stream);

            $this->sendExportNotification($storageService);

            Log::channel(EXPORT_FILES_LOG_CHANNEL)->info("sd end");
        } catch (\Exception $e) {
            $this->logError($e);
            throw $e;
        }
    }

    private function prepareStressDashboard(StressDashboardService $stressDashboardService): void
    {
        $stressDashboardService->setRequest($this->request, $this->user);
        $this->stressDashboard = $stressDashboardService;
    }

    private function exportDataToStream($stream, string $fileType): void
    {
        $startTime = microtime(true);

        if (in_array(strtolower($fileType), self::SPREADSHEET_TYPES)) {
            $this->handleSpreadsheetExport($stream);
        } else {
            $this->handleCsvTsvExport($stream, $fileType);
        }

        rewind($stream);

        $duration = microtime(true) - $startTime;
        Log::channel(EXPORT_FILES_LOG_CHANNEL)->info("Export completed in {$duration} seconds");
    }

    private function uploadExportedFile(StorageService $storageService, string $fileType, $stream): void
    {
        $storageService->handleUploadInStream(
            S3_PRIVATE_BUCKET,
            'private',
            $this->finalFilePath,
            $stream,
            $this->getContentType($fileType)
        );
    }

    private function sendExportNotification(StorageService $storageService): void
    {
        $finalUrl = $storageService->generateTempUrl(S3_PRIVATE_BUCKET, $this->finalFilePath);

        $email = User::where('UserId', $this->user->UserId)->value('Email');

        Mail::send(new StressDashboardExportMail($finalUrl, $email));
    }


    private function fetchStressDashboardChunk(): array
    {
        DB::connection()->getPdo()->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
        return [
            'Response' => $this->stressDashboard->exportDailyDetailed($this->limit, $this->offset),
        ];
    }

    private function logError(\Exception $e): void
    {
        Log::channel(EXPORT_FILES_LOG_CHANNEL)->error('Error occurred in StressDashboardExportJob: ', [
            'error' => $e->getMessage(),
        ]);
    }

    private function getContentType(): string
    {
        $mimeTypes = [
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'ods'  => 'application/vnd.oasis.opendocument.spreadsheet',
            'csv'  => 'text/csv',
            'tsv'  => 'text/tab-separated-values',
        ];
        return $mimeTypes[$this->request->ExportType] ?? 'application/octet-stream';
    }

    private function handleSpreadsheetExport($stream)
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(TECHNOLOGY);
        $rowPointer = 1;
        $chunkIndex = 0;

        while (true) {
            $chunkIndex++;
            $res = $this->fetchStressDashboardChunk();

            if (empty($res['Response'])) {
                break;
            }

            Log::channel(EXPORT_FILES_LOG_CHANNEL)->info("Processing chunk {$chunkIndex}");

            if ($this->offset === 0) {
                $this->headings = $this->getHeadingsForFirstChunk($res);
                $sheet->fromArray($this->headings, null, 'A' . $rowPointer++);
            }

            // Collect data for this chunk
            foreach ($res['Response'] as $row) {
                $sheet->fromArray($row, null, 'A' . $rowPointer++);
            }

            $this->offset += $this->limit;

            // If we have less than the chunk limit, stop the process
            if (count($res['Response']) < $this->limit) {
                break;
            }
        }

        // Final export stream to S3
        $writer = new Xlsx($spreadsheet);
        $writer->save($stream);
    }

    private function handleCsvTsvExport($stream, $fileType)
    {
        $chunkIndex = 0;

        try {
            if (!is_resource($stream)) {
                throw new \RuntimeException("Invalid stream resource provided for export.");
            }

            while (true) {
                $chunkIndex++;
                $res = $this->fetchStressDashboardChunk();

                if (empty($res['Response'])) {
                    break;
                }

                Log::channel(EXPORT_FILES_LOG_CHANNEL)->info("Processing chunk {$chunkIndex}");

                if ($this->offset === 0) {
                    $this->headings = $this->getHeadingsForFirstChunk($res);

                    if (fputcsv($stream, $this->headings, $this->getDelimiter($fileType)) === false) {
                        throw new \RuntimeException("Failed to write CSV headers to stream.");
                    }
                }

                foreach ($res['Response'] as $row) {
                    if (fputcsv($stream, $row, $this->getDelimiter($fileType)) === false) {
                        Log::warning("Failed to write row in chunk {$chunkIndex}: " . json_encode($row));
                        continue; // Skip this row but keep going
                    }
                }

                $this->offset += $this->limit;

                // If we have less than the chunk limit, stop the process
                if (count($res['Response']) < $this->limit) {
                    break;
                }
            }
        } catch (\Throwable $e) {
            Log::channel(EXPORT_FILES_LOG_CHANNEL)->error("Error during CSV/TSV export: " . $e->getMessage(), [
                'chunk' => $chunkIndex,
                'fileType' => $fileType,
            ]);

            throw $e; // rethrow to be caught by the outer layer if needed
        }
    }


    private function getDelimiter($fileType)
    {
        // Return delimiter based on the file type (CSV or TSV)
        return (strtolower($fileType) === 'tsv') ? "\t" : ",";
    }

    private function getHeadingsForFirstChunk(): array
    {
        return array_merge(
            (new FileHeader($this->stressDashboard->columns))->setHeader(STRESS_DASHBOARD)
        );
    }
}
