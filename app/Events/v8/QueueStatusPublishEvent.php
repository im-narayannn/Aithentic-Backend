<?php

namespace App\Events\v8;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Symfony\Component\HttpFoundation\Response;

/**
 * Event for broadcasting bulk queue processing status updates to private channels
 */
class QueueStatusPublishEvent implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /** @var mixed Target user for broadcast */
    public $user;

    public $requestId;

    /** @var string Constant module identifier */
    public $moduleName = 'bulk';

    /**
     * Create a new queue status event instance
     *
     * @param mixed $user Recipient user instance
     * @param array $data Queue status data payload
     */
    public function __construct(mixed $user, int $requestId)
    {
        $this->user = $user;
        $this->requestId = $requestId;
    }

    /**
     * Define the broadcast channel
     *
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        // FIXME: Why are we using files channel here? Can we please have a notifications queue?
        return [
            new PrivateChannel('files.' . $this->user),
        ];
    }

    /**
     * Define broadcast payload structure
     */
    public function broadcastWith(): array
    {
        return [
            'moduleName' => $this->moduleName,
            'requestId' => $this->requestId,
            'statusCode' => Response::HTTP_OK,
        ];
    }
}
