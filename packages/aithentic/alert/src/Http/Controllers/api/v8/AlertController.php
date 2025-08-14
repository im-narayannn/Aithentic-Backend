<?php

namespace Aithentic\Alert\Http\Controllers\api\v8;

use Aithentic\Alert\Services\v8\Alert as AlertService;
use App\Http\Controllers\Controller;
use App\Http\Requests\AlertSettingRequest;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AlertController extends Controller
{
    /**
     * @var object
     */
    protected $user;

    /**
     * @var string
     */
    protected $message = '';

    /**
     * @var int
     */
    protected $status = Response::HTTP_OK;

    /**
     * @var array
     */
    protected $response = [];

    /**
     * @var string
     */
    protected $startExecutionTime;

    /**
     * @var \packages\aithentic\alert\src\Services\v8\Alert.php
     */
    protected $alertService;

    /**
     * constructor for alert
     */
    public function __construct()
    {
        $this->alertService = new AlertService;
        $this->startExecutionTime = microtime(true);
    }

    public function getAlertDaysAccType(Request $req)
    {
        try {
            $this->user = auth('api')->user();

            if (!$this->user) {
                $this->status = Response::HTTP_NOT_FOUND;
                $this->message = trans('message.user_not_found');
            }

            $this->response = $this->alertService->getAlertDaysAccType($req);

            if ($this->response) {
                $this->status = Response::HTTP_OK;
                $this->message = __('message.alert_success');
            } else {
                $this->status = Response::HTTP_INTERNAL_SERVER_ERROR;
                $this->message = __('message.something_went_wrong_please_try_again');
            }

            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->calculateTime()
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * get alerts
     */
    public function getAlerts(Request $req)
    {
        try {
            $this->response = $this->alertService->getAlerts($req);
            $this->message = __('message.fetched_successfully', ['name' => 'Alerts']);

            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->calculateTime()
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * update client alert settings
     */
    public function updateAlertSettings(AlertSettingRequest $req)
    {
        try {
            $this->response = $this->alertService->updateAlertSettings($req);

            if ($this->response) {
                $this->message = __('message.updated_successfully', ['name' => 'Alerts setting']);
            } else {
                $this->message = __('message.something_went_wrong_please_try_again');
                $this->status = Response::HTTP_INTERNAL_SERVER_ERROR;
            }

            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->calculateTime()
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * check unread msg to highlight message tab
     */
    public function checkUnreadMessage()
    {
        try {
            $this->response = $this->alertService->checkUnreadMessage();

            if ($this->response) {
                $this->message = __('message.fetched_successfully', ['name' => 'Unread message']);
            } else {
                $this->message = __('message.something_went_wrong_please_try_again');
            }

            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->calculateTime()
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * read alert notification
     */
    public function readNotification(Request $req, $type, $all, $notificationId = null)
    {
        try {
            $this->response = $this->alertService->readNotification(
                $type,
                $all,
                $notificationId
            );

            $this->message = __('message.read_successfully', ['name' => 'Notification']);

            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->calculateTime()
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * get alert setting
     */
    public function getAlertSetting(Request $req)
    {
        try {
            $this->response = $this->alertService->getAlertSetting($req);
            $this->message = __('message.fetched_successfully', ['name' => 'Alert setting']);

            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->calculateTime()
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * unread notification
     * to highlight bell icon
     */
    public function unreadNotification(Request $req)
    {
        try {
            $this->response['NavbarNotification'] = $this->alertService->unreadNotification($req);
            $this->response['SidebarMessage'] = $this->alertService->checkUnreadMessage();
            $this->message = __('message.fetched_successfully', ['name' => 'Alerts']);

            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->calculateTime()
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * used to generate alerts during the create/delete subscription connector.
     */
    public function connectors(Request $request)
    {
        try {
            $this->response = $this->alertService->connectors($request);

            return $this->sendResponse(
                __('message.created_successfully', ['name' => 'alerts']),
                $this->status,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->calculateTime()
                )
            );
        } catch (\Exception $e) {
            dd($e->getMessage());
            $this->apiException($e);
        }
    }
}
