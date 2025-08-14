<?php

namespace App\Observers;

use App\Models\Item\ItemTechQr;

class QrcodeRetriveObserver
{

    public function retrieved(ItemTechQr $itemTechQr)
    {
        // operations here on retriving itemTechQr

        //dd($itemTechQr);
    }
}
