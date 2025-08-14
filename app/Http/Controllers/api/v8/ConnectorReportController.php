<?php

namespace App\Http\Controllers\api\v8;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Services\v8\ConnectorReport;
use Symfony\Component\HttpFoundation\Response;
use App\Repository\Connectors\MicrosoftRepository;
use Illuminate\Support\Facades\Auth;
use App\Services\Traits\v8\ConnectorReportTrait;
use App\Services\v8\Connectors\TaniumService;
use App\Repository\Connectors\TaniumRepository;
use App\Http\Requests\MicrosoftConnectorRequest;
use App\Jobs\v8\Exports\ExportFilesJob;

class ConnectorReportController extends Controller {

    use ConnectorReportTrait;

    /**
     * @var object
     */
    protected $startExecutionTime;

    /**
     * @var object
     */
    protected $endExecutionTime;

    /**
     * @var array
     */
    protected $response = [];

    /**
     * @var string
     */
    protected $message = '';

    /**
     * @var array $items
     */
    protected $items;

    /**
     * @var string
     */
    protected $user;

    /**
     * @var string
     */
    protected $status;

    /**
     * @var \App\Services\v8\ConnectorReport
     */
    protected $connectorReport;

    /**
     * @var app\Repository\Connectors\MicrosoftRepository;
     */
    protected $microsoftRepository;

    /**
     * @var string|int Microsoft 365 brand product identifier
     */
    private $m365BrandProductId;

    /**
     * @var string|int Client identifier from authenticated user
     */
    private $clientId;

    /**
     * @var bool Flag indicating whether encryption is enabled for the client
     */
    private $checkEncryptionStatus;

    /**
     * @var array Default response when encryption is enabled
     */
    private $encryptedResponse = ["Encrypted" => true];

    /**
     * @var \App\Services\v8\Connectors\TaniumService
     */
    private $taniumService;

    /**
     * @var \App\Repository\Connectors\TaniumRepository
     */
    private $taniumRepository;

    /**
     * Constructor to initialize controller properties and dependencies
     *
     * Sets up execution timing, initializes service dependencies, and determines
     * encryption status for the current client and Microsoft 365 product.
     */
    public function __construct() {
        // Start tracking execution time for performance monitoring
        $this->startExecutionTime = microtime(true);

        // Set default HTTP status code
        $this->status = Response::HTTP_OK;

        // Initialize service dependencies
        $this->connectorReport = new ConnectorReport;
        $this->microsoftRepository = new MicrosoftRepository;

        // Get Microsoft 365 brand product identifier from repository
        $this->m365BrandProductId = $this->microsoftRepository->getM365BrandProductId();

        // Get the authenticated user
        $user = Auth::user();

        // Get client ID from the authenticated user's client link
        $this->clientId = $user?->userClientLink?->ClientId;

        // Determine if encryption is enabled for this client and product combination
        $this->checkEncryptionStatus = $this->isConnectorDataEncryptionEnabled($this->clientId, $this->m365BrandProductId);
        $this->taniumRepository = new TaniumRepository;
        $this->taniumService = new TaniumService($this->taniumRepository);
    }

