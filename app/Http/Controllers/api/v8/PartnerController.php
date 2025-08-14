<?php

namespace App\Http\Controllers\api\v8;

use App\Http\Controllers\Controller;
use App\Http\Requests\CompanyContact;
use App\Http\Requests\PartnerNewAddress;
use App\Http\Requests\PartnerNewContact;
use Illuminate\Http\Request;
use App\Services\v8\Partner as PartnerService;
use App\Http\Requests\PartnerRequest;
use Symfony\Component\HttpFoundation\Response;

class PartnerController extends Controller
{
    /**
     * @var array
     */
    protected $response= [];

    /**
     * @var int
     */
    protected $clientId;

    /**
     * @var int
     */
    protected $companyId;

    /**
     * @var object
     */
    protected $userClientLink;

    /**
     * @var int
     */
    protected $userId;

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

    /**
     * initialize service instance
     */
    public function __construct()
    {
        $this->partner = new PartnerService();
        $this->startExecutionTime = microtime(true);
        $this->userClientLink = (auth('api')->user()) ? auth('api')->user()->userClientLink :
            $this->userClientLink;
        $this->userId = (auth('api')->user()) ? auth('api')->user()->UserId : $this->userId;
        $this->clientId = (auth('api')->user())? $this->userClientLink->ClientId : $this->clientId;
        $this->companyId = $this->userClientLink ? $this->userClientLink->userClient->companyClientLink->CompanyId : $this->userClientLink;

    }

