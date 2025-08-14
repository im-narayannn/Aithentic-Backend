<?php

namespace Aithentic\Account\Http\Controllers\api\v1;

use Aithentic\Account\Http\Requests\{AccountRequest, AccountCancelRequest};
use Aithentic\Account\Services\v1\AccountAction;
use App\Http\Controllers\Controller;
use App\Models\Request\SuspendRequest;
use App\Services\v1\Subscriptions;
use Carbon\Carbon;
use Symfony\Component\HttpFoundation\Response;

class AccountController extends Controller
{
    /**
     * @var int
     */
    protected $status = Response::HTTP_OK;

    /**
     * @var int
     */
    protected $validationError = Response::HTTP_UNPROCESSABLE_ENTITY;

    /**
     * @var array
     */
    protected $response = [];

    /**
     * @var object
     */
    public $action;

    /**
     * @var string
     */
    protected $startDate;

    /**
     * @var string
     */
    protected $endDate = '';

    /**
     * @var string
     */
    protected $description = '';

    /**
     * @var object
     */
    protected $startExecutionTime;

    /**
     * @var object
     */
    protected $endExecutionTime;

    /**
     * @var object
     */
    private $suscriptions;

    /**
     * @var string
     */
    private $message = '';


    /**
     * AccountController constructor.
     */
    public function __construct()
    {
        $this->action = new AccountAction();
        $this->suscriptions = new Subscriptions();
        $this->startExecutionTime = microtime(true);
    }

    /**
     * This used to suspend User Account
     *
     * @algorithm
     * 1. checking request & validating request
     * 2. if user role isn't subscriber then error unauthorized to make this request.
     * 3. See if there any active contracts if so then send error
     * 4. check team members
     * 5. Deactivate all members & change subscriber status to suspend.
     * 6. Cancel stripe subscription
     *
     * @param AccountRequest $request
     * @return object
     */
    public function suspendAccount(AccountRequest $request): object
    {
        $this->startDate = ($request->startDate == '') ?
            Carbon::createFromFormat('Y-m-d H:i:s', date('Y-m-d', strtotime(Carbon::now()))) :
            Carbon::createFromFormat('Y-m-d H:i:s', $request->startDate);
        $this->endDate = ($request->endDate == '') ?
            Carbon::createFromFormat('Y-m-d H:i:s', date('Y-m-d', strtotime(Carbon::now() . ' + 90 days'))) :
            Carbon::createFromFormat('Y-m-d H:i:s', $request->endDate);
        $this->description = !empty($request->description) ? $request->description : $this->description;
        if (!$request->status || $request->status == 0) {
            return $this->sendError(__('message.invalid_argument_request'), $this->validationError);
        }
        if (!$this->checkForDates($this->startDate, $this->endDate)) {
            return $this->sendError(__('message.maximum_days_limit_exceeded'), $this->status);
        }
        // dd($this->startDate, $this->endDate);
        // response object changed.
        $this->response = $this->action->requestAction(
            'suspend',
            $this->startDate,
            $this->endDate,
            $this->description,
            $request->markContractInactive
        );
        //$this->endExecutionTime = $this->calculateTime(); // response execution time
        // response & error
        return (!$this->response->success) ?
            $this->sendError(
                $this->response->message,
                $this->response->status,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            ) :
            $this->sendResponse(
                $this->response->message,
                $this->response->status,
                $this->response->data,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
    }

    /**
     * This used to restore Subscriber account payment method remain inactive
     *
     * @algorithm
     * 1. checking request & validating request
     * 2. if user role isn't subscriber then error unauthorized to make this request.
     * 3. check team members
     * 4. Activate all members & change subscriber status to Active.
     * 5. Reactivate previously used subscription
     *
     * @param AccountRequest $request
     * @return object
     */
    public function restoreAccount(AccountRequest $request): object
    {
        if (!$request->status || $request->status == 0) {
            return $this->sendError(__('message.invalid_argument_request'), $this->validationError);
        }
        $this->response = $this->action->requestAction(SuspendRequest::REACTIVATE); // suspend service
        //$this->endExecutionTime = $this->calculateTime(); // response execution time
        // response & error
        return (!$this->response->success) ?
            $this->sendError(
                $this->response->message,
                $this->response->status,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            ) :
            $this->sendResponse(
                $this->response->message,
                $this->response->status,
                $this->response->data,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
    }

    /**
     * This used to withdraw suspend request of current logged in client
     *
     * @param AccountRequest $request
     * @return object
     */
    public function suspendWithdrawAccount(AccountRequest $request): object
    {
        if (!$request->status) {
            return $this->sendError(__('message.invalid_argument_request'), $this->validationError);
        }
        $this->response = $this->action->requestAction(SuspendRequest::WITHDRAWSUSPEND);
        // response & error
        return (!$this->response->data) ?
            $this->sendError(
                __('message.account_already_cancelled'),
                Response::HTTP_UNPROCESSABLE_ENTITY,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            ) :

            $this->sendResponse(
                $this->response->message,
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
    }

    /**
     * This used to get the previously used plan.
     *
     * 1. get previous subscription of the current login user.
     * @return object
     */
    public function getPreviousSuscription(): object
    {
        $this->response = $this->suscriptions->index();
        if (!$this->response->success) {
            return $this->apiException($this->response->exception);
        }
        //echo '<pre>'; print_r($this->response); exit;
        $this->message = __('message.current_subscription');
        return $this->sendResponse(
            $this->message,
            $this->status,
            $this->response,
            $this->executionTime($this->startExecutionTime, $this->calculateTime())
        );
    }

    /**
     * This used to check for difference of two dates
     *
     * @return bool
     */
    private function checkForDates(): bool
    {
        return $this->startDate->diffInDays($this->endDate) <= 90;
    }

    /**
     * This used to Cancel Account
     *
     * @param AccountCancelRequest $request
     * @return object|mixed
     */
    public function cancelAccount(AccountCancelRequest $request): object
    {
        $this->response = $this->action->requestAction(SuspendRequest::CANCEL_REQUESTED,'', '', '', $request->MarkContractInactive, $request);
        // response & error
        return (!$this->response->success) ?
        $this->sendError(
            $this->response->message,
            $this->response->status,
            $this->executionTime($this->startExecutionTime, $this->calculateTime())
        ) :
        $this->sendResponse(
            $this->response->message,
            $this->response->status,
            $this->response->data,
            $this->executionTime($this->startExecutionTime, $this->calculateTime())
        );
    }
}
