<?php

namespace App\Events\v8;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ProductDataQueuedEvent
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * @var string
     */
    public $eventType;

    /**
     * @var mixed
     */
    public $data;

    /**
     * @var int
     */
    public $userId;

    /**
     * Create a new event instance.
     *
     * @return void
     */
    public function __construct($data, $eventType, $userId)
    {
        $this->data = $data;
        $this->eventType = $eventType;
        $this->userId = $userId;
    }
}
