<?php
namespace App\Library\Traits;
use App\Models\Item\ItemTechQr;

/**
 * This would view ItemTech Request
 */
trait ViewTriat {

    /**
     * This used to get ItemTech detail.
     *
     * @param $itemTechId
     * @return mixed
     */
    public function view($itemTechId)
    {
        return ItemTechQr::where('ItemTechId',$itemTechId)->first();
    }
}
