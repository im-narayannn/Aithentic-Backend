<?php

namespace App\Listeners;

use App\Events\v8\QrGeneratorEvent;
use Illuminate\Support\Facades\Artisan;

class QrGeneratorListener
{
    /**
     * Create the event listener.
     *
     * @return void
     */
    public function __construct()
    {
        //
    }

    /**
     * Handle the event.
     *
     * @param  object  $event
     * @return void
     */
    public function handle(QrGeneratorEvent $event)
    {
        Artisan::call('aithentic:generate-qr', ['--ItemTechId' => $event->itemTechId]);
    }
}
