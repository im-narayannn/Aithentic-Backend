<?php
namespace App\Library\Traits;

use App\Models\Item\ItemTechQr;

/**
 * This would move create ItemTech record
 */
trait CreateTrait {

    /**
     * This used to create qr code record for ItemTech
     *
     * @param $object
     * @return mixed
     */
    public function creates($object = array())
    {
        return ItemTechQr::create($object);
    }

    /**
     * This used to insert chunk data using insert method.
     *
     * @param $object
     * @return mixed
     */
    public function insert($object = array())
    {
        return ItemTechQr::insert($object);
    }
}
