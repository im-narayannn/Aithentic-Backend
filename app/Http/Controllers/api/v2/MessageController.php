<?php

namespace App\Http\Controllers\api\v2;

use App\Http\Controllers\Controller;
use App\Http\Requests\InboxRequest;
use App\Services\v1\Messages;
use Exception;
use Symfony\Component\HttpFoundation\Response;

class MessageController extends Controller
{

    /**
     * @var string
     */
    protected $message = '';

    /**
     * @var int
     */
    protected $status= Response::HTTP_OK;

    /**
     * @var array
     */
    protected $response = [];

    /**
     * @var string
     */
    protected $startExecutionTime;

    /**
     * @var Messages
     */
    protected $messageService;

    /**
     * @var string
     */
    protected $type = 'inbox';

    /**
     * Message Service initialization
     */
    public function __construct()
    {
        $this->messageService = new Messages;
        $this->startExecutionTime = microtime(true);
    }

    /**
     * @param InboxRequest $request
     * @return object
     */
    public function mount(InboxRequest $request): object
    {
        $this->type = ($request->type == 'sent') ? 'sent' : $this->type;
        try{
            $this->response = $this->messageService->requestAction($request, $this->type);
            return  $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (Exception $e)
        {
            return $this->apiException($e);
        }
    }



}
