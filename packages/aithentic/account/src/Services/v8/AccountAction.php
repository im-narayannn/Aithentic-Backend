<?php

namespace Aithentic\Account\Services\v8;

use App\Jobs\v8\AccountCancellationRequest;
use App\Jobs\v8\DeleteSubscriptionConnector;
use App\Jobs\v8\AADAlert\RestoreAccountJob;
use App\Jobs\v8\SystemAlert;
use App\Models\Clients\Client;
use App\Models\Contract\Contract;
use App\Models\Request\CancellationRequest;
use App\Models\Request\CancellationRequestLogs;
use App\Models\Request\SuspendRequest;
use App\Models\Transaction\Subscription;
use App\Models\Transaction\SubscriptionLog;
use App\Models\User\User;
use App\Models\User\UserClientLink;
use App\Models\User\UserRole;
use App\Services\v8\Payment as PaymentService;
use Carbon\Carbon;
use Exception;
use Symfony\Component\HttpFoundation\Response;

/*
|--------------------------------------------------------------------------
| Account Action
|--------------------------------------------------------------------------
|
| This Service used to handle account action for subscribers
| Restore and Suspend action has been handle within this class
|
*/


class AccountAction
{

    /**
     * @var object
     */
    protected $query;

    /**
     * @var object
     */
    protected $user;

    /**
     * @var string
     */
    protected $message = '';

    /**
     * @var object
     */
    protected $clientId;

    /**
     * @var int
     */
    protected $contractCount = 0;

    /**
     * @var object
     */
    protected $status = Response::HTTP_OK;

    /**
     * @var array
     */
    protected $response = [];

    /**
     * @var bool
     */
    protected $success = false;

    /**
     * @var string
     */
    protected $action = 'Active';

    /**
     * @var bool
     */
    protected $restore = false;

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
    protected $subscription;

    /**
     * @var string
     */
    protected $subscriptionId = '';

    /**
     * @var bool
     */
    protected $markContractInactive = false;

    /**
     * @var mixed
     */
    protected $details;


    /**
     *  This used to handle both suspension and restore account.
     *
     * @param $request
     * @param string $startDate
     * @param string $endDate
     * @param string $description
     * @return object
     */
    public function requestAction($request, string $startDate = '', string $endDate = '', string $description = '', string $markContractInactive = null, $details = null)
    {
        $this->startDate = !empty($startDate) ? $startDate : $this->startDate;
        $this->endDate = !empty($endDate) ? $endDate : $this->endDate;
        $this->description = !empty($description) ? $description : $this->description;
        $this->subscription = auth('api')->user()->userClientLink->subscription;
        $this->subscriptionId = $this->subscription->SubscriptionId;
        $this->markContractInactive = $markContractInactive;
        $this->details  = $details; // Used to get more data from request
        $this->clientId = auth('api')->user()->userClientLink->ClientId;
        switch($request) {
            case SuspendRequest::SUSPEND: return $this->suspendAction();
            case SuspendRequest::REACTIVATE: return $this->restoreAction();
            case SuspendRequest::WITHDRAWSUSPEND: return $this->withdrawSuspendAction();
            case SuspendRequest::CANCEL_REQUESTED: return $this->cancelAccount();
        }
    }

