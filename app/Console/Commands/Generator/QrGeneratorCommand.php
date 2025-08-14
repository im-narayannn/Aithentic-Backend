<?php

namespace App\Console\Commands\Generator;

use App\Library\Classes\Qr;
use App\Models\Item\ItemTechQr;
use App\Models\Technology\ItemTech;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Intervention\Image\Exception\NotFoundException;

class QrGeneratorCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'aithentic:generate-qr
                            {--ItemTechId="" : This used to get ItemTech}
                            {--limit="" : this used to get export type}
                            {--Ids="" : this used only for specified assets}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'This command used to generator qr for all existing assets using batch processing.';

    /**
     * @var Qr
     */
    protected $qr;

    /**
     * @var
     */
    protected $itemTech;

    /**
     * @var
     */
    protected $itemTechIds;

    /**
     * @var int
     */
    protected $limit=5;

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
        $this->qr = new Qr(); // qr library initialization.
    }

    /**
     * Execute the console command.
     *
     * @return void
     */
    public function handle()
    {
        $this->itemTech = $this->option('ItemTechId');
        $this->limit = ($this->option('limit') != 'null') ? $this->option('limit') : $this->limit;
        $this->itemTech= ($this->itemTech == 'null') ? null : $this->itemTech;
        $this->itemTechIds= ($this->itemTech == 'null') ? null : $this->itemTech;
        $items = ($this->itemTech != "\"\"") ? $this->parse((int) $this->itemTech) : $this->parseall();
        $this->itemTechIds = ($this->option('Ids') != 'null') ? json_decode($this->option('Ids')) : null;

        if($this->itemTechIds) {
            $this->parseall($this->itemTechIds);
        }

        if ($items) {
            $this->info('Done!');
        } else {
            $this->warn('process keep in queue!');
        }
    }

    /**
     * This used to generate all existing assets qr.
     *
     * @return bool
     */
    private function parseall($ids = null): bool
    {
        if(!$ids || ($ids && !count($ids))) {
            $items = $this->toArray();
        } elseif ($ids && count($ids)) {
            $items = $ids;
            Log::channel('auto-create-software')->info(json_encode(['QR to be created for Items: ', $ids]));
        } else {
            $items = [];
        }
        
        foreach($items as $item)
        {
            try {
                $this->parse($item);
            } catch ( NotFoundException $exception) {
                $this->warn('Current asset not found.');
            }
        }
        return true;
    }

    /**
     * This used to get generated Qr Status.
     *
     * @param $item
     * @return bool
     * @ref #config('aithentic.model_class.ItemTech')
     */
    private function parse($item): bool
    {
        $counter = ItemTechQr::where('ItemTechId',$item)->get();
        if ($counter->count() < 1) {
            $this->qr->init($item);
            $this->info('qr generated successfully.');
        }
        return true;
    }

    /**
     * This use to execute query for limit to pass in QRCode
     * @return toArray
     */
    private function toArray()
    {
        return ItemTech::leftJoin('ItemTechQRCode', 'ItemTechQRCode.ItemTechId', '=', 'ItemTech.ItemTechId')
                ->where('ItemTechQRCode.ItemTechQRCodeId' , null)
                ->limit($this->limit)->orderByDesc('ItemTech.ItemTechId')->pluck('ItemTech.ItemTechId');
    }
}
