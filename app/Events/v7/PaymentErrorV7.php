<?php

namespace App\Events\v7;

use App\Console\Commands\RequestExportModuleCommand;
use App\Models\User\UserRole;
use GuzzleHttp\Promise\Create;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Symfony\Component\HttpFoundation\Response;

class PaymentErrorV7 implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * @var string
     */
    protected $url;

    /**
     * @var object
     */
    protected $user;

    /**
     * @var mixed
     *
     */
    protected $users;

    /**
     * @var string
     */
    protected $moduleName;

    /**
     * @var mixed
     */
    protected $request;

    /**
     * @var mixed
     */
    protected $type;

    /**
     * @var mixed
     */
    protected $objectDetails;


    /**
     * Create a new event instance.
     *
     * @return void
     */
    public function __construct($moduleName, $request, $user, $type = null, $users = null, $objectDetails = null)
    {
        $this->moduleName = $moduleName;
        $this->request = $request;
        $this->user = $user;
        $this->type = $type;
        $this->users = $users;
        $this->objectDetails = $objectDetails;
    }


    public function broadcastAs(): string
    {
        return 'App\Events\v7\ExportFilesV7';
    }

    /**
     * The name of the queue on which to place the broadcasting job.
     *
     * @var string
     */
    public $queue = 'files';

    /**
     * Get the channels the event should broadcast on.
     *
     * @return \Illuminate\Broadcasting\Channel|array
     */
    public function broadcastOn()
    {
        if (!$this->type) {
            return new PrivateChannel('files.' . $this->user->UserId);
        } else {
            return new PrivateChannel('files.' . $this->users);
        }
    }

    /**
     * Broadcast only these parameters
     *
     * @return array
     */
    public function broadcastWith()
    {
        try {
            if ($this->moduleName === PAYMENT_FAILED) {
                return ['moduleName' => $this->moduleName, 'statusCode' => Response::HTTP_INTERNAL_SERVER_ERROR, 'paymentMessage' => $this->request];
            }
        } catch (\Exception $e) {
            \Log::info($e->getMessage());
            return ['url' => null, 'moduleName' => $this->moduleName . '.' . $this->request->ExportType, 'statusCode' => Response::HTTP_INTERNAL_SERVER_ERROR];
        }
    }
}
