<?php

namespace App\Jobs\v8;

use App\Console\Commands\Base\BaseTechnology;
use App\Console\Commands\Core\BaseExportFeatureCommand;
use App\Console\Commands\Core\FileHeader;
use App\Events\v8\ExportFiles;
use App\Mail\AssetExportMail;
use App\Models\User\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class TechnologyExportJob implements ShouldQueue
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
    protected $technology;

    /**
     * @var BaseExportFeatureCommand
     */
    protected $baseExportFeatureCommand;

    /**
     * Create a new job instance.
     */
    public function __construct($moduleName, $request, $user)
    {
        $this->limit = config('export.chunk_size');
        $this->moduleName = $moduleName;
        $this->request = $request;
        $this->user = $user;
        $this->technology = new BaseTechnology();
        $this->baseExportFeatureCommand = new BaseExportFeatureCommand();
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

            // Send email or queue export
            if ($this->request->isEmail) {
                $email = User::where('UserId', $this->request->UserId)->value('Email');
                Mail::send(new AssetExportMail($finalUrl, $email));
            } else {
                ExportFiles::dispatch($this->moduleName, $this->request, $this->user, TECHNOLOGY, $this->user->UserId, $finalUrl);
            }

            $endTime = microtime(true);
            Log::channel(EXPORT_FILES_LOG_CHANNEL)->info("Export completed in " . ($endTime - $startTime) . " seconds");

        } catch (\Exception $e) {
            $this->logError($e);
            throw $e;
        }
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
            $res = $this->fetchChunkData();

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

        while (true) {
            $chunkIndex++;
            $res = $this->fetchChunkData();

            if (empty($res['Response'])) {
                break;
            }

            Log::channel(EXPORT_FILES_LOG_CHANNEL)->info("Processing chunk {$chunkIndex}");

            if ($this->offset === 0) {
                $this->headings = $this->getHeadingsForFirstChunk($res);
                // Write the headers directly to the stream
                fputcsv($stream, $this->headings, $this->getDelimiter($fileType));
            }

            // Collect data for this chunk and write it directly to the stream
            foreach ($res['Response'] as $row) {
                fputcsv($stream, $row, $this->getDelimiter($fileType));
            }

            $this->offset += $this->limit;

            // If we have less than the chunk limit, stop the process
            if (count($res['Response']) < $this->limit) {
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
        return $this->technology->parse($this->request, $this->moduleName, $this->limit, $this->offset);
    }

    private function getHeadingsForFirstChunk(array $res): array
    {
        if ($this->moduleName == TECHNOLOGY_ADVANCED_VIEW) {
            return $this->getHeaderNamesFromColIds();
        }

        return array_merge(
            $this->getHeadings((new FileHeader())->setHeader($this->moduleName)),
            $res['Heading']
        );
    }

    private function logError(\Exception $e): void
    {
        Log::channel(EXPORT_FILES_LOG_CHANNEL)->error('Error occurred in TechnologyExportJob: ', [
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

    /**
     * Get advanced view headings.
     */
    private function getHeaderNamesFromColIds(): array
    {
        $headings = (new FileHeader())->setHeader($this->moduleName);
        $colIds = [];
        if (isset($this->request->columnState)) {
            $colIds = array_column($this->request->columnState, 'colId');
        }

        // Filter headings based on keys in $colIds
         return array_map(function ($key) use ($headings) {
            return $headings[$key] ?? $key; // fallback to key if not found
        }, $colIds);
    }
}