    //save Partner
    public function storeOrUpdate(PartnerRequest $request)
    {
        try {
            $this->response = $this->partner->getAction($request, $this->userClientLink, $this->userId, "storeOrUpdate");
            if ($this->response) {
                $this->message = $request->Id ?
                    __('message.partner_updated_successfully') :
                    __('message.partner_created_successfully');
            } else {
                $this->status = Response::HTTP_UNPROCESSABLE_ENTITY;
                $this->message = __('message.something_went_wrong_please_try_again');
            }
            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e, '', $e->getCode());
        }
    }

    //save Partner address
    public function createOrUpdateAddress(Request $request)
    {
        try {
            $this->response = $this->partner->getAction($request, $this->userClientLink, $this->userId, 'createOrUpdatePartnerAddress');
            if ($this->response) {
                $this->message = $request->Action == 'Edit' ?
                    __('message.updated_successfully', ['name' => 'Address']) :
                    __('message.created_successfully', ['name' => 'Address']);
            } else {
                $this->status = Response::HTTP_UNPROCESSABLE_ENTITY;
                $this->message = __('message.something_went_wrong_please_try_again');
            }
            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e, '', $e->getCode());
        }
    }

    //get Partner
    public function getPartner(Request $request)
    {
        try {
            $this->response = $this->partner->getAction($request, $this->userClientLink, $this->userId, 'getPartner');
            $this->message = empty($this->response) ?
                __('message.not_found', ['name' => 'Partner']) :
                __('message.fetched_successfully', ['name' => 'Partner']);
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

    //get companies list from v_Company view
    public function getBusinessNames(Request $req)
    {
        try {
            $this->response = $this->partner->getAction($req, $this->userClientLink, $this->userId, 'getBusnessNames');
            $this->message = (count($this->response) > 0) ?
                __('message.fetched_successfully', ['name' => 'Companies']) :
                __('message.not_found', ['name' => 'Company']);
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

    //get business urls from CompanyDomain table
    public function getBusinessUrls(Request $req)
    {
        try {
            $this->response = $this->partner->getAction($req, $this->userClientLink, $this->userId, 'getBusinessUrls');
            $this->message = (count($this->response) > 0) ?
                __('message.fetched_successfully', ['name' => 'Urls']) :
                __('message.not_found', ['name' => 'Url']);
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

    //get address list from v_CompanyAddress view
    public function getAddressList(Request $req)
    {
        try {
            $this->response = $this->partner->getAction($req, $this->userClientLink, $this->userId, 'getAddressList');
            $this->message = (count($this->response) > 0) ?
                __('message.fetched_successfully', ['name' => 'Addresses']) :
                __('message.not_found', ['name' => 'Address']);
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

    //get  added address list from PartnerCompanyAddress view
    public function getAddedAddressList(Request $req)
    {
        try {
            $this->response = $this->partner->getAction($req, $this->userClientLink, $this->userId, 'getAddedAddressList');
            $this->message = (count($this->response) > 0) ?
                __('message.fetched_successfully', ['name' => 'Addresses']) :
                __('message.not_found', ['name' => 'Address']);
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

    //get added contact list from PartnerContact table
    public function getAddedContacts(Request $req)
    {
        try {
            $this->response = $this->partner->getAction($req, $this->userClientLink, $this->userId, 'getAddedContacts');
            $this->message = (count($this->response) > 0) ?
                __('message.fetched_successfully', ['name' => 'Contacts']) :
                __('message.not_found', ['name' => 'Contact']);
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

    //create or update contact
    // in PartnerContact, CompanyContact table
    public function createOrUpdateContact(CompanyContact $req)
    {
        try {
            $this->response = $this->partner->getAction($req, $this->userClientLink, $this->userId, 'createOrUpdateContact');
            $this->message = ($req->Action == 'Edit') ?
                __('message.updated_successfully', ['name' => 'Contact']) :
                __('message.created_successfully', ['name' => 'Contact']);
            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e, '', $e->getCode());
        }
    }

    //get countries list from CompanyAddress table
    public function getCountriesList(Request $req)
    {
        try {
            $this->response = $this->partner->getAction($req, $this->userClientLink, $this->userId, 'getCountries');
            $this->message = (count($this->response) > 0) ?
                __('message.fetched_successfully', ['name' => 'Countries']) :
                __('message.not_found', ['name' => 'Country']);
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

    //get contact list from v_ComRoleComAddressComContact view
    public function getContactList(Request $req)
    {
        try {
            $this->response = $this->partner->getAction($req, $this->clientId, $this->userId, 'getContactList');
            $this->message = (count($this->response) > 0) ?
                __('message.fetched_successfully', ['name' => 'Contacts']) :
                __('message.not_found', ['name' => 'Contact']);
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

    public function deleteContact(Request $req)
    {
        try {
            $this->response = $this->partner->getAction($req, $this->clientId, $this->userId, 'deleteContact');
            $this->message = $this->response ?
                __('message.deleted_successfully', ['name' => 'Contact']) :
                __('message.not_found', ['name' => 'Contact']);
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
     * check if contact can be deleted
     */
    public function checkContactCanBeDel(Request $req)
    {
        try {
            $this->response = $this->partner->getAction($req, $this->clientId, $this->userId, 'checkContactCanBeDel');
            $this->message = $this->response ?
                __('message.can_be_deleted', ['name' => 'Contact']) :
                __('message.cannot_be_deleted', ['name' => 'Contact']);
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

    public function deleteAddress(Request $req)
    {
        try {
            $this->response = $this->partner->getAction($req, $this->clientId, $this->userId, 'deleteAddress');
            $this->message = $this->response ?
                __('message.deleted_successfully', ['name' => 'Address']) :
                __('message.not_found', ['name' => 'Address']);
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

    //get location list from v_partner_9_location view
    public function getLocationList(Request $req)
    {
        try {
            $this->response = $this->partner->getLocationList($req, $this->clientId);
            $this->message = (count($this->response) > 0) ?
                __('message.fetched_successfully', ['name' => 'Locations']) :
                __('message.not_found', ['name' => 'Location']);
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

    // swagger comment should be here
    /**
     * Get Todo
     * @OA\Post (
     *     path="/partner/get-partner-list",
     *     tags={"Partner listing with filter"},
     *     security={{ "apiAuth": {} }},
     *     @OA\RequestBody(
     *         @OA\MediaType(
     *             mediaType="application/json",
     *             @OA\Schema(
     *                 @OA\Property(
     *                      type="object",
     *                      @OA\Property(
     *                          property="LocationId",
     *                          type="array",
     *                          collectionFormat="multi",
     *                          @OA\Items(
     *                              type="string",
     *                              example=""
     *                          )
     *                      ),
     *                      @OA\Property(
     *                          property="Status",
     *                          type="array",
     *                          collectionFormat="multi",
     *                          @OA\Items(
     *                              type="string",
     *                              example="Active"
     *                          )
     *                      ),
     *                      @OA\Property(
     *                          property="Role",
     *                          type="array",
     *                          collectionFormat="multi",
     *                          @OA\Items(
     *                              type="string",
     *                              example="Manufacturer"
     *                          )
     *                      ),
     *                      @OA\Property(
     *                          property="SearchInput",
     *                          type="string",
     *                          example=""
     *                      ),
     *                      @OA\Property(
     *                          property="IncompleteAddress",
     *                          type="boolean",
     *                          example=true
     *                      ),
     *                      @OA\Property(
     *                          property="Nocontact",
     *                          type="boolean",
     *                          example=false
     *                      ),
     *                      @OA\Property(
     *                          property="Missingphone",
     *                          type="boolean",
     *                          example=false
     *                      )
     *                 ),
     *             )
     *         )
     *      ),
     *      @OA\Response(
     *          response=200,
     *          description="success",
     *          @OA\JsonContent(
     *              @OA\Property(property="status", type="boolean", example=true),
     *              @OA\Property(property="execution_time", type="string", example="0.23013496398926"),
     *              @OA\Property(property="content_size", type="integer", example=48),
     *              @OA\Property(property="status_code", type="integer", example=200),
     *             @OA\Property(
     *                 type="object",
     *                 property="data",
     *                 @OA\Property(
     *                  property="current_page",
     *                  type="integer",
     *                  example=9
     *                 )
     *              )
     *          )
     *      ),
     *      @OA\Response(
     *          response=400,
     *          description="invalid",
     *          @OA\JsonContent(
     *              @OA\Property(property="msg", type="string", example="Bad request"),
     *          )
     *      )
     * )
     */
    public function getPartnersList(Request $req)
    {
        try {
            $this->response = $this->partner->getPartnersList($req, $this->clientId);
            $this->message = (count($this->response) > 0) ?
                 __('message.fetched_successfully', ['name' => 'Partners']) :
                 __('message.not_found', ['name' => 'Partner']);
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
     * delete partner if no tech and contract is associated
     */
    public function deleteActivateDeactivate(Request $req)
    {
        try {
            $this->response = $this->partner->deleteActivateDeactivate($req, $this->userClientLink);
            if(!empty($this->response)) {
                $this->message = ($req->Type == 'Deleted') ?
                    __('message.deleted_successfully', ['name' => 'Partner']) :
                    __('message.status_updated_successfully');
            } else {
                $this->status = Response::HTTP_UNPROCESSABLE_ENTITY;
                $this->message = __('message.cannot_delete_partner');
            }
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
     * Export partner listing
     */
    public function partnerListExport(Request $request)
    {
        try {
            $this->response = $this->partner->getAction($request, $this->clientId, $this->userId, 'partnerListExport');
            $this->message = __('message.data_exported',['name' => 'PartnerListing']);
            return $this-> sendResponse(
                $this->message,
                $this->status,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    public function partnerDetailExport(Request $request)
    {
        try {
            $this->response = $this->partner->getAction($request, $request->ClientId, $request->UserId,'partnerDetailExport');
            $this->message = __('message.data_exported', ['name' => 'Partner']);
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

    //validate if new address can be added
    public function validateAddress(PartnerNewAddress $request)
    {
        try {
            return $this->sendResponse(
              $this->message,
              Response::HTTP_NO_CONTENT,
              $this->response,
              $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {

            return $this->apiException($e, '', $e->getCode());
        }
    }

    //validate if new contact can be added
    public function validateContact(PartnerNewContact $request)
    {
        try {
            return $this->sendResponse(
              $this->message,
              Response::HTTP_NO_CONTENT,
              $this->response,
              $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {

            return $this->apiException($e, '', $e->getCode());
        }
    }


    public function createPartnerByAPI(PartnerNewContact $request)
    {
        $result = null;
        try {
            $clientId = auth('api')->user() ? auth('api')->user()->userClientLink->ClientId : $this->clientId;
            if ($clientId != ADMIN_CLIENT_ID) {
                $result = response()->json([
                    'message' => 'Unauthorized: Only Client ID 1 is allowed to access this endpoint.',
                ], 403);
            } else {
                $this->response = $this->partner->createPartnerByAPI($request);
                if ($this->response['status'] == Response::HTTP_UNPROCESSABLE_ENTITY) {
                    $result = $this->sendError(
                        $this->response['errors'],
                        Response::HTTP_UNPROCESSABLE_ENTITY,
                        $this->executionTime($this->startExecutionTime, $this->calculateTime())
                    );
                } else {
                    $result = $this->sendResponse(
                        __('message.partner_created_successfully'),
                        Response::HTTP_OK,
                        $this->response['data'],
                        $this->executionTime($this->startExecutionTime, $this->calculateTime())
                    );
                }
            }
        } catch (\Exception $e) {
            $result = $this->apiException($e, '', $e->getCode());
        }
        return $result;
    }
}
