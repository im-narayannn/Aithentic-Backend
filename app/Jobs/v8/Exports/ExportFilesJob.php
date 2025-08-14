<?php

namespace App\Jobs\v8\Exports;

use App\Events\v8\ExportFiles;
use App\Services\v8\Export\ExportServiceResolver;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ExportFilesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private const SPREADSHEET_TYPES = ['xlsx', 'ods'];
    private $limit; // Number of records per chunk
    private $offset = 0; // Initial offset
    private $timestamp;
    private $baseFilePath;
    private $finalFilePath;

    protected $moduleName;
    protected $request;
    protected $user;
    protected $headings = [];
    protected $exportService;

    /**
     * Create a new job instance.
     */
    public function __construct($moduleName, $request, $user)
    {
        $this->exportService = ExportServiceResolver::resolve($moduleName);
        $this->limit = config('export.chunk_size');
        $this->moduleName = $moduleName;
        $this->request = $request;
        $this->user = $user;
        $this->timestamp = now()->timestamp;
        $this->baseFilePath = 'Exported-Files/' .
            encryptDecrypt('encrypt', $this->user->UserId) . '/' .
            $this->moduleName . '_' .
            now()->format(DATE_FORMAT_FILE_EXPORT) . '_' .
            $this->timestamp;
    }

    /**
     * Execute the job.
     */
    public function handle()
    {
        try {
            Auth::setUser($this->user);
            $startTime = microtime(true);
            $fileType = $this->request->ExportType;

            $this->finalFilePath = $this->baseFilePath . '.' . $fileType; // Final merged file

            $stream = fopen('php://temp', 'r+');

            if (in_array(strtolower($fileType), self::SPREADSHEET_TYPES)) {
                // For XLSX and ODS, handle with spreadsheet functions
                $this->handleSpreadsheetExport($stream);
            } else {
                // For CSV or TSV, handle with fputcsv directly
                $this->handleCsvTsvExport($stream, $fileType);
            }

            rewind($stream);

            // Upload the file to S3
            Storage::disk(S3_PRIVATE_BUCKET)->put($this->finalFilePath, $stream, [
                'visibility' => 'private',
                'ContentType' => $this->getContentType($fileType)
            ]);

            fclose($stream);

            // Generate temporary URL
            $finalUrl = Storage::disk(S3_PRIVATE_BUCKET)->temporaryUrl($this->finalFilePath, now()->addDays(7));
            ExportFiles::dispatch($this->moduleName, $this->request, $this->user, EXPORT_MODULE, $this->user->UserId, $finalUrl);

            $endTime = microtime(true);
            Log::channel(EXPORT_FILES_LOG_CHANNEL)->info("Export completed for " . $this->moduleName . " in " . ($endTime - $startTime) . " seconds");
        } catch (\Exception $e) {
            $this->logError($e);
            throw $e;
        }
    }

    private function handleSpreadsheetExport($stream)
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle($this->moduleName);
        $rowPointer = 1;
        $chunkIndex = 0;

        while (true) {
            $chunkIndex++;
            $res = $this->fetchChunkData();

            if (empty($res)) {
                break;
            }

            Log::channel(EXPORT_FILES_LOG_CHANNEL)->info("Processing chunk for {$this->moduleName} {$chunkIndex}");

            if ($this->offset === 0) {
                $this->headings = $this->getHeadingsForFirstChunk();
                $sheet->fromArray($this->headings, null, 'A' . $rowPointer++);
            }

            // Collect data for this chunk
            foreach ($res as $row) {
                $sheet->fromArray($row, null, 'A' . $rowPointer++);
            }

            $this->offset += $this->limit;

            // If we have less than the chunk limit, stop the process
            if (count($res) < $this->limit) {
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

        while (true) {
            $chunkIndex++;
            $res = $this->fetchChunkData();

            if (empty($res)) {
                break;
            }

            Log::channel(EXPORT_FILES_LOG_CHANNEL)->info("Processing chunk for {$this->moduleName} {$chunkIndex}");

            if ($this->offset === 0) {
                $this->headings = $this->getHeadingsForFirstChunk();
                // Write the headers directly to the stream
                fputcsv($stream, $this->headings, $this->getDelimiter($fileType));
            }

            // Collect data for this chunk and write it directly to the stream
            foreach ($res as $row) {
                fputcsv($stream, $row, $this->getDelimiter($fileType));
            }

            $this->offset += $this->limit;

            // If we have less than the chunk limit, stop the process
            if (count($res) < $this->limit) {
                break;
            }
        }
    }

    private function getDelimiter($fileType)
    {
        // Return delimiter based on the file type (CSV or TSV)
        return (strtolower($fileType) === 'tsv') ? "\t" : ",";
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

    private function fetchChunkData(): array
    {
        DB::connection()->getPdo()->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
        return $this->exportService->parse($this->request, $this->moduleName, $this->limit, $this->offset);
    }

    private function getHeadingsForFirstChunk(): array
    {
        return $this->exportService->getHeadings($this->moduleName);
    }

    /**
     * Log error details.
     */
    private function logError(\Exception $e): void
    {
        Log::channel(EXPORT_FILES_LOG_CHANNEL)->error('Error occurred in : ' . $this->moduleName . 'export', [
            'error' => $e->getMessage(),
        ]);
    }

    /**
     * Get headings.
     */
    private function getHeadings($heading = []): array
    {
        return $heading;
    }
}
