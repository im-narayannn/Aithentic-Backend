<?php

namespace App\Jobs\v7;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Events\v7\QrGeneratorEventV7 as QrGeneratorEvent;

class CreateItemTechQrV7 implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $itemTechId;
    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($itemTechId)
    {
       $this->itemTechId = $itemTechId;
    }

    /**
     * Calling Event with listener to generate all Item tech Qr
     *
     * @return void
     */
    public function handle()
    {
        event(new QrGeneratorEvent($this->itemTechId));
    }
}
