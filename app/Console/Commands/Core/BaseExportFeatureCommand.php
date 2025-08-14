<?php

namespace App\Console\Commands\Core;

use Illuminate\Console\Command;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Events\AfterSheet;
use Maatwebsite\Excel\Excel as ExcelExcel;
use Maatwebsite\Excel\Facades\Excel;

class BaseExportFeatureCommand extends Command implements WithHeadings, WithEvents, Responsable {
    use Exportable;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'command:name';

    /**
     * @var object
     */
    protected $user;

    /**
     * @var string
     */
    protected $module;

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command description';

    /**
     * @var array
     */
    public $heading = [];

    /**
     * @var array
     */
    public $response = [];

    /**
     * @var
     */
    public $model;

    /**
     * @var $format
     */
    public $format;

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct() { //NOSONAR
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle() {
        return 0;
    }

    /**
     * @param $heading
     * @return array
     */
    public function headings($heading = array()): array {
        return $this->heading = $heading;
    }

    /**
     * This used to register the event.
     *
     * @return \Closure[]
     */
    public function registerEvents(): array {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $event->sheet->freezePane('A2', 'A2');
            },
        ];
    }

    /**
     * This used to execute model class
     *
     * @param $unifiedClassName
     * @return void
     */
    public function execution($modelClassName, $format) {
        $this->model = '\\App\\Models' . '\\' . $modelClassName; // model Addressbook
        $this->format = $this->setFormat($format);
        $this->onStart();
    }

    /**
     * This used to download the file in filesystem
     *
     * @return \Symfony\Component\HttpFoundation\BinaryFileResponse
     */
    public function onStart() {
        return Excel::download(
            new ExportCollection($this->model, $this->heading),
            'export_' . $this->format
        );
    }

    /**
     * This
     * @param $model
     * @param $heading
     * @param $render
     * @param $format
     * @return \Symfony\Component\HttpFoundation\BinaryFileResponse
     */
    public function onStartWithData(
        $timestamp,
        $module,
        $format = "xlsx",
        $heading = [],
        $render = []
    ) {
        try {
            $this->format = $this->setFormat($format);
            return Excel::store(
                new ExportCollection(null, $heading, $module, $render),
                'Exported-Files/' .
                    encryptDecrypt('encrypt', $this->user->UserId) . '/' .
                    $this->module . '_' .
                    now()->format(DATE_FORMAT_FILE_EXPORT) . '_' .
                    $timestamp . '.' .
                    $format,
                S3_PRIVATE_BUCKET,
                ExcelExcel::XLSX
            );
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

     /**
     * Create the export file.
     */
    public function createExportFile(
        $filePath,
        $module,
        $heading = [],
        $format = "xlsx",
        $render = []
    ) {
        try {


            $this->format = $this->setFormat($format);
            return Excel::store(
                new ExportCollection(null, $heading, $module, $render),
                    $filePath,
                    S3_PRIVATE_BUCKET,
                    ExcelExcel::XLSX
            );
        } catch (\Exception $e) {
            // Log exception
            Log::channel(EXPORT_FILES_LOG_CHANNEL)->error('Error creating export file: ' . $e->getMessage());
        }
    }

    /**
     * Used to create a format of file according to given class name
     *
     * @return string
     */
    private function setFormat($format) {
        return random_int(10, 100000000) . '.' . $format;
    }
}
