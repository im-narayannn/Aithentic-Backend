<?php

namespace App\Events\v7;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class QrGeneratorEventV7
{
    use Dispatchable, InteractsWithSockets, SerializesModels;


    /**
     * @var null
     */
    public $itemTechId;

    /**
     * Create a new event instance.
     *
     * @return void
     */
    public function __construct($itemTechId)
    {
       $this->itemTechId = $itemTechId;
       
    }

    /**
     * Get the channels the event should broadcast on.
     *
     * @return \Illuminate\Broadcasting\Channel|array
     */
    public function broadcastOn()
    {
        return new PrivateChannel('channel-name');
    }
}
