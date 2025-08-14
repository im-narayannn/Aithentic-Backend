<?php

namespace App\Console\Commands\Core;

use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Maatwebsite\Excel\Concerns\FromCollection;
use Illuminate\Support\LazyCollection;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Excel as ExcelExcel;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;

class ChunkedStreamExport extends DefaultValueBinder implements FromCollection, WithHeadings, ShouldQueue, WithChunkReading, WithCustomValueBinder
{

    use Batchable, InteractsWithQueue;

    protected $collection;
    protected $headings;
    protected $chunkSize;

    public function __construct($dataSource, $headings)
    {
        $this->collection = $dataSource;
        $this->headings = $headings;
        $this->chunkSize = config('export.chunk_size', 1000);
    }

    public function collection()
    {
        return collect($this->collection);
    }
    protected function transformRow(array $row): array
    {
        // Add any batch processing logic here
        return [
            $row['Item'],
            $row['Brand'],
            $row['Product']
        ];
    }

    public function headings(): array
    {
        return $this->headings;
    }

    public function chunkSize(): int
    {
        return config('export.chunk_size', 1000);
    }

    public function batchSize(): int
    {
        return $this->chunkSize;
    }
}