    /**
     * This used to get suspend account status
     *
     * @return object
     */
    private function suspendAction(): object
    {
        try {
            $this->user = $this->checkUserRole(); // requested user role as subscriber check
            $this->message = __('message.account_already_suspended');
            $this->clientId = auth('api')->user()->userClientLink->ClientId; // get client id
            // check if there are any pending contracts
            $this->response = $this->checkClientStatus();
            $contracts = cancelPendingContracts($this->clientId, $this->startDate, $this->endDate);
            if(count($contracts) && !$this->markContractInactive) {
                $this->message = __('message.fetched_successfully', ['name' => 'Contracts']);
                return (object) [
                    'success' => true,
                    'message' => $this->message,
                    'status' => $this->status,
                    'data' => ['contractsPending' => $contracts, 'status' => $this->response]
                ];
            }

            if ($this->user->role->RoleId != UserRole::SUPPORTSUBSCRIBER && $this->user->role->RoleId != UserRole::ENDUSERSUBSCRIBER && $this->user->role->RoleId != UserRole::MANUSUBSCRIBER && $this->user->role->RoleId != UserRole::SUPPLIERSUBSCRIBER) {
                $this->message = __('message.unauthorized_to_send_request');
                return (object) ['success' => false, 'message' => $this->message, 'status' => Response::HTTP_UNPROCESSABLE_ENTITY];
            }
            $this->contractCount = (getContracts($this->clientId, [Contract::ACTIVE, Contract::CANCEL_REQUEST, Contract::ACCEPTED]) > 0) ?
                getContracts($this->clientId, [Contract::ACTIVE, Contract::CANCEL_REQUEST, Contract::ACCEPTED]) : $this->contractCount; // get active contract count

            if ($this->contractCount > 0) {
                return (object) [
                    'success' => false,
                    'message' => __('message.make_sure_statement', ['count' => $this->contractCount]),
                    'status' => Response::HTTP_UNPROCESSABLE_ENTITY
                ];
            }

            // check for suspend account action
            if (!$this->requestSuspendedAction()) {
                return (object) [
                    'success' => false,
                    'message' => __('message.account_already_suspended'),
                    'status' => Response::HTTP_UNPROCESSABLE_ENTITY
                ];
            } // suspend request insert
            //$this->getUserTeam(); // get all company UserAccount associated
            $this->response = $this->checkClientStatus();
            return (object) [
                'success' => true, 'status' => Response::HTTP_OK,
                'message' => __('message.account_suspended_sucess'),
                'data' => ['contractsPending' => $contracts, 'status' => $this->response]
            ];
        }catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * This used to get restore account status
     *
     * @return object
     */
    private function restoreAction(): object
    {
        try {
            $this->restore = true;
            $this->user = $this->checkUserRole(); // requested user role as subscriber check
            $this->message = __('message.account_already_restored');
            // user role not a subscriber
            if ($this->user->role->RoleId != UserRole::SUPPORTSUBSCRIBER && $this->user->role->RoleId != UserRole::ENDUSERSUBSCRIBER && $this->user->role->RoleId != UserRole::MANUSUBSCRIBER && $this->user->role->RoleId != UserRole::SUPPLIERSUBSCRIBER) {
                $this->message = __('message.unauthorized_to_send_request');
                return (object) [
                    'success' => false,
                    'message' => $this->message,
                    'status' => $this->status
                ];
            }
            $this->clientId = auth('api')->user()->userClientLink->ClientId; // get client id
            $alreadyRestored = $this->getRestoreCount();
            if ($alreadyRestored >= 1) {
                return (object) [
                    'success' => false,
                    'message' => __('message.account_already_restored'),
                    'status' => $this->status
                ];
            }
            $restore = $this->restoreSubscription(); // used to unPause subscription.
            if($restore) {
                $this->requestSuspendedAction(false); // suspend request insert
                //$this->getUserTeam(); // get all company UserAccount associated
                SystemAlert::dispatch(auth('api')->user()->userClientLink->ClientId, auth('api')->user()->UserId, SuspendRequest::SUSPEND_REACTIVATED, $this->startDate);
                $this->response = $this->checkClientStatus();
                getHelperFunctions()->logEmailSent('alertSourceType-restoreAction', auth('api')->user()->userClientLink->ClientId, null);
                return (object) [
                    'success' => true,
                    'status' => $this->status,
                    'message' => __('message.account_restore_sucess'),
                    'data' => $this->response
                ];
            } else {
                //notification
                return (object) [
                    'success' => false,
                    'status' => Response::HTTP_UNPROCESSABLE_ENTITY,
                    'message' => __('message.account_restore_failed'),
                    'data' => false
                ];
            }
        } catch (\Stripe\Exception\CardException $e) {
            return (object) [
                'success' => false, 'status' => $e->getHttpStatus(),
                'message' => $e->getMessage(),
                'data' => $e->getMessage()
            ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * check for user
     * @return \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Eloquent\Model|object|null
     */
    private function checkUserRole()
    {
        return User::with('role')->where('UserId', auth('api')->user()->UserId)->first();
    }

    /**
     * check for client status
     * @return string
     */
    private function checkClientStatus()
    {
        return Client::where('ClientId', $this->clientId)->first()->ClientStatus;
    }

    /**
     * withdraw suspend request
     * @return bool
     */
    private function withdrawSuspendAction()
    {
        $data = SuspendRequest::where(['SubscriptionId' => $this->subscriptionId])
            ->whereIn('Status', [SuspendRequest::SUSPEND_REQUESTED])
            ->update(['Status' => SuspendRequest::SUSPEND_REQUEST_WITHDRAWN]);

        if ($data) {
            SystemAlert::dispatch(auth('api')->user()->userClientLink->ClientId, auth('api')->user()->UserId, 
            SuspendRequest::WITHDRAWSUSPEND, $this->startDate);

            getHelperFunctions()->logEmailSent('alertSourceType-withdrawSuspendAction', auth('api')->user()->userClientLink->ClientId, null);
            
            // Alert notification for super admin
            $suspendRequestedId = SuspendRequest::where('SubscriptionId', $this->subscriptionId)->where('Status', SuspendRequest::SUSPEND_REQUEST_WITHDRAWN)->first()->SuspendSubscriptionRequestId;
            AccountCancellationRequest::dispatch(SUSPEND_REQUEST, CancellationRequest::ADMIN_CLIENT_ID, auth('api')->user(), CANCEL_SUSPEND_REQUESTED, $suspendRequestedId);
            $this->message = __('message.suspend_request_withdrawn');
            $this->status = Response::HTTP_OK;
        } else {
            $this->message = __('message.something_went_wrong_please_try_again');
            $this->status = Response::HTTP_INTERNAL_SERVER_ERROR;
        }

        return (object)[
            'message' => $this->message,
            'status' => $this->status,
            'data' => $data
        ];
    }

    /**
     * withdraw cancel request
     * @return bool
     */
    private function withdrawCancelAction()
    {
        $data = SuspendRequest::where(['SubscriptionId' => $this->subscriptionId])
            ->whereIn('Status', [SuspendRequest::CANCEL_REQUESTED])
            ->update(['Status' => SuspendRequest::CANCEL_REQUEST_WITHDRAWN]);

        if ($data) {
            $this->message = __('message.updated_successfully', ['name' => 'Account']);
            $this->status = Response::HTTP_OK;
        } else {
            $this->message = __('message.something_went_wrong_please_try_again');
            $this->status = Response::HTTP_INTERNAL_SERVER_ERROR;
        }

        return (object)[
            'message' => $this->message,
            'status' => $this->status,
            'data' => $data
        ];
    }

    /**
     * This used to get team members of the subscriber
     *
     * @param void
     * @return void
     */
    private function getUserTeam(): void
    {
        // check for action
        $suspend = ($this->restore) ? 'restore' : 'suspend';
        $teamMembers = UserClientLink::with('user')
            ->where('ClientId', $this->clientId)
            ->get();
        if ($teamMembers->count() > 0) {
            foreach ($teamMembers as $teamUser) {
                if ($suspend != 'suspend') {
                    SystemAlert::dispatch($this->clientId, $teamUser->UserId, 'Restore', $this->startDate);
                    getHelperFunctions()->logEmailSent('getUserTeam-SystemAlert', $teamUser, null);
                    RestoreAccountJob::dispatch($teamUser->UserId, $this->clientId);
                    getHelperFunctions()->logEmailSent('RestoreAccountJob', $teamUser, null);
                    
                } else {
                    SystemAlert::dispatch($this->clientId, $teamUser->UserId, 'Suspend', $this->startDate);
                    getHelperFunctions()->logEmailSent('alertSourceType-getUserTeam', $this->clientId, null);
                }
                $this->actionTeamAccount($teamUser->UserId, $suspend);
            }
        }
    }

    /**
     * This used to update the status of team members
     *
     * @param $memberId
     * @param $action
     * @return bool
     */
    private function actionTeamAccount($memberId, $action): bool
    {
        if ($action == 'suspend') {
            $this->action = ($memberId == auth('api')->user()->UserId) ? 'Suspend' : 'Inactive';
        }
        // account action
        $this->message = __('message.account_suspended_sucess');
        // default action and suspend action
        $updateStatus = User::where(
            'UserId',
            $memberId
        )->update(['UserStatus' => $this->action]);
        if ($updateStatus) {
            return true;
        }
        return false;
    }

    /**
     * This method used to end the subscription.
     * @return void
     */
    private function endSubscription(): void
    {
        try {
            $subscription = new PaymentService();
            $res = $subscription->pauseSubscription($this->clientId, $this->startDate, $this->endDate, $this->subscription->SubscriptionStripeId);
            if (!$res) {
                return;
            }
        } catch (Exception $exception) {
            $this->status = Response::HTTP_INTERNAL_SERVER_ERROR;
            $this->message = $exception->getMessage();
            return;
        }
    }

    /**
     * This used for Restore Subscription
     * @return bool
     */
    private function restoreSubscription(): bool
    {
        try {
            $subscription = new PaymentService();
            $res = $subscription->revertPausedSubscription($this->subscription);
            if (!$res) {
                //notification
                return false;
            }

            $updateData = [
                'SubscriptionStripeId' => $res->id,
                'SlotSubscriptionItemStripeId' => $res->items->data[0]->id,
                'StripeStatus' => $res->status,
                'BasicSubscriptionItemStripeId' => null
            ];

            // $updateData['SlotSubscriptionItemStripeId'] = $res->items->data[0]->id;
            Subscription::where('SubscriptionId', $this->subscriptionId)->update($updateData);
            return Client::where('ClientId', $this->clientId)->update(['ClientStatus' => $res->status === Subscription::ACTIVE ? Client::ACTIVE : 'Inactive']);
        } catch (\Stripe\Exception\CardException $e) {
            throw new \Stripe\Exception\CardException($e->getMessage());
        } catch (Exception $e) {
            // app('sentry')->captureException($exception);
            throw new \Exception($e->getMessage());
        }
    }

    /**
     *  Suspend Status create and update.
     *
     * @param bool $flag
     * @return bool
     */
    private function requestSuspendedAction(bool $flag = true): bool
    {
        try {
            $suspendRequested = SuspendRequest::where(['SubscriptionId' => $this->subscriptionId])
            ->whereIn('Status', [SuspendRequest::SUSPEND_REQUESTED, SuspendRequest::SUSPENDED])
            ->count();
            if (!$flag &&   $suspendRequested) { //if subscription suspended and flag is false(restore)
                return (bool)$this->updateAccount();
            } else if (!$suspendRequested && $flag) {
                return (bool)$this->insertSuspendRequestAccount();
            } else {
                return false;
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * @return mixed
     */
    private function updateAccount()
    {
        $suspendDetails = SuspendRequest::where('SubscriptionId', $this->subscriptionId)
            ->where('Status', SuspendRequest::SUSPENDED)
            ->update(['Status' => SuspendRequest::SUSPEND_REACTIVATED]);
        // Alert notification for super admin
        $suspendSubscriptionRequestId = SuspendRequest::where('SubscriptionId', $this->subscriptionId)->where('Status', SuspendRequest::SUSPEND_REACTIVATED)->first()->SuspendSubscriptionRequestId;
        AccountCancellationRequest::dispatch(SUSPEND_REQUEST, CancellationRequest::ADMIN_CLIENT_ID, auth('api')->user(), UNSUSPEND_ALERT_ID, $suspendSubscriptionRequestId);
        return $suspendDetails;
    }

    /**
     * insert record in EndSubscription table
     * insert record in SubscriptionLog table
     * @return mixed
     */
    private function insertSuspendRequestAccount()
    {
        try {
            if($this->subscription->BillingType !== Subscription::FREEPLAN) {
                $this->endSubscription(); // end user subscription
            }
            $values = [
                'SuspendRequestStartDate' => $this->startDate,
                'SuspendRequestEndDate' => $this->endDate,
                'SuspendRequestDescription' => $this->description,
                'Status' => SuspendRequest::SUSPENDED,
                'SubscriptionId' => $this->subscriptionId,
                'SuspendRequestCount' => 1
            ];
            $suspend = SuspendRequest::where('SubscriptionId', $this->subscriptionId)->where(fn ($q) => $q->where('Status', SuspendRequest::SUSPEND_REQUEST_WITHDRAWN)->orWhere('Status', SuspendRequest::SUSPEND_REACTIVATED));
            if (Carbon::createFromFormat(Carbon::DEFAULT_TO_STRING_FORMAT, $this->startDate)->toDateString() === Carbon::createFromFormat(Carbon::DEFAULT_TO_STRING_FORMAT, now('UTC'))->toDateString()) {
                $suspend->count() ? $suspend->update($values) : $suspend->create($values);
                Client::where('ClientId', $this->clientId)->update(['ClientStatus' => Client::SUSPENDED]);
                $subscription = array_filter(Subscription::where('ClientId', $this->clientId)->first()->toArray(), fn ($q) => $q != 'CompanyAddressId', ARRAY_FILTER_USE_KEY);
                SystemAlert::dispatch(auth('api')->user()->userClientLink->ClientId, auth('api')->user()->UserId, SuspendRequest::SUSPENDED, $this->startDate, $this->endDate);

                getHelperFunctions()->logEmailSent('alertSourceType-insertSuspendRequestAccount', auth('api')->user()->userClientLink->ClientId, null);

                $contractIds = cancelPendingContracts($this->clientId, $this->startDate, $this->endDate);
                Contract::where('ContractId', $contractIds)->update(['ContractStatusId' => Contract::INACTIVE]);
                // Alert notification for super admin
                $suspendSubscriptionRequestId = SuspendRequest::where('SubscriptionId', $this->subscriptionId)->where('Status', SuspendRequest::SUSPENDED)->first()->SuspendSubscriptionRequestId;
                AccountCancellationRequest::dispatch(SUSPEND_REQUEST, CancellationRequest::ADMIN_CLIENT_ID, auth('api')->user(), SUSPENDED_ALERT_ID, $suspendSubscriptionRequestId, '', Carbon::createFromFormat(DATE_FORMAT_DB, $this->endDate)->format(DATE_FORMAT_UI_US));
                DeleteSubscriptionConnector::dispatch(auth('api')->user()->userClientLink->ClientId);
                return SubscriptionLog::create($subscription);
            } else {
                $values['Status'] = SuspendRequest::SUSPEND_REQUESTED;
                SystemAlert::dispatch(auth('api')->user()->userClientLink->ClientId, auth('api')->user()->UserId, SuspendRequest::SUSPEND_REQUESTED, $this->startDate);
                getHelperFunctions()->logEmailSent('alertSourceType-insertSuspendRequestAccount', auth('api')->user()->userClientLink->ClientId, null);
                if($suspend->count()){
                    // Alert notification for super admin
                    $suspendRequestedId = $suspend->first()->SuspendSubscriptionRequestId;
                    AccountCancellationRequest::dispatch(SUSPEND_REQUEST, CancellationRequest::ADMIN_CLIENT_ID, auth('api')->user(), SUSPENDED_REQUESTED_ALERT_ID, $suspendRequestedId, Carbon::createFromFormat(DATE_FORMAT_DB, $this->startDate)->format(DATE_FORMAT_UI_US), '');
                    return SuspendRequest::where('SuspendSubscriptionRequestId', $suspendRequestedId)->update($values);
                }else{
                    $data = $suspend->create($values);
                    // Alert notification for super admin
                    $suspendRequestedId = SuspendRequest::where('SubscriptionId', $this->subscriptionId)->where('Status', SuspendRequest::SUSPEND_REQUESTED)->first()->SuspendSubscriptionRequestId;
                    AccountCancellationRequest::dispatch(SUSPEND_REQUEST, CancellationRequest::ADMIN_CLIENT_ID, auth('api')->user(), SUSPENDED_REQUESTED_ALERT_ID, $suspendRequestedId, Carbon::createFromFormat(DATE_FORMAT_DB, $this->startDate)->format(DATE_FORMAT_UI_US), '');
                    return $data;
                }
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * This used to get Restore condition check.
     * @return int
     */
    private function getRestoreCount(): int
    {
        try {
            return SuspendRequest::where(
                'SubscriptionId',
                $this->subscriptionId
            )->where('Status', SuspendRequest::SUSPEND_REACTIVATED)->count();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     *  Cancel Status create and update.
     *
     * @param bool $flag
     * @return bool
     */
    private function cancelAccountAction()
    {
        try {
            $values = [
                'ClientId' => $this->clientId,
                'ReasonsToLeave' => json_encode($this->details->Reason),
                'ReplacePlatform' => $this->details->ReplacePlatform,
                'ChancesOfReturn' => $this->details->ChancesOfReturn,
                'Feedback' => $this->details->Feedback,
                'AdminActionReason' => '',
                'Status' => CancellationRequest::REQUEST_PENDING,
            ];
            $pendingContractIds = Contract::where('ClientIdFrom', $this->clientId)
            ->whereIn('ContractStatusId', [Contract::PENDING])
            ->where('EndDate', '>=', Carbon::now()->toDateString())
            ->pluck('ContractId')->toArray();
            if(count($pendingContractIds)){
                Contract::whereIn('ContractId', $pendingContractIds)->update(['ContractStatusId' => Contract::INACTIVE]);
            }
            $data = CancellationRequest::create($values);
            SystemAlert::dispatch(auth('api')->user()->userClientLink->ClientId, auth('api')->user()->UserId, SuspendRequest::CANCEL_REQUESTED, $this->startDate);
            getHelperFunctions()->logEmailSent('alertSourceType-cancelAccountAction', auth('api')->user()->userClientLink->ClientId, null);
            AccountCancellationRequest::dispatch(CANCELLATION_REQUEST, CancellationRequest::ADMIN_CLIENT_ID, auth('api')->user(), CANCELLATION_REQUEST_ALERT_ID, $data->CancellationRequestId);
            $data->CreatedBy = auth('api')->user()->UserId;
            $data->UpdatedBy = auth('api')->user()->UserId;
            return CancellationRequestLogs::create($data->toArray());
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
    * This used to cancel account.
    * @return array|mixed
    */
    private function cancelAccount()
    {
        try {
            $this->user     = $this->checkUserRole();       // requested user role as subscriber check
            $this->response = $this->checkClientStatus();
            // Only subscriber role can cancel the account
            if ($this->user->role->RoleId != UserRole::SUPPORTSUBSCRIBER && $this->user->role->RoleId != UserRole::ENDUSERSUBSCRIBER && $this->user->role->RoleId != UserRole::MANUSUBSCRIBER && $this->user->role->RoleId != UserRole::SUPPLIERSUBSCRIBER) {
                $this->message = __('message.not_allowed_to_send_request', ['name' => 'cancel']);
                return (object) ['success' => false, 'message' => $this->message, 'status' => Response::HTTP_UNPROCESSABLE_ENTITY];
            }
            // Get active contracts
            $this->contractCount = (getContracts($this->clientId, [Contract::ACTIVE, Contract::CANCEL_REQUEST, Contract::ACCEPTED]) > 0) ?
                getContracts($this->clientId, [Contract::ACTIVE, Contract::CANCEL_REQUEST, Contract::ACCEPTED]) : $this->contractCount;
            // If active contracts exists
            if ($this->contractCount > 0) {
                return (object) [
                    'success' => true,
                    'message' => __('message.make_sure_statement', ['count' => $this->contractCount]),
                    'status'  => Response::HTTP_OK,
                    'data'    => ['isContractActive' => '1']
                ];
            }
            // Get pending contracts
            $pendingContracts = Contract::where('ClientIdFrom', $this->clientId)
                ->whereIn('ContractStatusId', [Contract::PENDING])
                ->where('EndDate', '>=', Carbon::now()->toDateString())
                ->pluck('ContractId')->toArray();
            // If pending contracts exists and mark forcefully pending contract deactivate is false
            if(count($pendingContracts) && !$this->markContractInactive) {
                return (object) [
                    'success' => true,
                    'message' => __('message.make_sure_statement', ['count' => count($pendingContracts)]),
                    'status'  => Response::HTTP_OK,
                    'data'    => ['isContractPending' => '1']
                ];
            }
            // Check If Client already generated a cancellation request
            $data = CancellationRequest::where('ClientId', $this->clientId)->where('Status', CancellationRequest::REQUEST_PENDING)->first();
            if(!empty($data)){
                return (object) [
                    'success' => false,
                    'message' => __('message.account_already_cancelled'),
                    'status' => Response::HTTP_UNPROCESSABLE_ENTITY
                ];
            }
            if ($this->cancelAccountAction()) {
                return (object) [
                    'success' => true,
                    'message' => __('message.request_generated', ["name" => "Cancellation"]),
                    'status'  => Response::HTTP_OK,
                    'data'    => ''
                ];
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }
}
