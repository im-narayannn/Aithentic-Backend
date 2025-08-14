<?php

namespace App\Http\Controllers\api\v1;

use App\Http\Controllers\Controller;
use App\Http\Requests\AddUpdateProduct;
use App\Http\Requests\BrandRequest;
use App\Http\Requests\CreateAssignedMember;
use App\Http\Requests\ItemPartners;
use App\Http\Requests\ItemTech;
use App\Rules\Url;
use App\Rules\ValidateEmail;
use App\Services\v1\Technology;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Http\Request;
use App\Http\Requests\MessageRequest;
use App\Http\Requests\ValidateItemsToImport;
use App\Rules\CheckBrandDeactivateRemove;
use App\Rules\CheckProductDeactivateRemove;
use App\Library\Classes\Qr;
use App\Models\Technology\BrandProductMaster;
use App\Services\v1\TeamMember;
use OpenSearch\Client;
use Tymon\JWTAuth\Facades\JWTAuth;

class TechnologyController extends Controller
{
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
     * This used to initialize the initial objects
     *
     */
    public function __construct()
    {
        $this->QR = new QR;
        $this->startExecutionTime = microtime(true);
        $this->status = Response::HTTP_OK;
        $this->teamMember = new TeamMember();
    }
    //popup for locationchange in active contract asset
    public function locationPopup(Request $request)
    {
        try {
            $itemTechId = $request->ItemTechId;

                $data = Technology::getLocationChangePopup($itemTechId);
                if ($data) {
                    $contractIdReference = implode(" , " , $data);
                    $message = trans('message.show_pop_up' ,['ContractIdReference' => $contractIdReference]);
                    $status = Response::HTTP_OK;
                } else {
                    $message = trans('message.something_went_wrong_please_try_again');
                    $status = Response::HTTP_NO_CONTENT;
                }

                return response()->json([
                    'message' => $message,
                    'status' => $status
                ]);
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }
    // Get brand list
    public function getBrands(Request $request)
    {
        try {
            $user = auth('api')->user();
            $data = '';

            if ($user) {
                $result = Technology::getBrands($request);
                $data = $result;

                $message = "Brand fetched successfully";
                $status = Response::HTTP_OK;
            } else {
                $status = Response::HTTP_NOT_FOUND;
                $message = trans('message.user_not_found');
            }

            return response()->json([
                'data' => $data,
                'message' => $message,
                'status' => $status
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * check if brand can be removed or deactivated
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function checkBrandRemovedOrDeactivated(Request $request): \Illuminate\Http\JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), ['BrandId' => [new CheckBrandDeactivateRemove($request->Type)]]);
            if ($validator->fails()) {
                $errors = $validator->errors();
                return response()->json(['errors' => $errors], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            return $this->sendResponse(
                __('message.validated'),
                Response::HTTP_OK,
                true,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * remove or deactivate brand
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function deactivateOrRemoveBrand(Request $request): \Illuminate\Http\JsonResponse
    {
        try {
            $this->response = Technology::deactivateOrRemoveBrand($request);

            if ($this->response) {
                $this->message = $request->Type == 'Inactive' ? __('message.deactivated_successfully', ['name' => 'Brand']) : ($request->Type == 'Active' ? __('message.activated_successfully', ['name' => 'Brand']) :
                    __('message.deleted_successfully', ['name' => 'Brand']));
            } else {
                $this->sendError(
                    __('message.something_went_wrong_please_try_again'),
                    Response::HTTP_UNPROCESSABLE_ENTITY,
                    $this->executionTime($this->startExecutionTime, $this->calculateTime())
                );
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
     * check if product can be removed or deactivated
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function checkProductRemovedOrDeactivated(Request $request): \Illuminate\Http\JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), ['BrandProductId' => [new CheckProductDeactivateRemove($request->Type)]]);
            if ($validator->fails()) {
                $errors = $validator->errors();
                return response()->json(['errors' => $errors], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            return $this->sendResponse(
                __('message.validated'),
                Response::HTTP_OK,
                true,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * remove or deactivate product
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function deactivateOrRemoveProduct(Request $request): \Illuminate\Http\JsonResponse
    {
        try {
            $this->response = Technology::deactivateOrRemoveProduct($request);

            if ($this->response) {
                $this->message = $request->Type == 'Inactive' ? __('message.deactivated_successfully', ['name' => 'Product']) : ($request->Type == 'Active' ? __('message.activated_successfully', ['name' => 'Product']) :
                    __('message.deleted_successfully', ['name' => 'Product']));
            } else {
                return $this->sendError(
                    __('message.something_went_wrong_please_try_again'),
                    Response::HTTP_UNPROCESSABLE_ENTITY,
                    $this->executionTime($this->startExecutionTime, $this->calculateTime())
                );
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

    // view brands (added by user)
    public function viewBrands(Request $request)
    {
        try {
            $user = auth('api')->user();
            $data = '';

            if ($user) {
                $result = Technology::viewBrands($user, $request);
                $data = $result;

                $message = "User Brand fetched successfully";
                $status = Response::HTTP_OK;
            } else {
                $status = Response::HTTP_NOT_FOUND;
                $message = trans('message.user_not_found');
            }

            return response()->json([
                'data' => $data,
                'message' => $message,
                'status' => $status
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    // Depreciated method Add New Brand
    public function addBrand1(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), ([
                'Name' => 'required|unique:Brand,BrandName',
                'Country' => 'required',
                'StreetAddress1' => 'required',
                'State' => 'required',
                'Zip' => 'required'

            ]), [], ['Name' => 'Name']);

            if ($validator->fails()) {
                $errors = $validator->errors();
                return response()->json(['errors' => $errors], 400);
            }

            $user = auth('api')->user();

            if ($user) {
                Technology::addBrand($user, $request);
                $status = Response::HTTP_OK;
                $message = "Brand added successfully";
            } else {
                $status = Response::HTTP_NOT_FOUND;
                $message = trans('message.user_not_found');
            }

            return response()->json([
                "message" => $message,
                "status" => $status

            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * This is used to add new brand.
     *
     * @param BrandRequest $request
     * @return \Illuminate\Http\JsonResponse|object
     */
    public function addBrand(BrandRequest $request, Technology $technology)
    {

        try {
            $this->response = $technology->addBrand($request);
            if ($this->response->success == false) {
                $this->status = $this->response->code != 422 ?
                    Response::HTTP_INTERNAL_SERVER_ERROR : Response::HTTP_UNPROCESSABLE_ENTITY;
                $this->message = $this->response->code != 422 ? __('message.something_went_wrong_please_try_again') :
                    __('message.brand_already_exists', $this->response->Name);
                return $this->sendError(
                    $this->message,
                    $this->status,
                    $this->executionTime($this->startExecutionTime, $this->calculateTime())
                );
            }
            return $this->sendResponse(
                $this->response->message,
                $this->status,
                $this->response->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     *
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse|object
     */
    public function createOrUpdateAddress(Request $request, Technology $technology)
    {
        //dd($request->all());

        try {
            $this->response = $technology->getAction($request, 'createOrUpdateBrandAddress');
            if (isset($this->response->success) && $this->response->success == false) {
                return $this->sendError($this->response->message, Response::HTTP_UNPROCESSABLE_ENTITY);
            }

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
            return $this->apiException($e);
        }
    }
    //get Brand
    public function getBrandDetails(Request $request, Technology $technology)
    {
        try {
            $this->response = $technology->getAction($request,  'getBrand');
            $this->message = empty($this->response) ?
                __('message.not_found', ['name' => 'Brand']) :
                __('message.fetched_successfully', ['name' => 'Brand']);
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
    public function getAddedAddressList(Request $req, Technology $technology)
    {
        try {
            $this->response = $technology->getAction($req, 'getAddedAddressList');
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

    /**
     * @param Request $req
     * @return \Illuminate\Http\JsonResponse|object
     */
    public function deleteAddress(Request $req, Technology $technology)
    {
        try {
            $this->response = $technology->getAction($req, 'deleteAddress');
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


    public function getBrandByID(Request $request)
    {

        try {
            $user = auth('api')->user();
            $data = '';

            if ($user) {
                $result = Technology::getBrandByID($user, $request);
                $data = $result;

                $status = Response::HTTP_OK;
                $message = "Brand fetched successfully";
            } else {
                $status = Response::HTTP_NOT_FOUND;
                $message = trans('message.user_not_found');
            }

            return response()->json([
                "data" => $data,
                "message" => $message,
                "status" => $status
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    // searching brand global lost
    public function searchingBrand(Request $request)
    {

        try {
            $user = auth('api')->user();
            $data = '';

            if ($user) {
                $result = Technology::searchingBrand($user, $request);
                $data = $result;

                $status = Response::HTTP_OK;
                $message = "Brand fetched successfully";
            } else {
                $status = Response::HTTP_NOT_FOUND;
                $message = trans('message.user_not_found');
            }

            return response()->json([
                "data" => $data,
                "message" => $message,
                "status" => $status
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    // searching brand global lost
    public function searchingBrandByName(Request $request)
    {

        try {
            $user = auth('api')->user();
            $data = '';

            if ($user) {
                $result = Technology::searchingBrandByName($user, $request);
                $data = $result;

                $status = Response::HTTP_OK;
                $message = "Brand fetched successfully";
            } else {
                $status = Response::HTTP_NOT_FOUND;
                $message = trans('message.user_not_found');
            }

            return response()->json([
                "data" => $data,
                "message" => $message,
                "status" => $status
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    // searching brand global lost
    public function searchingProductByName(Request $request)
    {

        try {
            $user = auth('api')->user();
            $data = '';

            if ($user) {
                $result = Technology::searchingProductByName($user, $request);
                $data = $result;

                $status = Response::HTTP_OK;
                $message = "Product fetched successfully";
            } else {
                $status = Response::HTTP_NOT_FOUND;
                $message = trans('message.user_not_found');
            }

            return response()->json([
                "data" => $data,
                "message" => $message,
                "status" => $status
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    // update brand
    public function updateBrand(Request $request, Technology $technology)
    {
        $validator = Validator::make($request->all(), ([
            'Domain' => ['bail', 'array', 'required', new Url, new ValidateEmail(true)],
        ]));

        if ($validator->fails()) {
            $errors = $validator->errors();
            return response()->json(['errors' => $errors], 400);
        }
        try {
            $this->response = $technology->addBrand($request);
            if ($this->response->success == false) {
                $this->status = $this->response->code != 422 ?
                Response::HTTP_INTERNAL_SERVER_ERROR : Response::HTTP_UNPROCESSABLE_ENTITY;
                $this->message = $this->response->code != 422 ? __('message.something_went_wrong_please_try_again') :
                    __('message.brand_already_exists', ['name' => $this->response->Name]);
                return $this->sendError(
                    $this->message,
                    $this->status,
                    $this->executionTime($this->startExecutionTime, $this->calculateTime())
                );
            }
            return $this->sendResponse(
                $this->response->message,
                $this->status,
                $this->response->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    // Get product list accroding to brand
    public function getBrandProducts(Request $request)
    {

        try {
            $user = auth('api')->user();
            $data = '';

            if ($user) {
                $result = Technology::getBrandProducts($request);
                $data = $result;
                $status = Response::HTTP_OK;
                $message = "Product list fetched successfully";
            } else {
                $status = Response::HTTP_NOT_FOUND;
                $message = trans('message.user_not_found');
            }

            return response()->json([
                'data' => $data,
                'message' => $message,
                'status' => $status
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    // view products
    public function viewProducts(Request $req)
    {
        try {
            $res = Technology::viewProducts($req);
            if ($res) {
                $message = __('message.fetched_sucessfully',['name' => 'Products']);
            } else {
                $message = __('message.no_product_found');
            }
            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => Response::HTTP_OK
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    // count products
    public function countProducts(Request $req)
    {
        try {
            $res = Technology::countProducts($req);
            if ($res) {
                $message = __('message.fetched_sucessfully',['name' => 'Products']);
            } else {
                $message = __('message.no_product_found');
            }
            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => Response::HTTP_OK
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }


    // Get TechGroups
    public function getTechGroups(Request $request)
    {

        try {
            $user = auth('api')->user();
            $data = '';

            if ($user) {
                $result = Technology::getTechGroups($request);
                $data = $result;
                $status = Response::HTTP_OK;
                $message = "Tech Groups list fetched successfully";
            } else {
                $status = Response::HTTP_NOT_FOUND;
                $message = trans('message.user_not_found');
            }

            return response()->json([
                'data' => $data,
                'message' => $message,
                'status' => $status
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    // Get TechTypes
    public function getTechTypes(Request $request)
    {
        try {
            $user = auth('api')->user();
            $data = '';
            if ($user) {
                $result = Technology::getTechTypes($user, $request);
                $data = $result;
                $status = Response::HTTP_OK;
                $message = "TechTypes list fetched successfully";
            } else {
                $status = Response::HTTP_NOT_FOUND;
                $message = trans('message.user_not_found');
            }

            return response()->json([
                'data' => $data,
                'message' => $message,
                'status' => $status
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * get product listing on searching with product id or description
     */
    public function getProductsList(Request $req)
    {
        //$req->validate(['SearchInput' => 'required'], $req->all());
        try {
            $res = Technology::getProductsList($req);
            if (!empty($res)) {
                $message = __('message.product_fetched_successfully');
            } else {
                $message = __('message.no_product_found');
            }

            return $this->sendResponse(
                $message,
                Response::HTTP_OK,
                $res,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * get product listing for add technology dropdown using opensearch
     */
    public function getProductsListDropdown(Request $req)
    {
        try {
            $res = Technology::getProductsListDropdown($req);
            if (!empty($res)) {
                $message = __('message.product_fetched_successfully');
            } else {
                $message = __('message.no_product_found');
            }

            return $this->sendResponse(
                $message,
                Response::HTTP_OK,
                $res,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * get product listing on searching with product id or description
     */
    public function updateAssetStatus(Request $req)
    {
        try {
            $res = Technology::updateAssetStatus($req);
            if (!empty($res)) {
                $message = __('message.restored_successfully', ['name' => 'Asset']);
            } else {
                $message = __('message.something_went_wrong_please_try_again');
            }

            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => Response::HTTP_OK
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * Restore removed and active assets
     */
    public function restoreAssets(Request $req)
    {
        try {
            $res = Technology::restoreAssets($req);
            if (!empty($res)) {
                $message = __('message.restored_successfully', ['name' => 'Assets']);
            } else {
                $message = __('message.something_went_wrong_please_try_again');
            }

            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => Response::HTTP_OK
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * get product attributes depending upon groupname and techtype
     */
    public function getProductAttributes(Request $req)
    {
        $req->validate(['GroupName' => 'required', 'TechType' => 'required'], $req->all());
        try {
            $res = Technology::getProductAttributes((object)$req->all());
            if (!empty($res)) {
                $message = __('message.product_attributes_fetched_successfully');
            } else {
                $message = __('message.no_product_attribute_found');
            }

            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => Response::HTTP_OK
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * add/update product in BrandProductMaster table
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function addUpdateProduct(AddUpdateProduct $req): \Illuminate\Http\JsonResponse
    {
        try {
            $this->response = Technology::addUpdateProduct($req);

            if ($this->response) {
                $this->message = $req->BrandProductId ? __('message.updated_successfully', ['name' => 'Product']) :
                    __('message.created_successfully', ['name' => 'Product']);
                $this->status = Response::HTTP_OK;
            } else {
                $this->message = __('message.something_went_wrong_please_try_again');
                $this->status = Response::HTTP_UNPROCESSABLE_ENTITY;
            }

            return $this->sendResponse(
                $this->message,
                $this->status,
                gettype($this->response) == 'object' ? $this->response : $req->BrandProductId,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    // Get Product type
    public function getProductById(Request $request)
    {

        try {
            $user = auth('api')->user();
            $data = '';

            if ($user) {
                $result = Technology::getProductById($user, $request);
                $data = $result;
                $status = Response::HTTP_OK;
                $message = "Product fetched successfully";
            } else {
                $status = Response::HTTP_NOT_FOUND;
                $message = trans('message.user_not_found');
            }

            return response()->json([
                'data' => $data,
                'message' => $message,
                'status' => $status
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    // searching product global lost
    public function searchingProduct(Request $request)
    {

        try {
            $user = auth('api')->user();
            $data = '';

            if ($user) {
                $result = Technology::searchingProduct($user, $request);
                $data = $result;
                $status = Response::HTTP_OK;
                $message = "Product fetched successfully";
            } else {
                $status = Response::HTTP_NOT_FOUND;
                $message = trans('message.user_not_found');
            }
            return response()->json([
                "data" => $data,
                "message" => $message,
                "status" => $status
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    // update product
    public function updateProduct(Request $request)
    {

        try {
            $validator = Validator::make($request->all(), ([

                "ProductName"  => 'required',
                //"ProductDescription"  => 'required',
                //"ProductFeatures"  => 'required',
                "ProductStatus"  => 'required|in:Active,Inactive',
                "BrandId"  => 'required',
                "TechGroupId"  => 'required',
                "TechTypesId"  => 'required',

            ]));

            if ($validator->fails()) {
                $errors = $validator->errors();
                return response()->json(['errors' => $errors], 400);
            }

            $user = auth('api')->user();

            if ($user) {
                $result = Technology::updateProduct($user, $request);

                if ($result == 'exist') {
                    $status = Response::HTTP_OK;
                    $message = "Product already exit";
                } else {
                    $status = Response::HTTP_OK;
                    $message = "Product updated successfully";
                }
            } else {
                $status = Response::HTTP_NOT_FOUND;
                $message = trans('message.user_not_found');
            }

            return response()->json([

                'message' => $message,
                'status' => $status
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * get technology lifecycle status list
     * fetch data from LifeCycleStatus table
     */
    public function getLifeCycleStatusList(Request $req)
    {
        try {
            $res = Technology::getLifeCycleStatusList($req);
            if (!empty($res)) {
                $message = __('message.life_cycle_status_fetched_successfully');
            } else {
                $message = __('message.no_life_cycle_status_found');
            }

            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => Response::HTTP_OK
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * get department list with departmentid
     * fetch data from department table
     */
    public function getDepartmentList(Request $req)
    {
        try {
            $res = Technology::getDepartmentList();
            if (!empty($res)) {
                $message = __('message.department_list_fetched_successfully');
            } else {
                $message = __('message.no_department_found');
            }

            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => Response::HTTP_OK
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * search team members + new assignees created in itemassigned table
     * fetch data from users, userclientlink and itemassigned table
     */
    public function searchTeamMembersAndAssignees(Request $req)
    {
        try {
            $res = Technology::searchTeamMembersAndAssignees($req);
            if (!empty($res)) {
                $message = __('message.team_members_fetched_successfully');
            } else {
                $message = __('message.no_team_member_found');
            }

            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => Response::HTTP_OK
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * get team members + new assignees created in itemassigned table
     * fetch data from users, userclientlink and itemassigned table
     */
    public function getTeamMembersAndAssignees(Request $req)
    {
        try {
            $res = Technology::getTeamMembersAndAssignees();
            if (!empty($res)) {
                $message = __('message.team_members_fetched_successfully');
            } else {
                $message = __('message.no_team_member_found');
            }

            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => Response::HTTP_OK
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * get supplier from view v_Partner
     */
    public function getSupplier(Request $req)
    {
        try {
            $res = Technology::getSupplier();
            if (!empty($res)) {
                $message = __('message.supplier_fetched_successfully');
            } else {
                $message = __('message.no_supplier_found');
            }

            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => Response::HTTP_OK
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * get support partner from view v_Partner
     */
    public function getSupportPartner(Request $req)
    {
        try {
            $res = Technology::getSupportPartner();
            if (!empty($res)) {
                $message = __('message.support_partner_fetched_successfully');
            } else {
                $message = __('message.no_support_partner_found');
            }

            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => Response::HTTP_OK
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * create technology in itemtech table
     */
    public function createItemTech(ItemTech $req)
    {
        try {
            $res = Technology::createItemTech($req);
            if ($res) {
                $status = Response::HTTP_OK;
                $message = $req->Type != 'Update' ? __('message.item_tech_created_successfully') : __('message.item_tech_updated_successfully');
            } else {
                $status = Response::HTTP_UNPROCESSABLE_ENTITY;
                $message = __('message.something_went_wrong_please_try_again');
            }

            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => $status
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e, '', $e->getCode());
        }
    }

    /**
     * create assignee in itemassigned table
     */
    public function createAssignedMember(CreateAssignedMember $req)
    {
        try {
            $res = $this->teamMember->updateAssignedUsers($req);
            // Technology::createAssignedMember(null, 'create', $req->AssignedName, $req->AssignedEmail, $req->AssignedEmployeeId);
            if ($res) {
                $status = Response::HTTP_OK;
                $message = __('message.assigned_member_created_successfully');
            } else {
                $status = Response::HTTP_UNPROCESSABLE_ENTITY;
                $message = __('message.something_went_wrong_please_try_again');
            }

            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => $status
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * upload tech files to s3
     */
    public function uploadTechFiles(Request $req)
    {
        try {
            $res = Technology::uploadTechFiles($req);
            if ($res) {
                $status = Response::HTTP_OK;
                $message = __('message.docs_uploaded_successfully');
            } else {
                $status = Response::HTTP_UNPROCESSABLE_ENTITY;
                $message = __('message.something_went_wrong_please_try_again');
            }

            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => $status
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * get single Item Tech from v_ItemTech table
     */
    public function getItemTech(Request $req, Technology $tech)
    {
        try {
            $res = $tech->getAction($req, 'getItemTech');
            if ($res) {
                $message = __('message.tech_fetched_successfully');
            } else {
                $message = __('message.no_tech_found');
            }

            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => Response::HTTP_OK
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * Create Todo
     * @OA\Post (
     *     path="/get-tech-listing",
     *     tags={"Added Technology List"},
     *     security={{ "apiAuth": {} }},
     *     @OA\RequestBody(
     *         @OA\MediaType(
     *             mediaType="application/json",
     *             @OA\Schema(
     *                 @OA\Property(
     *                      type="object",
     *                      @OA\Property(
     *                          property="BrandNames[]",
     *                          type="array",
     *                          description="Filter list using brand names"
     *                      ),
     *                      @OA\Property(
     *                          property="Child",
     *                          type="boolean"
     *                          description="If true, return child and parent components"
     *                      ),
     *                      @OA\Property(
     *                          property="GroupName",
     *                          type="string",
     *                          description="Filter list using group name"
     *                      ),
     *                      @OA\Property(
     *                          property="LocationNames[]",
     *                          type="array"
     *                          description="Filter list using location names"
     *                      ),
     *                      @OA\Property(
     *                          property="Manufacturer[]",
     *                          type="array",
     *                          description="Filter list using manufacturers"
     *                      ),
     *                      @OA\Property(
     *                          property="page",
     *                          type="integer",
     *                          description="Load selected page data"
     *                      ),
     *                      @OA\Property(
     *                          property="PerPage",
     *                          type="integer",
     *                          description="Number of records to be loaded on current page"
     *                      ),
     *                       @OA\Property(
     *                          property="SortBrand",
     *                          type="string",
     *                          description="Sort list according to brand in asc or desc order"
     *                      ),
     *                       @OA\Property(
     *                          property="StatusNames[]",
     *                          type="array",
     *                          description="Filter list according to statuses"
     *                      ),
     *                       @OA\Property(
     *                          property="Suppliers[]",
     *                          type="array",
     *                          description="Filter list accrding to suppliers"
     *                      ),
     *                       @OA\Property(
     *                          property="SupportPartners[]",
     *                          type="array"
     *                      ),
     *                       @OA\Property(
     *                          property="TechTypes[]",
     *                          type="array"
     *                      ),
     *                       @OA\Property(
     *                          property="Year",
     *                          type="string"
     *                      ),
     *                       @OA\Property(
     *                          property="SearchInput",
     *                          type="string"
     *                      )
     *
     *                 ),
     *                 example={
     *                       "GroupName":"SubNew",
     *                       "TechTypes":[],
     *                       "StatusNames":[],
     *                       "BrandNames":[],
     *                       "LocationNames":[],
     *                       "Suppliers":[],
     *                       "SupportPartners":[],
     *                       "Manufacturer":[],
     *                       "SearchInput":"",
     *                       "page":1,
     *                       "PerPage":10,
     *                       "SortBrand":"",
     *                       "Child":true,
     *                       "Year":""
     *                 }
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
     *                  @OA\Property(
     *                  property="linkedAssetStatus",
     *                  type="boolean",
     *                  example=true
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
    public function getAddedTechListing(Request $req)
    {
        try {
            $this->response = Technology::getContractItems((object)$req->all()); //check if current user is partner and fetch items acc to contract
            //Technology::getAddedTechListing($req, $this->items);
            if ($this->response) {
                $this->message = __('message.tech_list_fetched_successfully');
            } else {
                $this->message = __('message.no_tech_found');
            }
            return  $this->sendResponse(
                $this->message,
                Response::HTTP_OK,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * delete files from s3
     */
    public function removeFiles(Request $req)
    {
        $req->validate(['DocumentBucketKey' => 'required']);
        try {
            $res = Technology::removeFiles($req);
            if ($res) {
                $status = Response::HTTP_OK;
                $message = __('message.file_deleted_successfully');
            } else {
                $status = Response::HTTP_UNPROCESSABLE_ENTITY;
                $message = __('message.something_went_wrong_please_try_again');
            }

            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => $status
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * download files from s3
     */
    public function downloadFiles(Request $req)
    {
        $req->validate(['DocumentBucketKey' => 'required', 'DocumentOriginalName' => 'required']);
        try {
            return Technology::downloadFiles($req);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * get technology components(sub tech)
     */
    public function getTechnologyComponents(Request $req)
    {
        try {
            $res = Technology::getTechnologyComponents((object)$req->all());
            if ($res) {
                $message = __('message.tech_components_fetched_successfully');
            } else {
                $message = __('message.no_tech_component_found');
            }

            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => Response::HTTP_OK
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * get technology parents
     */
    public function getTechnologyParents(Request $req)
    {
        try {
            $res = Technology::getTechnologyParents((object)$req->all());
            if ($res) {
                $message = __('message.fetched_successfully', ['name' => 'Technology parents']);
            } else {
                $message = __('message.no_tech_component_found');
            }

            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => Response::HTTP_OK
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * get technology location from stored procedure
     */
    public function getTechnologyLocation(Request $req)
    {
        try {
            $res = Technology::getTechnologyLocation($req);
            if ($res) {
                $message = __('message.tech_location_fetched_successfully');
            } else {
                $message = __('message.no_tech_location_found');
            }

            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => Response::HTTP_OK
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * get technology partner
     */
    public function getTechnologyPartner(Request $req, Technology $technology)
    {
        try {
            $res = $technology->getAction($req, 'getTechnologyPartner');
            if ($res) {
                $message = __('message.tech_partners_fetched_successfully');
            } else {
                $message = __('message.no_tech_partner_found');
            }

            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => Response::HTTP_OK
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * get technology history
     */
    public function getTechnologyHistory(Request $req)
    {
        try {
            $res = Technology::getTechnologyHistory($req);
            if ($res) {
                $message = __('message.tech_history_fetched_successfully');
            } else {
                $message = __('message.no_tech_history_found');
            }

            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => Response::HTTP_OK
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * update life cycle disposed status
     */
    public function updateTechStatus(Request $req)
    {
        $req->validate(['ItemTechId' => 'required']);
        try {
            $res = Technology::updateTechStatus($req);
            if ($res) {
                $status = Response::HTTP_OK;
                $message = __('message.status_updated_successfully');
            } else {
                $status = Response::HTTP_UNPROCESSABLE_ENTITY;
                $message = __('message.something_went_wrong_please_try_again');
            }

            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => $status
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * get tech notification
     * fetch data from ItemTechLog table
     */
    public function getTechNotification(Request $req)
    {
        try {
            $res = Technology::getTechNotification();
            if ($res) {
                $message = __('message.tech_notification_fetched_successfully');
            } else {
                $message = __('message.no_tech_notification_found');
            }

            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => Response::HTTP_OK
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * get tech hierarchy
     * fetch data from v_screen_1 view
     */
    public function techHierarchy(Request $req)
    {
        try {
            $res = Technology::techHierarchy($req);
            if ($res) {
                $message = __('message.tech_hierarchy_fetched_successfully');
            } else {
                $message = __('message.no_tech_hierarcy_found');
            }

            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => Response::HTTP_OK
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * search tech hierarchy
     * fetch data from v_screen_1 view
     */
    public function searchTechHierarchy(Request $req)
    {
        try {
            $res = Technology::searchTechHierarchy($req);
            if ($res) {
                $message = __('message.tech_hierarchy_fetched_successfully');
            } else {
                $message = __('message.no_tech_hierarcy_found');
            }

            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => Response::HTTP_OK
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * get tech type
     * fetch data from TechTypes table
     */
    public function getTechType(Request $req)
    {
        try {
            $res = Technology::getTechType();
            if ($res) {
                $message = __('message.tech_types_fetched_successfully');
            } else {
                $message = __('message.no_tech_type_found');
            }

            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => Response::HTTP_OK
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * show this list in add tech sidebar
     * get brands list under which techs have been added
     */
    public function getBrandsList(Request $req)
    {
        try {
            $res = Technology::getBrandsList();
            if (!empty($res)) {
                $message = __('message.brands_fetched_successfully');
            } else {
                $message = __('message.no_brand_found');
            }

            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => Response::HTTP_OK
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * show this list in add tech sidebar
     * get brands list under which techs have been added
     */
    public function getPartnersList(Request $req)
    {
        try {
            $res = Technology::getPartnersList();
            if ($res) {
                $message = __('message.partner_fetched_successfully');
            } else {
                $message = __('message.no_tech_partner_found');
            }

            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => Response::HTTP_OK
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * show this list in add tech sidebar
     * get locations list under which techs have been added
     */
    public function getLocationsList(Request $req)
    {
        try {
            $res = Technology::getLocationsList();
            if ($res) {
                $message = __('message.location_fetched_successfully');
            } else {
                $message = __('message.no_location_found');
            }

            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => Response::HTTP_OK
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * get technology count to show or hide technology page
     *
     * @update - perofmance check
     */
    public function getTechCount(Request $req)
    {
        try {
            $this->response = Technology::getTechCount($req);
            $this->endExecutionTime = $this->calculateTime(); // response execution time
            if ($this->response) {
                $this->message = __('message.fetched_successfully', ['name' => 'Technology count']);
            } else {
                $this->message = __('message.not_found', ['name' => 'Technology']);
            }
            return $this->sendResponse(
                $this->message,
                Response::HTTP_OK,
                $this->response,
                $this->executionTime($this->startExecutionTime, $this->endExecutionTime)
            );
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * show this list in add tech sidebar
     * get locations list under which techs have been added
     */
    public function getStatusesList(Request $req)
    {
        try {
            $res = Technology::getStatusesList();
            if (!empty($res)) {
                $message = __('message.life_cycle_status_fetched_successfully');
            } else {
                $message = __('message.no_life_cycle_status_found');
            }

            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => Response::HTTP_OK
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * add messgae
     *
     */
    public function addMessage(MessageRequest $req)
    {
        try {
            $res = Technology::addMessage($req);
            if ($res) {
                $message = __('message.message_added_sucessfully');
            } else {
                $message = __('message.problem_ocuured');
            }

            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => Response::HTTP_OK
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * change messgae status
     *
     */
    public function changeMessageStatus(Request $req)
    {
        $this->validate(
            $req,
            ['ClientMessageLinkId' => 'required|exists:ClientMessageLink,ClientMessageLinkId', 'IsPublic' => 'required'],
            [
                'ClientMessageId.required' => trans('message.id_is_requried'),
                'IsPublic.required' => trans('message.status_is_requried'),
                'IsPublic.exists' => trans('message.status_does_not_exist')
            ]
        );
        try {
            $res = Technology::changeMessageStatus($req);
            if ($res) {
                $message = __('message.message_changed_sucessfully');
            } else {
                $message = __('message.problem_ocuured_changing_status');
            }

            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => Response::HTTP_OK
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * change messgae status
     *
     */
    public function getMessageRecipients(Request $req)
    {

        try {
            $res = Technology::getMessageRecipients($req);
            if ($res) {
                $message = __('message.message_fetched_sucessfully');
            } else {
                $message = __('message.no_data_found');
            }

            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => Response::HTTP_OK
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * get all messages
     *
     */
    public function getMessages(Request $req)
    {
        $this->validate(
            $req,
            ['ItemTechId' => 'required|exists:ItemTech,ItemTechId'],
            [
                'ItemTechId.required' => trans('message.item_tech_id_is_requried'),
                'ItemTechId.exists' => trans('message.item_tech_id_does_not_exist'),
            ]
        );
        try {
            $res = Technology::getMessages($req);
            if ($res) {
                $message = __('message.message_fetched_sucessfully');
            } else {
                $message = __('message.no_data_found');
            }

            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => Response::HTTP_OK
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * get payment partner
     *
     */
    public function getPaymentPartner(Request $req)
    {

        try {
            $res = Technology::getPaymentPartner();
            if ($res) {
                $message =  __('message.fetched_successfully', ['name' => 'Partner']);
            } else {
                $message = __('message.no_data_found');
            }

            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => Response::HTTP_OK
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * get tech cost type
     *
     */
    public function getTechCostType(Request $req)
    {

        try {
            $res = Technology::getTechCostType($req);
            if ($res) {
                $message =  __('message.fetched_successfully', ['name' => 'cost type']);
            } else {
                $message = __('message.no_data_found');
            }

            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => Response::HTTP_OK
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * get payment type
     *
     */
    public function getPaymentType(Request $req)
    {
        try {
            $res = Technology::getPaymentType($req);
            if ($res) {
                $message =  __('message.fetched_successfully', ['name' => 'payment type']);
            } else {
                $message = __('message.no_data_found');
            }

            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => Response::HTTP_OK
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * get tech cost dynamic attributes
     *
     */
    public function getTechCostAttributes(Request $req)
    {
        try {
            $res = Technology::getTechCostAttributes($req);
            if ($res) {
                $message =  __('message.fetched_successfully', ['name' => 'payment type']);
            } else {
                $message = __('message.no_data_found');
            }

            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => Response::HTTP_OK
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * get payment period
     *
     */
    public function getPaymentPeriod(Request $req)
    {

        try {
            $res = Technology::getPaymentPeriod($req);
            if ($res) {
                $message =  __('message.fetched_successfully', ['name' => 'payment period']);
            } else {
                $message = __('message.no_data_found');
            }

            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => Response::HTTP_OK
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * get Tech Buget Payment
     *
     */
    public function getTechBugetPayment()
    {

        try {
            $res = Technology::getTechBugetPayment();
            if ($res) {
                $message =  __('message.fetched_successfully', ['name' => 'buget payment']);
            } else {
                $message = __('message.no_data_found');
            }

            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => Response::HTTP_OK
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * get Tech Expense Type
     *
     */
    public function getTechExpenseType()
    {
        try {
            $res = Technology::getTechBugetPayment();
            if ($res) {
                $message =  __('message.fetched_successfully', ['name' => 'expense type']);
            } else {
                $message = __('message.no_data_found');
            }

            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => Response::HTTP_OK
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * get product listing on searching with product id or description
     */
    public function getAdvanceProduct(Request $request, Technology $technology)
    {
        //$request->validate(['SearchInput' => 'required'], $request->all());
        try {
            $this->response =  $technology->advanceFilter($request); //Technology::getProductsList($request);
            if (!empty($this->response)) {
                $this->message = __('message.product_fetched_successfully');
            } else {
                $this->message = __('message.no_product_found');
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
     * get product listing on searching with product id or description
     */
    public function validateProductData(Request $request)
    {
        try {
            $this->response =  Technology::validateProduct($request);
            if ($this->response['Upload']) {
                $this->message = __('message.validated_successfully');
            } else {
                $this->message = __('message.invalid_data');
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
     * get product template according to group and type
     */
    public function createTemplate(Request $request)
    {
        try {
            $this->response =  Technology::createTemplate($request);
            $this->message = __('message.created_successfully', ['name' => 'Assets template']);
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
     * create bulk assets from data wizard
     */
    public function createAssets(Request $request)
    {
        try {
            $this->response =  Technology::createAssets($request);
           if (!$request->has('UI')) {
            if (!empty($this->response)) {
                $this->message = __('message.created_successfully', ['name' => 'Assets']);
            } else {
                $this->status = Response::HTTP_UNPROCESSABLE_ENTITY;
                $this->message = __('message.something_went_wrong_please_try_again');
            }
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

    public function validateAssets(Request $request, Technology $technology)
    {
        try {
            $this->response =  $technology->validateAssets($request);
            if (!empty($this->response)) {
                $this->message = __('message.created_successfully', ['name' => 'Assets']);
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
            return $this->apiException($e);
        }
    }

    /**
     * create bulk assets from data wizard
     */
    public function createComponentsTemplate(Request $request)
    {
        try {
            $this->response =  Technology::createComponentsTemplate($request);
            $this->message = __('message.created_successfully', ['Component template']);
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
     * associate parent and child assets
     */
    public function associateComponentsWithAssets(Request $request)
    {
        try {
            $this->response =  Technology::associateComponentsWithAssets($request);
            if (!empty($this->response)) {
                $this->message = __('message.assets_linked');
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
            return $this->apiException($e);
        }
    }

    /**
     * validate component data
     */
    public function validateComponentData(Request $request)
    {
        try {
            $this->response =  Technology::validateComponent($request);
            if (!empty($this->response)) {
                $this->message = __('message.assets_data_valid');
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
            return $this->apiException($e);
        }
    }

    /**
     * export tech data
     */
    public function exportData(Request $request)
    {
        try {
            $this->message = __('message.data_exported', ['name' => 'Technology']);
            if ($request->All) {
                $this->response = Technology::exportData($request);
            } elseif ($request->Detail) {
                $this->response = Technology::exportDetailData($request);
            } elseif ($request->Partner) {
                $this->response = Technology::exportPartnerData($request);
            } elseif ($request->Location) {
                $this->response = Technology::exportLocationData($request);
            } elseif ($request->Parent) {
                $this->response = Technology::exportParentData($request);
            } elseif ($request->Component) {
                $this->response = Technology::exportComponentData($request);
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
     *  This is used to get partner shared assets
     *
     * @param Request $request
     * @return void
     */
    public function sharedAssets(Request $request, Technology $technology)
    {
        try {
            $this->response = $technology->getAction($request, 'sharedAssets');
            $this->message = __('message.shared_asset_fetched_successfully', ['name' => 'Shared Technology']);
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
     *  This is used to get product location data
     *
     * @param Request $request
     * @return void
     */
    public function productLocation(Request $request, Technology $technology)
    {
        try {
            $this->response = $technology->getAction($request, 'productLocation');
            $this->message = __('message.shared_asset_fetched_successfully', ['name' => 'Shared Technology']);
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
     * Business Shared Assets listing api.
     *
     * @param Request $request
     * @param Technology $technology
     * @return \Illuminate\Http\JsonResponse|object
     */
    public function businessSharedAssets(Request $request, Technology $technology)
    {
        try {
            $this->response = $technology->getAction($request, 'businessSharedAssets');
            $this->message = __('message.shared_asset_fetched_successfully', ['name' => 'Shared Technology']);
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
     *  This is used to get partner shared assets
     *
     * @param Request $request
     * @return void
     */
    public function assetLocationData(Request $request, Technology $technology)
    {
        try {
            $this->response = $technology->getAction($request, 'assetLocationData');
            $this->message = __('message.shared_asset_fetched_successfully', ['name' => 'Shared Technology']);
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
     *  get asset data by group name
     *
     * @param Request $request
     * @return void
     */
    public function assetDataByGroup(Request $request, Technology $technology)
    {
        try {
            $this->response = $technology->getAction($request, 'assetDataByGroup');
            $this->message = __('message.shared_asset_fetched_successfully', ['name' => 'Shared Technology']);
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
     *  get asset data by group name
     *
     * @param Request $request
     * @return void
     */
    public function getPratnerBrandsList(Request $request, Technology $technology)
    {
        try {
            $this->response = $technology->getAction($request, 'getPratnerBrandsList');
            $this->message = __('message.brands_fetched_successfully');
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
     *  filter assets data by country state city
     *
     * @param Request $request
     * @return void
     */
    public function getAssetsFilterByStateCityCountry(Request $request, Technology $technology)
    {
        try {
            $this->response = $technology->getAction($request, 'getAssetsFilterByStateCityCountry');
            $this->message = __('message.shared_asset_fetched_successfully', ['name' => 'Shared Technology']);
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
     *  search products shared with manufacturers
     *
     * @param Request $request
     * @return void
     */
    public function searchProductsSharedWithManufacturers(Request $request, Technology $technology)
    {
        try {
            $this->response = $technology->getAction($request, 'searchProductsSharedWithManufacturers');
            $this->message = __('message.shared_asset_fetched_successfully', ['name' => 'Shared Technology']);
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
     *  search tech groups shared with manufacturers
     *
     * @param Request $request
     * @return void
     */
    public function searchTechGroupsSharedWithManufacturers(Request $request, Technology $technology)
    {
        try {
            $this->response = $technology->getAction($request, 'searchTechGroupsSharedWithManufacturers');
            $this->message = __('message.shared_asset_fetched_successfully', ['name' => 'Shared Technology']);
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
     *  get products list on click of tech group along with asset count
     *
     * @param Request $request
     * @return void
     */
    public function getSharedProductsList(Request $request, Technology $technology)
    {
        try {
            $this->response = $technology->getAction($request, 'getSharedProductsList');
            //dd($this->response);
            $this->message = __('message.shared_asset_fetched_successfully', ['name' => 'Shared Technology']);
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
     *  get partner location data
     *
     * @param Request $request
     * @return void
     */
    public function partnerLocationData(Request $request, Technology $technology)
    {
        try {
            $this->response = $technology->getAction($request, 'partnerLocationData');
            $this->message = __('message.shared_asset_fetched_successfully', ['name' => 'Shared Technology']);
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
     *  get partner location data
     *
     * @param Request $request
     * @return void
     */
    public function filterAssetsListByTechGroup(Request $request, Technology $technology)
    {
        try {
            $this->response = $technology->getAction($request, 'filterAssetsListByTechGroup');
            $this->message = __('message.shared_asset_fetched_successfully', ['name' => 'Shared Technology']);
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
     *  child/parent assets link
     *
     * @param Request $request
     * @return void
     */
    public function linkTech(Request $request, Technology $technology)
    {
        try {
            $this->response = $technology->getAction($request, 'linkTech');
            $this->message = __('message.linked_successfully', ['name' => 'Technology']);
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
     * Create Todo
     * @OA\Post (
     *     path="/delink-tech",
     *     tags={"Delink Technology"},
     *     security={{ "apiAuth": {} }},
     *     @OA\RequestBody(
     *         @OA\MediaType(
     *             mediaType="application/json",
     *             @OA\Schema(
     *                 @OA\Property(
     *                      type="object",
     *                      @OA\Property(
     *                          property="ChildId",
     *                          type="integer"
     *                      ),
     *                      @OA\Property(
     *                          property="ItemTechId",
     *                          type="integer"
     *                      )
     *                 ),
     *                 example={
     *                     "ChildId":1140,
     *                     "ItemTechId":1139
     *                }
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
     *                  @OA\Property(
     *                  property="linkedAssetStatus",
     *                  type="boolean",
     *                  example=true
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
    public function delinkTech(Request $request, Technology $technology)
    {
        try {
            $this->response = $technology->getAction($request, 'delinkTech');
            $this->message = __('message.dlinked_successfully', ['name' => 'Technology']);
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
     * Create Todo
     * @OA\Post (
     *     path="/generate-qr",
     *     tags={"Generate Qr"},
     *     security={{ "apiAuth": {} }},
     *     @OA\RequestBody(
     *         @OA\MediaType(
     *             mediaType="application/json",
     *             @OA\Schema(
     *                 @OA\Property(
     *                      type="object",
     *                      @OA\Property(
     *                          property="ItemTechId",
     *                          type="integer"
     *                      )
     *
     *                 ),
     *                 example={
     *                     "ItemTechId":560
     *                }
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
     *                  @OA\Property(
     *                  property="message",
     *                  type="string",
     *                  example="Qr code generated successfully."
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
    public function generateQr(Request $request, Technology $technology)
    {
        try {
            $this->response = $technology->getAction($request, 'generateQr');
            $this->message = __('message.Qr_generated_successfully', ['name' => 'TechnologyQr']);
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

    public function getAssetQr(Request $request, Technology $technology)
    {

        try {
            // validate user if request generated from our site
            $userId = $request->userId;
            $request->merge(['UserId' => $userId]);
            $this->validate($request, ['UserId' => 'exists:User'], ['UserId.exists' => __('message.user_not_found')]);
            return Technology::getAssetQrNew($request);
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * @param Request $request
     * @param Technology $technology
     * @return \Illuminate\Http\JsonResponse|object
     */
    public function scanQr(Request $request, Technology $technology)
    {
        try {
            $this->response = $technology->getAction($request, 'scanQr');
            $this->message = __('message.Qr_fetched_successfully', ['name' => 'getAssetQr']);
            return ($this->response->success) ?
                $this->sendResponse(
                    $this->message,
                    $this->status,
                    ['redirect_url' => $this->response->redirect_url, 'Code' => $this->response->code],
                    $this->executionTime($this->startExecutionTime, $this->calculateTime())
                ) : $this->sendError('invalid Qrcode');
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    public function getItemTechId(Request $request, Technology $technology)
    {
        try {
            $this->response = $technology->getAction($request, 'getItemTechId');
            $this->message = __('message.Qr_fetched_successfully', ['name' => 'getAssetQr']);
            return ($this->response->success) ?
                $this->sendResponse(
                    $this->message,
                    $this->status,
                    ['ItemTechId' => $this->response->ItemTechId],
                    $this->executionTime($this->startExecutionTime, $this->calculateTime())
                ) : $this->sendError('invalid Qrcode');
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * @param Request $request
     * @param Technology $technology
     * @return \Illuminate\Http\JsonResponse|object
     */
    public function getAssetValidate(Request $request, Technology $technology)
    {
        try {
            $this->response = $technology->getAction($request, 'getAssetValidate');
            $this->message = $this->response->message;
            return ($this->response->success) ?
                $this->sendResponse(
                    $this->message,
                    $this->status,
                    ['ItemTechId' => $this->response->ItemTechId],
                    $this->executionTime($this->startExecutionTime, $this->calculateTime())
                ) : $this->sendError($this->message);
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    public function itemtechUpdateMessage(Request $request, Technology $technology)
    {

        try {
            $this->response = $technology->getAction($request, 'updateMessage');
            $this->message = $this->response->message;
            return ($this->response) ?
                $this->sendResponse(
                    $this->message,
                    $this->status,
                    $this->response->data,
                    // ['TechGroupId' => $this->response->TechGroupId],
                    $this->executionTime($this->startExecutionTime, $this->calculateTime())
                ) : $this->sendError($this->message);
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * Show Listing of Technology Group
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse|object
     */
    public function getTechGroupList(Request $request)
    {
        try {
            $res = Technology::getTechGroupList($request);
            if ($res) {
                $message = __('message.tech_group_fetched_successfull');
            } else {
                $message = __('message.no_tech_group_found');
            }
            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => Response::HTTP_OK
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * Show Brands in dropdown order by name
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse|object
     */
    public function getBrandsOrderByName(Request $request)
    {
        try {
            $res = Technology::getBrandsOrderByName($request);
            if ($res) {
                $message = __('message.fetched_successfully', ['name' => 'Brands']);
            } else {
                $message = __('message.not_found', ['name' => 'Brands']);
            }
            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => Response::HTTP_OK
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * Show Products in dropdown order by name
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse|object
     */
    public function getProductsOrderByName(Request $request)
    {
        try {
            $res = Technology::getProductsOrderByName($request);
            if ($res) {
                $message = __('message.fetched_successfully', ['name' => 'Products']);
            } else {
                $message = __('message.not_found', ['name' => 'Products']);
            }
            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => Response::HTTP_OK
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * Update Item Partners (Supplier/Support)
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse|object
     */
    public function getItemPartners(ItemPartners $request)
    {
        try {
            $arr = [];
            if ($request->has('SupplierId')) {
                $arr['SupplierId'] = $request->SupplierId;
            }
            if ($request->has('SupportPartnerId')) {
                $arr['SupportPartnerId'] = $request->SupportPartnerId;
            }
            $res = Technology::getItemPartners($arr, $request->ItemTechId, 'external');
            if ($res) {
                $message = __('message.updated_successfully', ['name' => 'Partners']);
            } else {
                $message = __('message.something_went_wrong');
            }
            return response()->json([
                'data' => $res,
                'message' => $message,
                'status' => Response::HTTP_OK
            ]);
        } catch (\Exception $e) {
            //app('sentry')->captureException($e);
            return $this->apiException($e);
        }
    }

    /**
     * validate product bulk import data
     */
    public function validateBulkProducts(Request $request)
    {
        try {
            $this->response =  Technology::validateBulkProducts($request);
            if (!empty($this->response)) {
                $this->message = __('message.validated_successfully');
            } else {
                $this->message = __('message.invalid_data');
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
     * insert product bulk import data
     */
    public function insertBulkProducts(Request $request)
    {
        try {
            $this->response =  Technology::insertBulkProducts($request);
            $this->message = $this->response['isBulkEdit'] ? __('message.updated_successfully', ['name' => 'Products']) : __('message.created_successfully', ['name' => 'Products']);
            return $this->sendResponse(
                $this->message,
                $this->status,
                $this->response['response'],
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }

    /**
     * load bulk assets for bulk edit
     */
    public function bulkAssets(Request $request, Technology $tech)
    {
        try {
            $this->response =  $tech->bulkAssets($request);
            $this->message = __('message.fetched_successfully', ['name' => 'Technology']);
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
     * sort assets for bulk edit
     * we cannot fetch all data then sort, so we will get ItemTechids from front end and sort it
     */
    public function sortBulkEditTech(Request $request,Technology $tech)
    {
        try {
            $this->response =  $tech->sortAssetsToBulkEdit($request);
            $this->message = __('message.fetched_successfully', ['name' => 'Technology']);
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
     * validate assets for bulk edit
     */
    public function validateEditAssets(Request $request, Technology $tech)
    {
        try {
            $this->response =  $tech->validateEditAssets($request);
            $this->message = __('message.fetched_successfully', ['name' => 'Technology']);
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

    public function getBrandQuery(Request $request) {
        try {
            $client = app('opensearch');

            $model = new BrandProductMaster();
            $indexName = $model->searchableAs();

            $filterArray = [
                [
                    "term" =>  [
                        "ProductStatus.keyword" => "Active"
                    ]
                ],
                [
                    "term" =>  [
                        "TechGroupStatus.keyword" => "Active"
                    ]
                ]
            ];

            if ($request->filled('BrandId')) {
                array_push($filterArray, [
                    "term" => [
                        "BrandId" => $request->BrandId
                    ]
                ]);
            }
            

            if ($request->filled('TechGroupId')) {
                array_push($filterArray, [
                    "term" => [
                        "TechGroupId" => $request->TechGroupId
                    ]
                ]);
            }

            if ($request->filled('TechTypeId')) {
                array_push($filterArray, [
                    "term" => [
                        "TechTypesId" => $request->TechTypeId
                    ]
                ]);
            }

            if ($request->filled('BrandProductId')) {
                array_push($filterArray, [
                    "term" => [
                        "BrandProductId" => $request->BrandProductId
                    ]
                ]);
            }

            $searchQueryArray = [];
            if ($request->filled('SearchInput')) {
                array_push(
                    $searchQueryArray,
                    [
                        "wildcard" => [
                            "ProductId" => [
                                "value" => LAP010,
                                "boost" => 3,
                                "case_insensitive" => true
                            ]
                        ]
                    ],
                    [
                        "wildcard" => [
                            "ProductDescription" => [
                                "value" => LAP010,
                                "boost" => 2,
                                "case_insensitive" => true
                            ]
                        ]
                    ],
                    [
                        "wildcard" => [
                            "ProductFeatures" => [
                                "value" => LAP010,
                                "boost" => 1,
                                "case_insensitive" => true
                            ]
                        ]
                    ]
                );
            }
                        
            $this->response = $client->search([
                    'index' => $indexName,
                    'body' => [
                        'size' => 5,
                        "query" =>  [
                            "bool" =>  [
                                "filter" => $filterArray,
                                "must" => [
                                    [
                                        "bool" =>  [
                                            "should" => $searchQueryArray
                                        ]
                                    ]
                                ]
                            ]
                        ],
                        "sort" => [
                            [
                                "ProductId.keyword" => [
                                    "order" => "asc"
                                ]
                            ]
                        ]
                    ]
                ]);

            $this->message = __('message.fetched_successfully', ['name' => 'Product data']);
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
     * This function is used to update bulk edited assets
     */
    public function updateBulkEditedAssets(Request $request)
    {
        try {
            $data = [];
            foreach ($request->Data as $value) {
                $uploadMessage = (!$value['ValidationError'])
                    ? __('message.upload_success')
                    : __('message.upload_failed');
                if ($value['isEdit'] && !$value['ValidationError']) {
                    $this->response = Technology::updateBulkEditedAssets($value);
                    if (isset($this->response['error']) && $this->response['error']) {
                        $value['ValidationError'] = $this->response['error'];
                        $uploadMessage = __('message.upload_failed');
                    }
                }
                $value['Upload'] = $uploadMessage;
                array_push($data, $value);
            }
            return $this->sendResponse(
                $uploadMessage,
                $this->status,
                $data,
                $this->executionTime($this->startExecutionTime, $this->calculateTime())
            );
        } catch (\Exception $e) {
            return $this->apiException($e);
        }
    }
    public function getProgressBar(Request $request, Technology $technology)
    {
        try {
            $this->response = $technology->getProgressBar($request);
            $this->message = __('message.fetched_successfully', ['name' => 'Progress Bar']);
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
}
