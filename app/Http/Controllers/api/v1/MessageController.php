<?php

namespace App\Http\Controllers\api\v1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ComposeMessage;
use App\Services\v1\Messages;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class MessageController extends Controller
{
    /**
     * @var int
     */
    protected $status = Response::HTTP_OK;

    /**
     * @var string
     */
    protected $message = '';

    /**
     * @var string
     */
    protected $startExecutionTime;

    public function __construct()
    {
        $this->messageService = new Messages;
        $this->startExecutionTime = microtime(true);
    }

    /**
     * get assets for compose message dropdown
     */
    public function getAssets(Request $request)
    {
        try {
            $this->response = $this->messageService->getAction($request, "getAssets");
            $this->message = count($this->response) ? __('message.fetched_successfully', ['name' => 'Assets']) :
                __('message.not_found', ['name' => 'Assets']);
            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * get assets for compose message dropdown
     */
    public function getContracts(Request $request)
    {
        try {
            $this->response = $this->messageService->getAction($request, "getContracts");
            $this->message = count($this->response) ? __('message.fetched_successfully', ['name' => 'Contracts']) :
                __('message.not_found', ['name' => 'Contracts']);
            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * get assets for compose message dropdown
     */
    public function sendInvitationEmail(Request $request)
    {
        try {
            $this->response = $this->messageService->getAction($request, "sendInvitationEmail");
            $this->message = $this->response ? __('message.sent_successfully', ['name' => 'Email']) :
                __('message.something_went_wrong_please_try_again');
            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * get list of recipients to send messages
     */
    public function getRecipients(Request $req) {
        try {
            $res = $this->messageService->getAction($req, 'getRecipients');
            return response()->json(
                ['data' => $res, 'message' => __('message.fetched_successfully', ['name' => 'Recipients'])],
                Response::HTTP_OK
            );
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * compose message
     */
    public function composeReplyMessage(ComposeMessage $req) {
        try {
            $res = $this->messageService->getAction($req, 'composeReplyMessage');
            if($res) {
                $status = Response::HTTP_OK;
                $message = __('message.sent_successfully', ['name' => 'Message']);
            } else {
                $status = Response::HTTP_UNPROCESSABLE_ENTITY;
                $message = __('message.something_went_wrong_please_try_again');
            }
            return response()->json(
                ['data' => $res, 'message' => $message],
                $status
            );
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * list of received messages
     */
    public function inboxMessageList(Request $req) {
        try {
            $res = $this->messageService->getAction($req, 'inbox');
            return response()->json(
                ['data' => $res['paginator'], 'latestMessage' => $res['latestMessage'], 'message' => __('message.fetched_successfully', ['name' => 'Messages'])],
                Response::HTTP_OK
            );
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * list of sent messages
     */
    public function sentMessageList(Request $req) {
        try {
            $res = $this->messageService->getAction($req, 'sent');
            return response()->json(
                ['data' => $res['paginator'], 'latestMessage' => $res['latestMessage'], 'message' => __('message.fetched_successfully', ['name' => 'Messages'])],
                Response::HTTP_OK
            );
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * get message details
     */
    public function messageDetails(Request $req) {
        try {
            $res = $this->messageService->messageDetails($req);
            return response()->json(
                ['data' => $res, 'message' => __('message.fetched_successfully', ['name' => 'Message'])],
                Response::HTTP_OK
            );
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * remove message
     */
    public function removeMessage(Request $req) {
        try {
            $res = $this->messageService->removeMessage($req);
            if($res) {
                $status = Response::HTTP_OK;
                $message = __('message.removed_successfully', ['name' => 'Message']);
            } else {
                $status = Response::HTTP_UNPROCESSABLE_ENTITY;
                $message = __('message.something_went_wrong_please_try_again');
            }
            return response()->json(
                ['data' => $res, 'message' => $message],
                $status
            );
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * update message status
     */
    public function updateMessageStatus(Request $req) {
        try {
            $res = $this->messageService->updateMessageStatus($req);
            if($res) {
                $status = Response::HTTP_OK;
                $message = __('message.updated_successfully', ['name' => 'Message status']);
            } else {
                $status = Response::HTTP_UNPROCESSABLE_ENTITY;
                $message = __('message.something_went_wrong_please_try_again');
            }
            return response()->json(
                ['data' => $res, 'message' => $message],
                $status
            );
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * flag message
     */
    public function flagMessage(Request $req) {
        try {
            $res = $this->messageService->flagMessage($req);
            if($res) {
                $status = Response::HTTP_OK;
                if($req->IsFlag)
                    $message = __('message.flagged_successfully', ['name' => 'Message']);
                else
                    $message = __('message.unflagged_successfully', ['name' => 'Message']);
            } else {
                $status = Response::HTTP_UNPROCESSABLE_ENTITY;
                $message = __('message.something_went_wrong_please_try_again');
            }
            return response()->json(
                ['data' => $res, 'message' => $message],
                $status
            );
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * update message if it is read
     */
    public function readMessage(Request $req) {
        try {
            $res = $this->messageService->readMessage($req);
            if($res) {
                $status = Response::HTTP_OK;
                $message = __('message.updated_successfully', ['name' => 'Message status']);
            } else {
                $status = Response::HTTP_UNPROCESSABLE_ENTITY;
                $message = __('message.something_went_wrong_please_try_again');
            }
            return response()->json(
                ['data' => $res, 'message' => $message],
                $status
            );
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }
}