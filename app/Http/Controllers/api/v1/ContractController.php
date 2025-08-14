<?php

namespace App\Http\Controllers\api\v1;

use App\Http\Requests\ContractActionRequest;
use App\Http\Requests\ContractCompanyUserRequest;
use App\Services\v1\Contract;
use App\Http\Controllers\Controller;
use App\Http\Requests\ContractRequest;
use App\Http\Requests\GenerateContractRequest;
use App\Http\Requests\UpdateContractStatus;
use App\Models\Clients\ClientRole;
use App\Models\Contract\Contract as Contracts;
use App\Models\Partner\Partner;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ContractController extends Controller
{
    /**
     * @var object
     */
    protected $user;

    /**
     * @var string
     */
    protected $message='';

    /**
     * @var string
     */
    protected $clientId;

    /**
     * @var array
     */
    protected $response = [];

    /**
     * @var int
     */
    protected $status =  Response::HTTP_OK;

    /**
     * @var string
     */
    protected $startExecutionTime;

    /**
     * @var string
     */
    protected $companyId;

    /**
     * construct execution time.
     */
    public function __construct()
    {
        $this->startExecutionTime = microtime(true);
    }
    /**
     * get contract type data
     */
    public function getContractType()
    {
        try {
            $this->user = auth('api')->user();
            $this->clientId = $this->user->userClientLink->ClientId;
            $this->response = Contract::getContractType($this->clientId);
            $this->message = (count($this->response) > 0) ?
                __('message.fetched_successfully', ['name' => 'Contract Type']) :
                __('message.not_found', ['name' => 'Contract Type']);

            return  $this->sendResponse(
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
     * withdraw cancellation request
     */
    public function withdrawCancellationRequest(Request $req)
    {
        try {
            $this->response = Contract::withdrawCancellationRequest($req);
            $this->status = ($this->response) ? $this->status : Response::HTTP_UNPROCESSABLE_ENTITY;
            $this->message = ($this->response) ?
                __('message.updated_successfully', ['name' => 'Status']) :
                __('message.not_found', ['name' => 'Contract Type']);

            return  $this->sendResponse(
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
     * accept cancellation request
     */
    public function acceptCancellationRequest(Request $req)
    {
        try {
            $this->response = Contract::acceptCancellationRequest($req);
            $this->status = ($this->response) ? $this->status : Response::HTTP_UNPROCESSABLE_ENTITY;
            $this->message = ($this->response) ?
                __('message.updated_successfully', ['name' => 'Status']) :
                __('message.not_found', ['name' => 'Contract Type']);

            return  $this->sendResponse(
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
     * cancel pending contract
     */
    public function cancelPendingContract(Request $req, Contract $contract)
    {
        try {
            $this->response = $contract->getAction($req, 'cancelPendingContract');
            $this->status = ($this->response) ? $this->status : Response::HTTP_UNPROCESSABLE_ENTITY;
            $this->message = ($this->response) ?
                __('message.updated_successfully', ['name' => 'Status']) :
                __('message.not_found', ['name' => 'Contract Type']);

            return  $this->sendResponse(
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
     * get contract with data
     */
    public function getContractWith(Request $req)
    {
        try {
            $this->user = auth('api')->user();
            $this->clientId = $this->user->userClientLink->ClientId;
            $this->response = Contract::getContractWith($this->clientId, $req->ClientRoleIdTo);
            $this->message = (count($this->response) > 0) ?
                __('message.fetched_successfully', ['name' => 'Contract With']) :
                __('message.not_found', ['name' => 'Contract With']);

            return  $this->sendResponse(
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
     * get contract brands data
     */
    public function getBrands(Request $req)
    {
        try {
            $this->user = auth('api')->user();
            $this->clientId = $this->user->userClientLink->ClientId;
            $this->response = Contract::getBrands($this->clientId, $req);
            $this->message = (count($this->response) > 0)  ? __('message.fetched_successfully', ['name' => 'Brands']) :
                 __('message.not_found', ['name' => 'Brands']);
            return  $this->sendResponse(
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
     * get contract brands data
     */
    public function getBrandById(Request $req)
    {
        try {
            $this->response = Contract::getBrandById($req);
            $this->message = (count($this->response) > 0) ? __('message.fetched_successfully', ['name' => 'Brands']) :
            __('message.not_found', ['name' => 'Brands']);
            #$this->status = (count($this->response) > 0) ? $this->status : Response::HTTP_NOT_FOUND;

            return  $this->sendResponse(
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
     * get locations data
     */
    public function getLocations(Request $req)
    {
        try {
            $this->user = auth('api')->user();
            $this->clientId = $this->user->userClientLink->ClientId;
            $this->response = Contract::getLocations($this->clientId, $req->CompanyId);
            $this->message = (count($this->response) > 0) ?
                 __('message.fetched_successfully', ['name' => 'Locations']) :
                __('message.not_found', ['name' => 'Location']);
            #$this->status = (count($this->response) > 0) ? $this->status : Response::HTTP_NOT_FOUND;

            return  $this->sendResponse(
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
     * get technologies data
     */
    public function getTechnologies(Request $req)
    {
        try {
            $this->user = auth('api')->user();
            $this->clientId = $this->user->userClientLink->ClientId;
            $this->response = Contract::getTechnologies($req, $this->clientId);
            $this->message = (count($this->response) > 0) ?
                 __('message.fetched_successfully', ['name' => 'Technologies']) :
                 __('message.not_found', ['name' => 'Technology']);
            #$this->status = (count($this->response) > 0) ? $this->status : Response::HTTP_NOT_FOUND;

            return  $this->sendResponse(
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
     * fetch data for tech list page where user can unselect technologies
     */
    public function getTechList(Request $req)
    {
        try {
            $this->user = auth('api')->user();
            $this->clientId = $this->user->userClientLink->ClientId;
            $this->response = Contract::getTechList($req, $this->clientId);
            $this->message = (count($this->response) > 0) ?
                 __('message.fetched_successfully', ['name' => 'Technologies']) :
                 __('message.not_found', ['name' => 'Technology']);

            #$this->status = (count($this->response) > 0) ? $this->status : Response::HTTP_NOT_FOUND;
            return  $this->sendResponse(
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
     * get permissions data
     */
    public function getPermissions()
    {
        try {
            $this->response = Contract::getPermissions();
            $this->message = (count($this->response) > 0) ?
                 __('message.fetched_successfully', ['name' => 'Permission']) :
                 __('message.not_found', ['name' => 'Permission']);
            #$this->status = (count($this->response) > 0) ? $this->status : Response::HTTP_NOT_FOUND;
            return  $this->sendResponse(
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
     * get contacts data
     */
    public function getContacts(Request $req)
    {
        try {
            $this->user = auth('api')->user();
            $this->clientId = $this->user->userClientLink->ClientId;
            $this->response = Contract::getContacts($req, $this->clientId);
            $this->message =(count($this->response) > 0) ?
                 __('message.fetched_successfully', ['name' => 'Contacts']) :
                 __('message.not_found', ['name' => 'Contact']);
            #$this->status = (count($this->response) > 0) ? $this->status : Response::HTTP_NOT_FOUND;
            return  $this->sendResponse(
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
     * get partner details
     */
    public function getPartnerDetails(Request $req)
    {
        try {
            $this->user = auth('api')->user();
            $this->clientId = $this->user->userClientLink->ClientId;
            $this->response = Partner::where(['ClientId' => $this->clientId, 'RoleId' => $req->RoleId, 'CompanyId' => $req->CompanyId])->first();
            $this->message = $this->response ?
                 __('message.fetched_successfully', ['name' => 'Partner']) :
                 __('message.not_found', ['name' => 'Partner']);
            #$this->status = (count($this->response) > 0) ? $this->status : Response::HTTP_NOT_FOUND;
            return  $this->sendResponse(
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
     * get contract terms data
     */
    public function getContractTerms(Request $req)
    {
        try {
            $this->response = Contract::getContractTerms($req->ContractTypeId);
            $this->message = (count($this->response) > 0) ?
                 __('message.fetched_successfully', ['name' => 'Contract Terms']) :
                 __('message.not_found', ['name' => 'Contract Term']);
            #$this->status = (count($this->response) > 0) ? $this->status : Response::HTTP_NOT_FOUND;
            return  $this->sendResponse(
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
     * generate contract
     */
    public function generateContract(GenerateContractRequest $req)
    {
        try {
            $this->response = Contract::generateContract($req);
            $this->status = ($this->response)  ? $this->status : Response::HTTP_UNPROCESSABLE_ENTITY;
            $message =  ($req->Id) ?
                __('message.update_contract_successfully', ['name' => 'Contract']) :
                __('message.save_contract_successfully', ['name' => 'Contract']);
            $this->message =($this->response) ? $message:
                __('message.something_went_wrong_please_try_again');
            return  $this->sendResponse(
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
     * check if contract exists
     */
    public function checkContractExists(Request $req)
    {
        try {
            $this->response = Contract::checkContractExists($req);
            $this->status = ($this->response)  ? $this->status : Response::HTTP_UNPROCESSABLE_ENTITY;
            $this->message = $this->response;
            return  $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e, '', $e->getCode());
        }
    }

    /**
     * check if contact is unknown
     */
    public function checkContactExists(Request $req)
    {
        try {
            $this->response = Contract::checkContactExists($req);
            $this->message = ($this->response['Status']) ? __('message.contact_contract_exists', ['contact_user' => $this->response['Contact_User'], 'name' => $this->response['Name'], 'company' => $this->response['Company']]) :
                        __('message.no_contact_contract_exists');
            return  $this->sendResponse(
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
     * create contract
     */
    public function createContract(ContractRequest $req)
    {
        try {
            $this->user = auth('api')->user();
            $this->clientId = $this->user->userClientLink->ClientId;
            $this->response = Contract::createContract($req, $this->clientId, $this->user->UserId, $this->user);
            $this->status = ($this->response) ? $this->status : Response::HTTP_UNPROCESSABLE_ENTITY;
            $this->message = ($this->response) ? __('message.created_successfully', ['name' => 'Contract']) :
             __('message.something_went_wrong_please_try_again');
            return  $this->sendResponse(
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
     * remove generated contract
     */
    public function removeGeneratedContract(Request $req)
    {
        try {
            $this->user = auth('api')->user();
            $this->clientId = $this->user->userClientLink->ClientId;
            $this->response = Contract::removeGeneratedContract($req);
            $this->status = ($this->response) ? $this->status : Response::HTTP_UNPROCESSABLE_ENTITY;
            $this->message = ($this->response) ? __('message.deleted_successfully', ['name' => 'Contract']) :
             __('message.something_went_wrong_please_try_again');
            return  $this->sendResponse(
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
     * fetch contract details
     */
    public function fetchContractDetails(Request $req)
    {
        try {
            $this->response = Contract::fetchContractDetails($req);
            $this->message = ($this->response) ?
                __('message.fetched_successfully', ['name' => 'Contract']) :
                __('message.not_found', ['name' => 'Contract']);
            #$this->status = ($this->response) ? $this->status : Response::HTTP_NOT_FOUND;

            return  $this->sendResponse(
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
     * update contract status
     */
    public function updateContractStatus(UpdateContractStatus $req)
    {
        try {
            $this->response = Contract::updateContractStatus($req);
            $this->status =($this->response) ? $this->status : Response::HTTP_UNPROCESSABLE_ENTITY;
            $this->message = ($this->response) ? __('message.status_updated_successfully') :
                __('message.something_went_wrong_please_try_again');
            return  $this->sendResponse(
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
     * read contract
     */
    public function readContract(Request $req)
    {
        try {
            $this->response = Contract::readContract($req->ContractId);
            $this->status =($this->response) ? $this->status : Response::HTTP_UNPROCESSABLE_ENTITY;
            $this->message = ($this->response) ?  __('message.status_updated_successfully') :
            __('message.something_went_wrong_please_try_again');
            return  $this->sendResponse(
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
     * get my contract details with aithentic
     * get data from v_contracts_report_1
     */
    public function getMyContract(Request $req)
    {
        try {
            $this->user = auth('api')->user();
            $this->clientId = $this->user->userClientLink->ClientId;
            $this->response = Contract::getMyContract($req, $this->clientId, $this->user->UserId);
            $this->message =($this->response) ? __('message.fetched_successfully', ['name' => 'Contract']) :
                __('message.not_found', ['name' => 'Contract']);

            return  $this->sendResponse(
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
     * get my contract listing created by this user
     * get data from v_contracts_report_2
     */
    public function getContractListing(Request $req)
    {
        try {
            $this->user = auth('api')->user();
            $this->companyId = $this->user->userClientLink->CompanyId;
            $this->response = Contract::getContractListing($req, $this->companyId);
            $this->message = (count($this->response)) ?
                 __('message.fetched_successfully', ['name' => 'Contract']) :
                 __('message.not_found', ['name' => 'Contract']);
            return  $this->sendResponse(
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
     * get contract statuses
     * show this list in left sidebar for filter
     * get data from ContractStatus table
     */
    public function getContractStatus(Request $req)
    {
        try {
            $this->response = \DB::table('ContractStatus')
                ->select('ContractStatusId', 'ContractStatusName')
                ->where('IsActive', Contracts::ACTIVEID)
                ->whereNotIn('ContractStatusName', ['Reactivate', 'Suspend'])->orderBy('ContractStatusName')
                ->get();
            $this->message =(count($this->response) > 0)  ?
                 __('message.fetched_successfully', ['name' => 'Contract Status']) :
                 __('message.not_found', ['name' => 'Contract Status']);
            #$this->status =(count($this->response) > 0)  ? $this->status : Response::HTTP_NOT_FOUND;
            return  $this->sendResponse(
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
     * get client roles
     * show this list in left sidebar for filter
     * get data from v_ClientRole view
     */
    public function getClientRoles(Request $req)
    {
        try {
            $this->response = \DB::table('v_ClientRole')->whereIn('ClientRoleId', [ClientRole::MANUFACTURER, ClientRole::SUPPLIER, ClientRole::SUPPORTPARTNER])
                ->pluck('ClientRoleName');
            $this->message = (count($this->response) > 0) ?
                __('message.fetched_successfully', ['name' => 'Roles']) :
                __('message.not_found', ['name' => 'Roles']);

            return  $this->sendResponse(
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
     * get my contract listing created by this user
     * get data from v_contracts_report_2
     */
    public function getContractDetails(Request $req)
    {
        try {
            $user = auth('api')->user();
            $companyId = $user->userClientLink->CompanyId;
            $res = Contract::getContractDetails($req, $companyId);
            if ($res) {
                $message = __('message.fetched_successfully', ['name' => 'Contract Details']);
            } else {
                $message = __('message.not_found', ['name' => 'Contract Details']);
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
     * get locations list
     * show this list in left sidebar for filter
     * get data from ContractLocation table
     */
    public function getContractLocationSidebar(Request $req)
    {
        try {
            $res = Contract::getContractLocationSidebar($req, auth('api')->user()->userClientLink->ClientId);
            if (count($res) > 0) {
                $message = __('message.fetched_successfully', ['name' => 'Locations']);
            } else {
                $message = __('message.not_found', ['name' => 'Location']);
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
     * check download terms pdf
     *
     */

    public function downloadTermsPdf()
    {
        try {
            $res = Contract::downloadTermsPdf();

            if ($res) {
                $message = "true";
            } else {
                $message = "false";
            }
            return response()->json([
                'message' => $message
            ], Response::HTTP_OK);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * check download contract doc
     *
     */
    public function downloadContractPdf($ContractId)
    {
        try {
            $res = Contract::downloadContractPdf($ContractId);
            if ($res) {
                $message = "true";
            } else {
                $message = "false";
            }
            return response()->json([
                'message' => $message
            ], Response::HTTP_OK);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    //contract location

    public function findLocation(Request $request)
    {
        $this->validate($request, ['Ids' => 'required'], ['Ids.required' => trans('message.id_is_requried')]);
        try {
            $user = auth('api')->user();
            $locationExists = [];
            if ($user) {
                if ($request->filled('Ids')) {
                    $locationExists = Contract::findLocation($request);
                    if (empty($locationExists)) {
                        $status = Response::HTTP_NOT_FOUND;
                        $message = trans('message.no_location_found_with_id');
                    } else {
                        $status = Response::HTTP_OK;
                        $message = trans('message.location_fetched_successfully');
                    }
                }
            } else {
                $status = Response::HTTP_NOT_FOUND;
                $message = trans('message.user_not_found');
            }
            return response()->json([
            'status' => $status,
            'message' => $message,
            'data' => $locationExists,
            ], $status);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * @param ContractActionRequest $request
     * @param Contract $contract
     * @return \Illuminate\Http\JsonResponse|object
     */
    public function cancelContract(ContractActionRequest $request, Contract $contract)
    {
        try {
            $this->response = $contract->getAction($request, $request->RequestAction);
            //dd($this->response);
            $this->message =  isset($this->response->message) ? $this->response->message : $this->message;
            $this->status = ($this->response->success != true ) ? $this->response->code : $this->status;
            return ($this->response->success != true ) ?
                $this->sendError($this->message,$this->status, $this->executionTime($this->startExecutionTime, $this->calculateTime()))
                : $this->sendResponse(
                $this->message,
                $this->status,
                $this->response->contract,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        }catch (\Exception $e)
        {
            return $this->apiException($e);
        }
    }

    public function getContractCompanyUserList(ContractCompanyUserRequest $request, Contract $contract)
    {
        try {
            $this->response = $contract->getAction($request, 'getContractCompanyUserList');
            $this->message = (count($this->response) > 0) ?
                __('message.fetched_successfully', ['name' => 'User List']) :
                __('message.not_found', ['name' => 'User List']);

            return  $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );

        }catch (\Exception $e)
        {
            return $this->apiException($e);
        }
    }

    /**
     * get count of contracts which are pending/request pending
     */
    public function contractStatusUpdates(Request $request, Contract $contract) {
        try {
            $this->response = $contract->getAction($request, 'contractStatusUpdates');
            return  $this->sendResponse(
                __('message.fetched_successfully', ['name' => 'Count']),
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }
}
