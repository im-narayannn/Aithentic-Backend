<?php

namespace App\Http\Controllers\api\v8;

use App\Http\Controllers\Controller;
use App\Models\Transaction\Plan;
use App\Models\Transaction\Subscription;
use Illuminate\Http\Request;
use App\Http\Requests\{
    PlanRequest
};
use App\Services\v8\{
    Payment as PaymentService,
};
use Symfony\Component\HttpFoundation\Response;

class PaymentController extends Controller
{
    /**
     * @var PaymentService
     */
    protected $payment;

    public function __construct()
    {
        $this->payment = new PaymentService();
    }

    public function plan(PlanRequest $req)
    {
        try {
            $res = $this->payment->createSubscription($req);
            $data = '';
            if (empty($res)) {
                $status = Response::HTTP_UNPROCESSABLE_ENTITY;
                $message = trans('message.subscription_payment_failed');
            } else {
                $status = Response::HTTP_OK;
                $message = trans('message.subscription_successfull');
                updateUserRedis(auth('api')->user()->UserId);
            }
            return response()->json([
                'status' => $status,
                'message' => $message,
                'data' => $data
            ], $status);
        } catch (\Exception $e) {
            return $this->apiException($e, '', $e->getCode());
        }
    }

    public function planDetails()
    {
        try {
            $res = $this->payment->getPlanDetails();
            if (empty($res)) {
                $status = Response::HTTP_NOT_FOUND;
                $message = trans('Plan Not Found');
            } else {
                $status = Response::HTTP_OK;
                $message = trans('Plan Details Fetched Successfully');
            }
            return response()->json([
                'status' => $status,
                'message' => $message,
                'data' => $res
            ], $status);
        } catch (\Exception $e) {
            return $this->apiException($e, '', $e->getCode());
        }
    }

