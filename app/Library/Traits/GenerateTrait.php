<?php

namespace App\Library\Traits;

use App\Library\Resources\Uuid;
use Illuminate\Support\Facades\Storage;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

/**
 * This would generate Qr code.
 */
trait GenerateTrait
{
    use AwsTrait, CreateTrait, ShortTrait;

    /**
     * @var int
     */
    protected static $string = 100000000;

    /**
     * @var string
     */
    protected static $format = 'png';

    /**
     * @var null
     */
    protected $filePathS3= null;

    /**
     * @var null
     */
    protected $authId = null;

    /**
     * @var null
     */
    protected $code = null;



    /**
     * This method used to return QR code
     *
     * @param int $itemTechId
     * @param $format
     * @return void
     */
    public function init(int $itemTechId, $format=null) : void
    {
        $arr = [];
        // auth check & if not admin clientid parsed
        $this->authId = (auth('api')->user()) ? auth('api')->user()->userClientLink->ClientId : 1;
        // code initialize and encrypt and short url
        $this->code = $this->initialize(Uuid::unique(md5($itemTechId)));
        // array merge with png and svg format
        array_push(
            $arr,
            $this->png($itemTechId, $format),
            $this->svg($itemTechId)
            );
        // transform array into database fields
        $this->transform($arr);
    }

    /**
     * This used to transform the multiple array values.
     *
     * @param $values
     * @return array
     */
    private function transform($values): array
    {
        $transform = [];
        // loop svg and png array
        foreach($values as $value)
        {
            $result = (object) $value;
            $attributes = array( 'ItemTechId'=> $result->itemTechId, 'QRCode'=> $result->code,
                'QRCodeUrl'=>$result->url,'CreatedBy' =>$this->authId,'UpdatedBy' =>$this->authId,
                'FileFormat' =>$result->type,
                'CreatedAt' => now()->toDateTimeString(),
                'UpdatedAt' => now()->toDateTimeString()
            );
            // pushing array into transform
            array_push($transform, $attributes);
        }
        // transform array into parse
        return $this->parse($transform);
    }

    /**
     * This use to pass array into create Trait
     *
     * @param $arrays
     * @return array
     */
    public function parse($arrays): array
    {
        $parseData = [];
        // chunking array upto 2 for large dataset
        $chunks = array_chunk($arrays, 2);
        foreach($chunks as $chunk)
            $parseData[] =  $this->insert($chunk);

        return $parseData;
    }

    /**
     *  This used to generate png QR
     *
     * @TODO - optimization of png image using Optimizer
     *
     * @param $format
     * @return array
     */
    private function png($itemTechId, $format = null): array
    {
        // format setup for png
        $format = ($format) ? $format : static::$format;
        //dd($filepath); public_path().'/qr-code/'. public_path
        //$optimizer = Optimizer::optimize( public_path().'/qr-code'); if($optimizer)
        $filepath = QrCode::format($format)
            ->size(76)
            ->generate($this->code, Uuid::unique(md5($itemTechId)).'_qr.png','image/png');
        return $this->response($filepath,$itemTechId,'png');

    }

    /**
     *  This used to generate svg QR
     *
     * @param $itemTechId
     * @return array
     */
    private function svg($itemTechId): array
    {
        $filepath = QrCode::size(76)
            ->generate($this->code, Uuid::unique(md5($itemTechId)).'_qr.svg');
        return $this->response($filepath,$itemTechId);
    }

    /**
     *  This used to return response body of moved file
     *
     * @param $filepath
     * @param $itemTechId
     * @param string $format
     * @return array
     */
    private function response($filepath, $itemTechId, string $format= 'svg'): array
    {
        $filename='';
        if($this->move($filepath,Uuid::unique(md5($itemTechId)).'_qr.'.$format)){
            $filename = Storage::disk('s3')
                ->url($this->remote(Uuid::unique(md5($itemTechId)), $format));
        }
        return  array(
            'url' =>$filename ,
            'code' => $this->code,
            'type' => $format,
            'itemTechId' => $itemTechId);
    }

    /**
     * This used to prepare remote address path along with format.
     *
     * @param $item
     * @param $format
     * @return string
     */
    private function remote($item, $format): string
    {
        return config('aithentic.utility.storage.technology').'-scan-qr-images/'.$item.'_qr.'.$format;
    }
}
