<?php

namespace App\Console\Commands;

use App\Console\Commands\Core\ExportCollection;
use App\Models\Clients\Client;
use App\Models\Technology\CostAttributes;
use App\Models\Technology\CostTypeAttribute;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\Excel as ExcelExcel;
use Symfony\Component\HttpFoundation\Response;

class DownloadTechnologyTemplate extends Command {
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
     * @var array
     */
    protected $headings = [];

    /**
     * @var request
     */
    protected $request;

    /**
     * @var $format
     */
    public $format;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'aithentic:download-technology-template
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
    protected $description = 'This command used to downlaod dynamic template for technology bulk upload';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct($moduleName = null, $user = null) {
        parent::__construct();
        $this->module = $moduleName;
        $this->user = $user;
    }

    /**
     * Execute the console command.
     */
    public function handle() {
        try {
            return $this->downloadTemplateFile();
        } catch (\Exception $e) {
            broadcast(new \App\Events\v8\ExportFiles(null, $this->user->UserId, $this->module . '.csv', Response::HTTP_INTERNAL_SERVER_ERROR));
        }
    }

    public function downloadTemplateFile() {
       try {
            $this->headings = $this->createTechologyHeader();
            // Making collection
            $createdDoc = $this->generateTemplateFile(
                $this->module,
                'csv',
                $this->headings,
                collect($this->data),
            );

            // Parsing collection for creating file
            if ($createdDoc) {
                $filePath = 'Asset-Templates/' .
                    encryptDecrypt('encrypt', $this->user->UserId) . '/' .
                    $this->module . '.csv';
                return Storage::disk(S3_PRIVATE_BUCKET)
                    ->temporaryUrl($filePath, now()->addDay());
            }

            return null;

        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * Creates the header for technology data.
     *
     * This function handles the logic for generating and setting up
     * the technology header as required in the application.
     */
    public function createTechologyHeader() {
        try {
            $header = ['Brand *', 'Product *', 'Location Name *', 'Department Name *', 'Assign To *'];
            $assetConfig = $this->user->userClientLink->userClient->AssetIdConfig;
            if ($assetConfig != Client::COMPLETE) {
                array_push($header, 'AssetId *');
            }
            $header = array_merge($header,
                [
                    'Status *',
                    'Order Number',
                    'Purchase Date',
                    'Warranty End Date',
                    'Comment',
                    'Cost Type',
                    'Payment Partner',
                    'Payment Type',
                    'Payment Period',
                    'First Payment Date',
                    'Last Payment Date',
                    'Renewal Date',
                    'Budget Currency',
                    'Budget Payment Value',
                    'Actual Currency',
                    'Actual Payment Value',
                    'Cost Center',
                    'Supplier',
                    'Support Partner'
                ]);


            $productAttributes = $this->productAttributes();
            foreach ($productAttributes as $attribute) {
                array_push($header, $attribute->Mandatory ? $attribute->Name . ' *' : $attribute->Name);
            }

            $costTypeAttributes = $this->techCostAttributes();
            foreach ($costTypeAttributes as $attribute) {
                array_push($header, $attribute->Mandatory ? $attribute->CostTypeAttributeName . ' *' : $attribute->CostTypeAttributeName);
            }
            return $header;
        } catch (\Exception $e) {
            Log::channel('queue_custom_channel')->info($e->getMessage());
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * This
     * @param $model
     * @param $heading
     * @param $render
     * @param $format
     * @return \Symfony\Component\HttpFoundation\BinaryFileResponse
     */
    /**
     * Generates and returns the template file for download.
     *
     * @param $timestamp
     * @param $module
     * @param string $format
     * @param array $heading
     * @param array $render
     * @return \Symfony\Component\HttpFoundation\BinaryFileResponse
     */
    public function generateTemplateFile(
        $module,
        $format = "xlsx",
        $heading = [],
        $render = []
    ) {
        try {
            $this->format = $this->setFormat($format);
            return Excel::store(
                new ExportCollection(null, $heading, $module, $render),
                'Asset-Templates/' .
                    encryptDecrypt('encrypt', $this->user->UserId) . '/' .
                    $this->module . '.' .
                    $format,
                    S3_PRIVATE_BUCKET,
                    ExcelExcel::CSV
            );
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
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

    private function productAttributes() {
        $createdAttrs = DB::table('v_AddTech_Attributes')
                            ->select('TechAttributeId',
                                'Name',
                                'Type',
                                'ValueList',
                                'Mandatory',
                                'Status',
                                'DisplayOrder',
                                'maxlength',
                                'UnitOfMeasure')
                ->where('Status', ACTIVE)
                ->orderBy('DisplayOrder', 'ASC')
                ->orderBy('Mandatory', 'DESC')
                ->orderBy('Name', 'ASC')->distinct();

            //get created attributes ids
            $createdAttrsIds = $createdAttrs->pluck('TechAttributeId');

            $defaultAttrs = DB::table('v_AddTech_Attributes')
                ->select(
                    'TechAttributeId',
                    'Name',
                    'Type',
                    'ValueList',
                    'Mandatory',
                    'Status',
                    'DisplayOrder',
                    'GroupName',
                    'maxlength',
                    'UnitOfMeasure')
                ->where('GroupName', 'TechTypAttributes')
                ->where('Status', ACTIVE)
                ->whereNotIn('TechAttributeId', $createdAttrsIds)
                ->orderBy('DisplayOrder', 'ASC')
                ->orderBy('Mandatory', 'DESC')
                ->orderBy('Name', 'ASC')
                ->get();
            //merge both preset and created attributes
            return $defaultAttrs->merge($createdAttrs->get())->unique('TechAttributeId');
    }

    private function techCostAttributes() {
        $attributeIds = CostAttributes::select('CostTypeAttributeId')
                        ->pluck('CostTypeAttributeId')->toArray();
        return CostAttributes::selectRaw(
                'CostTypeAttributeId,
                CostTypeAttributeName,
                max(ValueList) as ValueList,
                IsMandatory,
                DataType,
                max_length,
                AttributeType,
                UnitOfMeasure')
            ->groupByRaw('1,2,4,5,6,7,8')->distinct()->get()
            ->concat(CostTypeAttribute::selectRaw(
                'CostTypeAttributeId,
                CostTypeAttributeName,
                "" as ValueList,
                IsMandatory,
                "" as DataType,
                max_length,
                AttributeType,
                UnitOfMeasure')
                ->distinct()
                ->where('Status', ACTIVE)
                ->get()->map(function($q) {
                    $q['CostTypeAttributeName'] = '[' . $q['CostTypeAttributeName'] . ']';
                    return $q;
                })
                ->whereNotIn('CostTypeAttributeId', $attributeIds));
    }
}