    public function limitExceedEmail(Request $request)
    {
        try {
            $res = $this->payment->limitExceedEmail($request);
            return $res;
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }
    public function upgradeOrDowngrade(Request $req)
    {
        try {
            $res = $this->payment->upgradeOrDowngrade($req);
            return response()->json([
                'status' => $res['status'],
                'message' => $res['message'],
                'data' => $res['data']
            ], $res['status']);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    public function cancelSubscription(Request $req)
    {
        try {
            $res = $this->payment->cancelSubscription($req);
            if (!$res) {
                $message = trans('message.no_subs_found');
            } else {
                $message = trans('message.subs_canceled');
            }
            return response()->json([
                'status' => Response::HTTP_OK,
                'message' => $message,
            ], Response::HTTP_OK);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    public function assetRange(Request $req)
    {
        try {
            $data = '';
            $res = $this->payment->getAssetRange($req);
            if ($res) {
                $message = trans('message.asset_range_succes');
                $data = $res;
                $status = Response::HTTP_OK;
            } else {
                $status = Response::HTTP_NOT_FOUND;
                $message = trans('message.something_went_wrong_please_try_again');
            }
            return response()->json([
                'status' => $status,
                'message' => $message,
                'data' => $data
            ], Response::HTTP_OK);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    public function updateBillingAddress(Request $req)
    {
        try {
            $res = $this->payment->updateBillingAddress($req);
            if ($res) {
                $message = __('message.billing_address_updated');
            } else {
                $message = trans('message.no_subs_found');
            }
            return response()->json([
                'status' => Response::HTTP_OK,
                'message' => $message
            ], Response::HTTP_OK);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    public function getBillingInfo(Request $req)
    {
        try {
            $res = $this->payment->billingInfo($req);
            $data = $res;
            if (empty($res)) {
                $message = trans('message.no_subs_found');
            } else {
                $message = trans('message.billing_info_success');
            }
            return response()->json([
                'data' => $data,
                'status' => Response::HTTP_OK,
                'message' => $message
            ], Response::HTTP_OK);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    public function getInvoiceHistory(Request $req)
    {
        try {
            $res = $this->payment->invoiceHistory($req);
            if (empty($res)) {
                $status = Response::HTTP_OK;
                $message = trans('message.no_data_found');
            } else {
                $status = Response::HTTP_OK;
                $message = trans('message.invoice_history_success');
            }
            return response()->json([
                'data' => $res,
                'status' => $status,
                'message' => $message
            ], $status);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    public function getInvoice(Request $req)
    {
        try {
            $res = $this->payment->getInvoice($req);
            $data = $res;
            if (empty($res)) {
                $status = Response::HTTP_OK;
                $message = trans('message.no_data_found');
            } else {
                $status = Response::HTTP_OK;
                $message = trans('message.invoice_history_success');
            }
            return response()->json([
                'data' => $data,
                'status' => $status,
                'message' => $message
            ], $status);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    public function downloadInvoice(Request $req)
    {
        try {
            $this->payment->downloadInvoice($req);
            return response()->download(storage_path('app/public/Invoices/' . 'Invoice_' . $req->InvoiceNumber), 'Invoice_' . $req->InvoiceNumber, ['Content-Type' => 'application/pdf']);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    public function getCards()
    {
        try {
            $res = $this->payment->getCards();
            if (empty($res)) {
                $message = trans('message.no_card_exists');
            } else {
                $message = trans('message.cards_list');
            }
            return response()->json([
                'data' => $res,
                'status' => Response::HTTP_OK,
                'message' => $message
            ], Response::HTTP_OK);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    public function updatePaymentCard(Request $req)
    {
        try {
            $res = $this->payment->updatePaymentCard($req);
            return response()->json([
                'data' => $res,
                'status' => Response::HTTP_OK,
                'message' => __('message.card_updated')
            ], Response::HTTP_OK);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    public function addCard(Request $req)
    {
        try {
            $res = $this->payment->addCard($req);
            if (!$res) {
                $status = Response::HTTP_BAD_REQUEST;
                $message = __('message.something_went_wrong_please_try_again');
            } else {
                $status = Response::HTTP_OK;
                $message = $req->PaymentType == BANK ? __('message.bank_added') : __('message.card_added');
            }
            return response()->json([
                'data' => $res,
                'status' => $status,
                'message' => $message
            ], $status);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    public function updateCard(Request $req, $id)
    {
        try {
            $res = $this->payment->updateCard($id);
            if (!$res) {
                $status = Response::HTTP_BAD_REQUEST;
                $message = __('message.something_went_wrong_please_try_again');
            } else {
                $status = Response::HTTP_OK;
                $message = __('message.updated_successfully',['name' => 'Payment Method']);
            }
            return response()->json([
                'data' => $res,
                'status' => $status,
                'message' => $message
            ], $status);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    // remove card from stripe customer
    public function removeCard(Request $req, $id)
    {
        try {
            $res = $this->payment->removeCard($req, $id);
            if (!$res) {
                $status = Response::HTTP_BAD_REQUEST;
                $message = trans('message.something_went_wrong_please_try_again');
            } else {
                $status = Response::HTTP_OK;
                $message = trans('message.removed_successfully', $res->object == BANK_ACCOUNT ? ['name' => 'Bank'] : ['name' => 'Card']);
            }
            return response()->json([
                'data' => $res,
                'status' => $status,
                'message' => $message
            ], $status);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    public function getBasicAssets(Request $req)
    {
        try {
                $res = Plan::with('planSlot')->where('ClientRoleId', $req->RoleId)
                            ->where('PlanTypeId', Plan::SLOTTED)
                            ->where('PlanStatus', ACTIVE)
                            ->selectRaw('PlanId, PlanName, MaxAssets, MonthPrice, YearPrice, Content')
                            ->orderBy('DisplayOrder', ORDER_BY_ASC)
                            ->get();
            if (count($res)) {
                $message = trans('message.fetched_successfully', ['name' => 'Assets']);
            } else {
                $message = trans('message.not_found', ['name' => 'Assets']);
            }
            return response()->json([
                'data' => $res,
                'message' => $message
            ], Response::HTTP_OK);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * get notification for subscription
     */
    public function getSubscriptionNotification(Request $req)
    {
        try {
            $res = $this->payment->getSubscriptionNotification();
            if (!$res) {
                $message = trans('message.you_are_on_free_plan');
            } else {
                $res = date("Y-m-d", strtotime($res->NextBillingDate));
                $message = trans('message.subscription_notification_fetched', ["date" => $res]);
            }
            return response()->json([
                'data' => $res,
                'status' => Response::HTTP_OK,
                'message' => $message
            ], Response::HTTP_OK);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    //get tech, team member, partner, technology count
    public function getCancelCount(Request $req)
    {
        try {
            $res = $this->payment->getCancelCount($req);
            $data = $res;
            if (empty($res)) {
                $message = trans('message.not_found');
            } else {
                $message = trans('message.count_success');
            }
            return response()->json([
                'data' => $data,
                'status' => Response::HTTP_OK,
                'message' => $message
            ], Response::HTTP_OK);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * Webhook events to update stripe table
     */
    public function updateSubscription(Request $req)
    {
        try {
            $this->payment->updateSubscriptionDatabase($req);
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * fetch invoice yet to be paid
     */
    public function fetchInvoice(Request $req) {
        try {
            $invoice = $this->payment->fetchInvoice();
            return response()->json([
                'data' => $invoice,
                'status' => Response::HTTP_OK,
                'message' => 'Invoice fetched successfully'
            ], Response::HTTP_OK);
        } catch(\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * pay a pending invoice
     */
    public function payInvoice(Request $req, $id) {
        try {
            $invoice = $this->payment->payInvoice($req);
            if($invoice->status === Subscription::INVOICE_PAID) {
                $message = __('message.invoice_paid');
                $status = Response::HTTP_OK;
            } else {
                $message = __('message.invoice_payment_failed');
                $status = Response::HTTP_UNPROCESSABLE_ENTITY;
            }
            return response()->json([
                'data' => $invoice,
                'status' => $status,
                'message' => $message
            ], $status);
        } catch(\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * pay a pending invoice
     */
    public function createInvoice(Request $req) {
        try {
            $invoice = $this->payment->createInvoice($req);
            if($invoice) {
                if($invoice->status === Subscription::INVOICE_OPEN) {
                    $message = __('message.invoice_created');
                    $status = Response::HTTP_OK;
                } else {
                    $message = __('message.invoice_creation_failed');
                    $status = Response::HTTP_UNPROCESSABLE_ENTITY;
                }
            } else {
                $status = Response::HTTP_OK;
                $message = __('message.no_invoice');
            }
            return response()->json([
                'data' => $invoice,
                'status' => $status,
                'message' => $message
            ], $status);
        } catch(\Exception $e) {
            return $this->apiException($e, '', $e->getCode());
        }
    }
}
