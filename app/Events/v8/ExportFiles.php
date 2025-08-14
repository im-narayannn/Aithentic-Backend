<?php

namespace App\Events\v8;

use App\Console\Commands\DownloadTechnologyTemplate;
use App\Console\Commands\DownloadZipItReports;
use App\Console\Commands\RequestExportModuleCommand;
use App\Models\Alerts\Alert;
use App\Models\OCS\TagClientLink;
use App\Services\v8\Contract;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class ExportFiles implements ShouldBroadcast { //NOSONAR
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
        if (!$this->type || $this->type === SUBSCRIPTION_CONNECTOR) {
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
    /**
     * @SuppressWarnings("php:S134")
     */
    // FIXME: This method is too complex, consider refactoring it. PHP:S134 Sonar issue means "Control flow statements 'if', 'switch', 'for', 'while', 'do' should not be nested too deeply."
    // Use Open Closed Principle and Factory Method Pattern to refactor this method.
    public function broadcastWith() //NOSONAR
    {
        try {
            $isTechnologyModule = $this->moduleName == TECHNOLOGY || $this->type == TECHNOLOGY;
            $isCreateOrUpdate = $this->type === CREATE || $this->type === UPDATE || $this->type === UPDATE_LOCATION;
            $isExportModule = $this->type == EXPORT_MODULE;
            if (!$this->type) {
                if($this->moduleName == ZIP_IT_REPORTS) {
                    $this->url = (new DownloadZipItReports($this->moduleName, $this->request, $this->user))->handle();
                } elseif ($this->moduleName == TECHNOLOGY_TEMPLATE) {
                    $this->url = (new DownloadTechnologyTemplate($this->moduleName, $this->request, $this->user))->handle();
                } else {
                    $this->url = (new RequestExportModuleCommand($this->moduleName, $this->request, $this->user))->handle();
                }
                return ['url' => $this->url, 'moduleName' => $this->moduleName . '.' . $this->request->ExportType, 'statusCode' => Response::HTTP_OK];
            } elseif ($this->type === 'Updates') {
                $this->request->user = $this->user;
                $contractAction = (new Contract)->getAction($this->request, 'contractStatusUpdates');
                return ['count' => $contractAction, 'moduleName' => $this->moduleName, 'statusCode' => Response::HTTP_OK, 'contractDetails' => $this->objectDetails];
            } elseif ($this->moduleName === TEAM_MEMBER_DETAILS_SOCKET || $this->moduleName === ASSIGNED_USERS) {
                if ($this->type === CREATE || $this->type === UPDATE) {
                    return ['count' => 0, 'moduleName' => $this->moduleName, 'statusCode' => Response::HTTP_OK, 'memberDetails' => $this->objectDetails];
                } elseif ($this->type === BULK || $this->type === ACTIVATE || $this->type === DELETE) {
                    return ['count' => 0, 'moduleName' => $this->moduleName, 'statusCode' => Response::HTTP_OK, 'memberDetails' => []];
                }
            } elseif ($this->moduleName == CONTRACT_ALERT) {
                return ['moduleName' => $this->moduleName, 'statusCode' => Response::HTTP_OK, 'alertDetails' => $this->objectDetails];
            } elseif ($this->moduleName === TECHNOLOGY_ALERT) {
                if ($isCreateOrUpdate) {
                    return ['moduleName' => $this->moduleName , 'statusCode' => Response::HTTP_OK, 'technologyDetails' => $this->objectDetails];
                }
            } elseif (
                    $this->moduleName === MESSAGE ||
                    $this->moduleName == Alert::SUBSCRIPTION_CONNECTOR_ENCRYPTION
                ) {
                    return ['moduleName' => $this->moduleName, 'statusCode' => Response::HTTP_OK, 'messageDetails' => $this->objectDetails];
            } elseif ($this->moduleName === MESSAGE_ALERT) {
                return ['moduleName' => $this->moduleName, 'statusCode' => Response::HTTP_OK, 'messageDetails' => $this->objectDetails];
            } elseif ($this->moduleName === SUBSCRIPTION_ALERT) {
                return ['moduleName' => $this->moduleName, 'statusCode' => Response::HTTP_OK, 'subscriptionDetails' => $this->objectDetails];
            } elseif ($this->moduleName === PARTNER_LISTING) {
                return ['moduleName' => $this->moduleName, 'statusCode' => Response::HTTP_OK, 'PartnerId' => $this->objectDetails];
            } elseif ($this->moduleName === TECHNOLOGY_LISTING) {
                return ['moduleName' => $this->moduleName, 'statusCode' => Response::HTTP_OK, 'ItemTechId' => $this->objectDetails];
            } elseif ($this->moduleName === CANCELLATION_REQUEST || $this->moduleName === SUSPEND_REQUEST) {
                return ['moduleName' => $this->moduleName, 'statusCode' => Response::HTTP_OK, 'alertDetails' => $this->objectDetails];
            } elseif ($this->moduleName === THREED_SECURE_URL) {
                return ['moduleName' => $this->moduleName, 'statusCode' => Response::HTTP_OK, 'paymentDetails' => $this->request];
            } elseif ($this->moduleName === PAYMENT_SUCCESS) {
                return ['moduleName' => $this->moduleName, 'statusCode' => Response::HTTP_OK, 'paymentMessage' => $this->request];
            } elseif ($this->moduleName === PAYMENT_FAILED) {
                return ['moduleName' => $this->moduleName, 'statusCode' => Response::HTTP_INTERNAL_SERVER_ERROR, 'paymentMessage' => $this->request];
            } elseif ($this->moduleName === PRODUCT_LISTING) {
                return ['count' => 0, 'moduleName' => $this->moduleName, 'statusCode' => Response::HTTP_OK, 'productDetails' => []];
            } elseif ($this->moduleName === SETUP_FAILED) {
                return ['moduleName' => $this->moduleName, 'statusCode' => Response::HTTP_OK, 'paymentMessage' => $this->request.' But you can continue using it till trial ends or if you have $0 plan.'];
            } elseif ($this->moduleName == DEPARTMENT_LISTING) {
                return ['moduleName' => $this->moduleName, 'statusCode' => Response::HTTP_OK, 'departmentDetails' => $this->objectDetails];
            } elseif ($this->moduleName == TECH_ADDED) {
                return ['moduleName' => $this->moduleName, 'statusCode' => Response::HTTP_OK, 'technologyDetails' => $this->objectDetails];
            } elseif(
                $this->moduleName == TagClientLink::ALERT_SOURCE_TYPE_FOR_DOWNLOADED ||
                $this->moduleName == TagClientLink::ALERT_SOURCE_TYPE_FOR_INSTALLED
            ){
                return ['moduleName' => $this->moduleName, 'statusCode' => Response::HTTP_OK, 'alertDetails' => $this->objectDetails];
            } elseif($this->moduleName == Alert::CONNECTOR){
                return ['moduleName' => $this->moduleName, 'statusCode' => Response::HTTP_OK, 'alertDetails' => $this->objectDetails];
            } elseif($this->moduleName == SUBSCRIPTION_CONNECTOR) {
                return ['moduleName' => $this->moduleName, 'statusCode' => Response::HTTP_OK, 'subscriptionDetails' => $this->objectDetails];
            } elseif ($isTechnologyModule || $isExportModule) {
                return ['url' => $this->objectDetails, 'moduleName' => $this->moduleName . '.' . $this->request->ExportType, 'statusCode' => Response::HTTP_OK];
            } else {
                return [];
            }
        } catch (\Exception $e) {
            Log::info($e->getMessage());
            return ['url' => null, 'moduleName' => $this->moduleName . '.' . $this->request->ExportType, 'statusCode' => Response::HTTP_INTERNAL_SERVER_ERROR];
        }
    }
}