    /**
     * Retrieve and return the subscription connectors brand report.
     *
     * @param \App\Http\Requests\MicrosoftConnectorRequest $req The HTTP request object.
     * @return \Illuminate\Http\JsonResponse The JSON response containing the user report.
     */
    public function brandReport(MicrosoftConnectorRequest $req)
    {
        try {
            $this->response = $this->checkEncryptionStatus
                ? $this->encryptedResponse
                : $this->connectorReport->getAction('brandReport', $req);
            $this->endExecutionTime = $this->calculateTime(); // response execution time
            $this->message = __('message.fetched_successfully', ['name' => 'Report']);
            return $this->sendResponse(
                $this->message,
                Response::HTTP_OK,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->endExecutionTime
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * Retrieve and return the subscription connectors product report.
     *
     * @param \App\Http\Requests\MicrosoftConnectorRequest $req The HTTP request object.
     * @return \Illuminate\Http\JsonResponse The JSON response containing the user report.
     */
    public function productReport(MicrosoftConnectorRequest $req) {
        try {
            if ($req->has('Export') && $req->Export) {
                $user = auth('api')->user();
                $clientId = $user->userClientLink->ClientId;
                $req->merge([
                    'ClientId' => $clientId,
                    'UserId' => $user->UserId,
                ]);
                ExportFilesJob::dispatch(
                    SUBSCRIPTION_OVERVIEW,
                    (object) $req->all(),
                    $user
                );
                $this->message = __('message.file_being_prepared');
            } else {
                $this->response = $this->checkEncryptionStatus
                    ? $this->encryptedResponse
                    : $this->connectorReport->getAction('productReport', $req);
                $this->response = array_merge(
                    ['report' => $this->response],
                    ['nonCreatedProducts' => $this->connectorReport->getAction(
                        'getNotCreatedM365Products',
                        $req
                    )]
                );
                $this->message = __('message.fetched_successfully', ['name' => 'Report']);
            }
            $this->endExecutionTime = $this->calculateTime(); // response execution time
            return $this->sendResponse(
                $this->message,
                Response::HTTP_OK,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->endExecutionTime
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * Retrieve and return the subscription connectors user report.
     *
     * @param \App\Http\Requests\MicrosoftConnectorRequest $req The HTTP request object.
     * @return \Illuminate\Http\JsonResponse The JSON response containing the user report.
     */
    public function userReport(MicrosoftConnectorRequest $req) {
        try {
            if ($req->has('Export') && $req->Export) {
                $user = auth('api')->user();
                $clientId = $user->userClientLink->ClientId;
                $req->merge([
                    'ClientId' => $clientId,
                    'UserId' => $user->UserId,
                ]);
                ExportFilesJob::dispatch(
                    USER_OVERVIEW,
                    (object) $req->all(),
                    $user
                );
                $this->message = __('message.file_being_prepared');
            } else {
                $this->response = $this->checkEncryptionStatus
                    ? $this->encryptedResponse
                    : $this->connectorReport->getAction('userReport', $req);
                $this->endExecutionTime = $this->calculateTime(); // response execution time
                $this->message = __('message.fetched_successfully', ['name' => 'Report']);
            }
            return $this->sendResponse(
                $this->message,
                Response::HTTP_OK,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->endExecutionTime
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * Retrieve and return the subscription connectors product info.
     *
     * @param \App\Http\Requests\MicrosoftConnectorRequest $req The HTTP request object.
     * @return \Illuminate\Http\JsonResponse The JSON response containing the user report.
     */
    public function getSubscriptionProductInfo(MicrosoftConnectorRequest $req) {
        try {
            $this->response = $this->checkEncryptionStatus
            ? $this->encryptedResponse
            : $this->connectorReport->getAction('getSubscriptionProductInfo', $req);
            $this->endExecutionTime = $this->calculateTime(); // response execution time
            $this->message = __('message.fetched_successfully', ['name' => 'Report']);
            return $this->sendResponse(
                $this->message,
                Response::HTTP_OK,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->endExecutionTime
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * Retrieve and return the subscription connectors users info.
     *
     * @param \App\Http\Requests\MicrosoftConnectorRequest $req The HTTP request object.
     * @return \Illuminate\Http\JsonResponse The JSON response containing the user report.
     */
    public function getSubscriptionUserInfo(MicrosoftConnectorRequest $req) {
        try {
            $this->response = $this->checkEncryptionStatus
            ? $this->encryptedResponse
            : $this->connectorReport->getAction('getSubscriptionUserInfo', $req);
            $this->endExecutionTime = $this->calculateTime(); // response execution time
            $this->message = __('message.fetched_successfully', ['name' => 'Report']);
            return $this->sendResponse(
                $this->message,
                Response::HTTP_OK,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->endExecutionTime
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    public function getAssetList(Request $req) {
        try {
            $this->response = $this->connectorReport->getAction('getAssetList', $req);
            $this->endExecutionTime = $this->calculateTime(); // response execution time
            $this->message = __('message.fetched_successfully', ['name' => 'Assets List']);
            return $this->sendResponse(
                $this->message,
                Response::HTTP_OK,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->endExecutionTime
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    public function getTaniumReport(Request $req) {
        try {
            $this->response = $this->taniumService->getTaniumReport($req);
            $this->endExecutionTime = $this->calculateTime(); // response execution time
            $this->message = __('message.fetched_successfully', ['name' => 'Assets List']);
            return $this->sendResponse(
                $this->message,
                Response::HTTP_OK,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->endExecutionTime
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    public function getConnectorTabCounts(Request $req)
    {
        $req->validate([
            'connectorName' => 'required|string',
        ]);
        try {
            $this->response = $this->connectorReport->getConnectorTabCounts($req);
            $this->endExecutionTime = $this->calculateTime(); // response execution time
            $this->message = __('message.fetched_successfully', ['name' => 'Connector count with detail']);
            return $this->sendResponse(
                $this->message,
                Response::HTTP_OK,
                $this->response,
                $this->executionTime(
                    $this->startExecutionTime,
                    $this->endExecutionTime
                )
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }
}
