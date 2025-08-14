<?php

namespace App\Services\v1;

use App\Events\v1\ExportFiles;
use App\Jobs\v1\AssetLimitNotification;
use App\Jobs\v1\AssetTriggerJob;
use App\Jobs\v1\CreateItemTechQr;
use App\Jobs\v1\RemoveTechFiles;
use App\Jobs\v1\TechAlert;
use App\Jobs\v1\GetMemberAndPartnerForSharedAssets;
use App\Models\Address\AddressBook as AddressBookModel;
use App\Models\Company\CompanyDomain;
use App\Models\DateFormat;
use App\Models\LocationType as LocationModel;
use App\Models\Technology\ItemTechHierarchy;
use App\Models\Technology\TechGroupHierarchy;
use App\Models\User\UserClientLink as UserClientLinkModel;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use App\Models\Technology\BrandProductMasterView;
use App\Models\Technology\BrandView;
use App\Models\Technology\BrandProductMaster;
use App\Models\Technology\ItemAssigned;
use App\Models\Technology\ItemTechAttributes;
use App\Models\User\User;
use App\Models\Technology\ItemTech;
use App\Models\User\UserClientLink;
use App\Models\Department;
use App\Models\Clients\Client;
use App\Models\LocationType;
use App\Models\Technology\TechAttributes;
use App\Models\Technology\Currency;
use App\Models\Address\AddressBook;
use App\Models\Brand;
use App\Models\Clients\ClientRole;
use App\Models\Company\Company;
use App\Models\Company\CompanyAddress;
use App\Models\Company\CompanyBrand;
use App\Models\Company\CompanyClientLink;
use App\Models\Partner\Partner as PartnerDetails;
use App\Models\Contract\Contract;
use App\Models\Contract\ContractItemTech;
use App\Models\Technology\CostAttributes;
use App\Models\Technology\CostTypeAttribute;
use App\Models\Technology\CostTypeView;
use App\Models\Technology\ItemTechLog;
use App\Models\Technology\PaymentPeriodView;
use App\Models\Technology\PaymentTypeView;
use App\Models\Technology\TechCost;
use App\Models\Technology\TechCostAttribute;
use App\Models\Technology\TechCostItemTechLink;
use App\Models\Technology\TechGroupTechTypeLink;
use App\Models\Technology\TechGroupTypeTechAttrbuteLink;
use App\Models\Technology\TechTypeTechAttributeLink;
use App\Models\Transaction\Subscription;
use DateTime;
use Exception;
use Illuminate\Support\Facades\Redis;
use App\Models\Brand\ClientBrandAddress;
use App\Models\Brand\ClientBrandDomain;
use App\Models\Clients\ClientDeptLink;
use App\Models\Technology\CostType;
use App\Models\Technology\PaymentPeriod;
use App\Models\Technology\PaymentType;
use App\Models\User\UserRole;
use App\Models\Message\Message;
use App\Library\Classes\Qr;
use App\Models\Item\ItemTechQr;
use stdClass;
use App\Library\Resources\Uuid;
use App\Models\Alerts\Alert;
use App\Models\Clients\ClientAlertConfig;
use App\Models\Contract\ContractLocation;
use App\Models\Permission\ClientUserModulePermission;
use App\Models\Technology\BrandProductMasterScreenView;
use App\Models\User\UserRoleLink;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;
class Technology
{
    /**
     * @var object
     */
    public static $query;

    /**
     * @var object|null
     */
    protected $user;
    protected $role;
    protected $response;

    /**
     * @var
     */
    protected $execute;

    /**
     * @var array
     */
    protected $filters = [];

    /**
     * @var string
     */
    protected $brand = '';

    /**
     * @var string
     */
    protected $brandtype = '';

    /**
     * @var string
     */
    protected $client;

    /**
     * @var string
     */
    protected $mode = 'add';

    /**
     * @var
     */
    protected $product_c;

    /**
     * @var
     */
    protected $product_cd;

    /**
     * @var
     */
    protected $product_cf;

    /**
     * @var
     */
    protected $product_cn;

    /**
     * @var
     */
    protected $product_cnd;

    /**
     * @var
     */
    protected $product_cnf;

    /**
     * @var object
     */
    protected $userClientLink;

    /**
     * @var int
     */
    protected $clientId;
    /**
     * @var int
     */
    protected $itemTechId;

    /**
     * @var int
     */
    protected $companyId;

    /**
     * @var string
     */
    protected $groupName = '';

    public function __construct()
    {
        // self::$user = auth('api')->user();
        // self::$user = auth('api')->user();
        $this->Qr = new Qr;
        // $this->shorten = new Shorten();
    }

    // Get brands for dropdown golbal and user added
    public static function getBrands($request)
    {
        try{
            if ($request->All) {
                return DB::table('Brand')->select('BrandName', 'BrandId')
                        ->where('BrandStatus', ACTIVE)
                        ->when($request->LastBrandName, fn ($q) => $q->where('BrandName', '>', $request->LastBrandName), fn ($q) => $q->where('BrandId', '>', 0))
                        ->when($request->SearchInput, fn ($q) => $q->where('BrandName', 'like',"%{$request->SearchInput}%"))
                        ->limit(BrandProductMasterView::PAGE_COUNT)
                        ->orderBy('BrandName', 'ASC')->get();
            } else {
                $client = app('opensearch');

                $indexName = config('scout.opensearch.index');

                $searchQueryArray = [];
                $filterArray = [];
                $ocs = filter_var($request->OCS, FILTER_VALIDATE_BOOLEAN);
                if ($request->SearchInput && $ocs) {
                    $keywords = array_diff(explode(' ', $request->SearchInput), ['Inc', 'Inc.', 'LLC', 'LLC.']);
                    foreach ($keywords as $keyword) {
                        array_push($searchQueryArray,
                            [
                                "match_phrase_prefix" => [
                                    "BrandName" => $keyword
                                ]
                            ]
                        );
                    }
                } elseif ($request->SearchInput) {
                    array_push($searchQueryArray,
                        [
                            "match_phrase_prefix" => [
                                "BrandName" => $request->SearchInput
                            ]
                        ]
                    );
                }

                if ($request->filled('BrandId')) {
                    array_push($filterArray,
                        [
                            "term" =>  [
                                "BrandId" => $request->BrandId
                            ]
                        ]
                    );
                }
                //Get brands after the given last brand name
                $lastBrandName = $request->filled('LastBrandName') ? $request->LastBrandName : "";

                if ($request->filled('TechGroupId')) {
                    array_push($filterArray,
                        [
                            "term" =>  [
                                "TechGroupId" => $request->TechGroupId
                            ]
                        ]
                    );
                }

                if ($request->filled('TechTypesId')) {
                    array_push($filterArray,
                        [
                            "term" =>  [
                                "TechTypesId" => $request->TechTypesId
                            ]
                        ]
                    );
                }

                $aggsParams = [
                    'brands' => [
                        'composite' => [
                            'size' => 20, // size of records in each call
                            'sources' => [
                                [
                                    'BrandName' => [
                                        'terms' => [
                                            'field' => 'BrandName.keyword',
                                            'order' => 'asc' // sort ascending alphabetically
                                        ]
                                    ]
                                ]
                            ],
                            'after' => [
                                'BrandName' => $lastBrandName
                            ]
                        ],
                        'aggs' => [
                            'BrandId' => [
                                'top_hits' => [
                                    'size' => 1,
                                    '_source' => [
                                        'includes' => ['BrandId'] // Merge also the BrandId with the BrandName
                                    ]
                                ]
                            ]
                        ]
                    ]
                ];
                if (count($filterArray) && count($searchQueryArray)) {
                $queryBody = [
                        'size' => 0,
                        "query" =>  [
                            "bool" =>  [
                                // Filtering documents based on certain criteria
                                "filter" => $filterArray,
                                "should" => $searchQueryArray,
                                "minimum_should_match" => 1
                            ]
                        ],
                        "aggs" => $aggsParams
                    ];
                } elseif (count($filterArray) && !count($searchQueryArray)) {
                    $queryBody = [
                        'size' => 0,
                        "query" =>  [
                            "bool" =>  [
                                // Filtering documents based on certain criteria
                                "filter" => $filterArray
                            ]
                        ],
                        "aggs" => $aggsParams
                    ];
                } elseif (!count($filterArray) && count($searchQueryArray)) {
                    $queryBody = [
                        'size' => 0,
                        "query" =>  [
                            "bool" =>  [
                                "should" => $searchQueryArray,
                                "minimum_should_match" => 1
                            ]
                        ],
                        "aggs" => $aggsParams
                    ];
                } elseif (!count($filterArray) && !count($searchQueryArray)) {
                    $queryBody = [
                        'size' => 0,
                        "aggs" => $aggsParams
                    ];
                }

                $response = $client->search([
                        'index' => $indexName,
                        'body' => $queryBody
                    ]);

                $data = [];
                if (!empty($response['aggregations']['brands']['buckets'])) {
                    foreach ($response['aggregations']['brands']['buckets'] as $dataBucket) {
                        $brand = new \stdClass;
                        $brand->BrandName = $dataBucket['key']['BrandName'];
                        $brand->BrandId = $dataBucket['BrandId']['hits']['hits'][0]['_source']['BrandId'];
                        array_push($data, $brand);
                    }
                }
                return $data;
            }
        } catch (\Exception $e) {
             throw new \Exception($e); //NOSONAR //NOSONAR
        }
    }

    public static function viewBrands($user, $request)
    {
        $user = auth('api')->user();
        $user_id = $user->UserId;
        $userClient = UserClientLink::where('UserId', $user_id)->get();
        $client_id = $userClient[0]->ClientId; //clientId

        $sort = getSorting($request->Sort, 'BrandId', 'desc');

        $brand_result = BrandView::when($request->filled('searchTerm'), function ($query) use ($request) {
            $query->where('BrandName', 'LIKE', "%{$request->searchTerm}%");
        })
            ->when(count($request->status) > 0, function ($q) use ($request) {
                $q->whereIn('BrandStatus', $request->status);
            })
            ->when(!$request->listAllBrands, function ($q) use ($client_id) {
                $q->where('ClientId', $client_id);
            })
            ->orderBy($sort['Column'], $sort['Value']);
            $perPageCount = $request->PerPage ? $request->PerPage : User::PAGE_COUNT_10;
        return $request->PerPage
                ? $brand_result->Paginate($perPageCount)
                : $brand_result->get();
    }

    // Add Brand Depreciated method.
    public static function addBrand1($user, $request)
    {
        $user_id = $user->UserId;
        $userClient = UserClientLink::where('UserId', $user_id)->get();
        $client_id = $userClient[0]->ClientId; //clientId
        // add address
        $addAddress = DB::table('AddressBook')->insert(
            array(
                'Country' => $request->get('Country'),
                'StreetAddress1' => $request->get('StreetAddress1'),
                'StreetAddress2' => $request->get('StreetAddress2'),
                'City' => $request->get('City'),
                'State' => $request->get('State'),
                'Zip' => $request->get('Zip')
            )
        );

        $last_add_id = DB::getPdo()->lastInsertId();
        // add brand
        $addBrand = DB::table('Brand')->insert(
            array(
                "AddressBookID" => $last_add_id,
                "BrandName" => $request->get('Name'),
                "ClientID" => $client_id
            )
        );

        return;
    }

    /**
     * @param $request
     * @param $client
     * @param $userId
     * @param $action
     * @return void
     * @throws Exception
     */
    public function getAction($request, $action)
    {
        $this->user = auth('api')->user();
        $this->userClientLink = $this->user ? $this->user->userClientLink : null;
        $this->client = $this->userClientLink ? $this->userClientLink->ClientId : null;
        $this->companyId = $this->client ? $this->userClientLink->CompanyId : null;
        $this->role = $this->companyId ? $this->userClientLink->userClient->RoleId : null;
        switch ($action) {
            case "createOrUpdateBrandAddress":
                $this->response = $this->createOrUpdateAddress($request, $this->client, auth('api')->user()->UserId);
                break;
            case "getAddedAddressList":
                $this->response = $this->getAddedAddressList($request);
                break;
            case "getBrand":
                $this->response = $this->getBrand($request);
                break;
            case "deleteAddress":
                $this->response = $this->deleteAddress($request);
                break;
            case "sharedAssets":
                $this->response = $this->sharedAssets($request);
                break;
            case "productLocation":
                $this->response = $this->productLocation($request);
                break;
            case "assetLocationData":
                $this->response = $this->assetLocationData($request);
                break;
            case "businessSharedAssets":
                $this->response = $this->businessSharedAssets($request);
                break;
            case "assetDataByGroup":
                $this->response = $this->assetDataByGroup($request);
                break;
            case "getAssetsFilterByStateCityCountry":
                $this->response = $this->getAssetsFilterByStateCityCountry($request);
                break;
            case "getPratnerBrandsList":
                $this->response = $this->getPratnerBrandsList($request);
                break;
            case "searchProductsSharedWithManufacturers":
                $this->response = $this->searchProductsSharedWithManufacturers($request);
                break;
            case "searchTechGroupsSharedWithManufacturers":
                $this->response = $this->searchTechGroupsSharedWithManufacturers($request);
                break;
            case "getSharedProductsList":
                $this->response = $this->getSharedProductsList($request);
                break;
            case "partnerLocationData":
                $this->response = $this->partnerLocationData($request);
                break;
            case "filterAssetsListByTechGroup":
                $this->response = $this->filterAssetsListByTechGroup($request);
                break;
            case "getTechnologyPartner":
                $this->response = $this->getTechnologyPartner($request);
                break;
            case "linkTech":
                $this->response = $this->linkTech($request);
                break;
            case "delinkTech":
                $this->response = $this->delinkTech($request);
                break;
            case "generateQr":
                $this->response = $this->generateQr($request);
                break;
            case "getAssetQr":
                $this->response = $this->getAssetQr($request);
                break;
            case 'scanQr':
                $this->response = $this->scanQr($request);
                break;
            case 'getItemTechId':
                $this->response = $this->getItemTechId($request);
                break;
            case 'getAssetValidate':
                $this->response = $this->getAssetValidate($request);
                break;
            case 'getItemTech':
                $this->response = $this->getItemTech($request);
                break;
            case 'updateMessage':
                $this->response = $this->getItemTechUpdateMessage($request);
                break;
            case 'getLocationChangePopup':
                $this->response = $this->getLocationChangePopup($request);
                break;
        }

        return $this->response;
    }

    /**
     * This is used to remove address from brand.
     *
     * @param $request
     * @return mixed
     * @throws Exception
     */
    // pop up for change location of itemtech in active contract
    public static function getLocationChangePopup($request)
    {
        try {
            return ContractItemTech::join('Contract as c', 'c.ContractId', '=', 'ContractItemTech.ContractId')
                ->where('ContractItemTech.ItemTechId', $request)
                ->where('ContractStatusId', Contract::ACTIVE)
                ->pluck('c.ContractIdReference')->toArray();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
    private function deleteAddress($request)
    {
        try {
            return ClientBrandAddress::where(
                    'ClientBrandAddressId',
                    $request->ClientBrandAddressId
                    )->update(['Status' => 'Deleted']);
        } catch (\Exception $e) {
            DB::rollBack();
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * update asset status to active in ItemTech table
     */
    public static function updateAssetStatus($request)
    {
        try {
            return ItemTech::whereIn('ItemTechId', $request->ItemTechId)->update(['ItemTechStatus' => ACTIVE]);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * @param $request
     * @param $client
     * @return void
     */
    private function getBrand($request)
    {
        return Brand::with('domains')->find($request->BrandId);
    }

    //get added addresses
    private function getAddedAddressList($req)
    {
        try {
            return  ClientBrandAddress::join(
                        COMPANYADDRESS_ALIAS,
                        'ca.CompanyAddressId',
                        '=',
                        'ClientBrandAddress.CompanyAddressId'
                    )->join(ADDRESSBOOK_ALIAS, 'ab.AddressBookId', '=', 'ca.AddressBookId')
                ->when($req->filled('SearchInput'), fn ($q) => $q->where('ab.Country', $req->SearchInput))
                ->where('BrandId', $req->BrandId)
                ->where('ClientBrandAddress.Status', '<>', 'Deleted')
                ->paginate(ClientBrandAddress::PAGE_COUNT)->toArray();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * create parent method to create partner address
     */
    private function createOrUpdateAddress($request, $client, $userId, $companyRequestId = null, $brandRequestId = null)
    {
        $counter = ClientBrandAddress::where('CompanyAddressId', $request->CompanyAddressId)->where('ClientId', $client)
            ->where('BrandId', $request->Id)
            ->where('Status', 'Active')
            ->get()->count();

        if ($counter > 0 && $request->AddressAction == 'Add') {
            return (object) ['message' => 'Address already exist.', 'success' => false];
        }

        if ($request->CompanyAddressId != null) {
            $companyAddress = CompanyAddress::where('CompanyAddressId', $request->CompanyAddressId)->get();
            if ($companyAddress->count() > 0 && $companyAddress[0]->ClientIdAddedBy != $client) {
                return (object) ['message' => 'You are unauthorized to update this address.', 'success' => false];
            }
        }

        try {
            DB::beginTransaction();
            $companyId = (!empty($request->CompanyId)) ? $request->CompanyId : $companyRequestId;
            $this->response['Address'] = $this->createOrUpdateBrandAddress(
                                        $request,
                                        $companyId,
                                        $client,
                                        $userId,
                                        $brandRequestId
                                        )
                                        ['Address'];
            DB::commit();
            return $this->response;
        } catch (\Exception $e) {
            DB::rollBack();
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * create partner address in PartnerAddress table
     *
     */
    private function createOrUpdateBrandAddress($request, $companyId, $client, $userId, $brandRequestId = null)
    {
        try {
            $addressCreated = $this->createOrUpdateCompanyAddress($request, $companyId, $client, $userId);
            $companyAddressId = gettype($addressCreated) == 'string'
                                ? $addressCreated
                                : $addressCreated->CompanyAddressId;

            if (!$request->Id && !$brandRequestId) {
                $this->companyAddressId = $companyAddressId;
                return $this->companyAddressId;
            } else {
                $brandId = !empty($request->Id) ? $request->Id : $brandRequestId;
                $counter = ClientBrandAddress::where('CompanyAddressId', $companyAddressId)
                            ->where('ClientId', $client)
                            ->where('BrandId', $brandId)
                            ->get();
                if ($counter->count() > 0) {
                    $clientbrandAddressId = ClientBrandAddress::find($counter[0]->ClientBrandAddressId);
                    $clientbrandAddressId->Status = 'Active';
                    $clientbrandAddressId->save();
                    $this->response['Address'] = $clientbrandAddressId;
                } else {
                    $this->response['Address'] = ClientBrandAddress::updateOrCreate([
                        'CompanyAddressId' => $companyAddressId,
                        'ClientId' => $client,
                        'BrandId' => $brandId,
                        'Status' => 'Active'
                    ]);
                }
                return $this->response;
            }
        } catch (\Exception $e) {
            DB::rollBack();
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * @param $request
     * @param $companyId
     * @param $client
     * @param $userId
     * @return mixed
     * @throws Exception
     */
    private function createOrUpdateCompanyAddress($request, $companyId, $client, $userId)
    {
        try {
            $addressBookIds = CompanyAddress::where('CompanyId', $companyId);
            $addressBookIds = $request->AddressAction == 'Add' ? $addressBookIds->pluck('AddressBookId') :
                $addressBookIds->where('CompanyAddressId', '<>', $request->CompanyAddressId)->pluck('AddressBookId');
            $addressBook = AddressBookModel::whereIn('AddressBookId', $addressBookIds)->where([
                'Country' => $request->Country,
                'StreetAddress1'  => $request->StreetAddress1,
                'StreetAddress2'  => $request->StreetAddress2,
                'City'  => $request->City,
                'State' => $request->State,
                "Zip" => $request->Zip,
                'LocationReference' => '' // cannot keep locationreference null
            ])->first();
            if (!$request->CompanyAddressId && !$addressBook) {
                $addressBook = AddressBookModel::create([
                    'Country' => $request->Country,
                    'StreetAddress1'  => !empty($request->StreetAddress1) ? $request->StreetAddress1 : null,
                    'StreetAddress2'  => !empty($request->StreetAddress2) ? $request->StreetAddress2 :  null,
                    'City'  => !empty($request->City) ? $request->City : null,
                    'State' => !empty($request->State) ? $request->State : null,
                    "Zip" => !empty($request->Zip) ? $request->Zip : null,
                    'UserId' => $userId,
                    'LocationReference' => '' // cannot keep locationreference null
                ]);
                $addressId = $addressBook->AddressBookId;
            } elseif ($request->CompanyAddressId && $request->AddressAction == 'Edit') {
                $checkCanEdit = CompanyAddress::find($request->CompanyAddressId);
                $addressId = $checkCanEdit->AddressBookId;
                if ($checkCanEdit->ClientIdAddedBy != $client) {
                    DB::rollBack();
                    throw new \Exception(__('message.cannot_edit_address')); //NOSONAR
                } else {
                    $addressBook = AddressBookModel::where('AddressBookId', $addressId)->update([
                        'Country' => $request->Country,
                        'StreetAddress1'  => $request->StreetAddress1,
                        'StreetAddress2'  => $request->StreetAddress2,
                        'City'  => $request->City,
                        'State' => $request->State,
                        "Zip" => $request->Zip,
                        'LocationReference' => '' // cannot keep locationreference null
                    ]);
                }
            }
            $addressId = $addressId ?? $addressBook->AddressBookId ??
                CompanyAddress::find($request->CompanyAddressId)->AddressBookId;
            return   CompanyAddress::updateOrCreate([
                'CompanyId' => $companyId,
                'AddressBookId' => $addressId,
                'AddressTypeId' => AddressBookModel::OFFICE_ADR
            ], [
                'ClientIdAddedBy' =>  $client,
                'CompanyAddressStatus' => CompanyDomain::ACTIVE,
                'CreatedBy' => $userId,
                'UpdatedBy'  => $userId,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * This method used to add new brand with New UI.
     *
     * @param $request
     * @return void
     */
    public  function addBrand($request)
    {
        try {
            $this->mode = ($request->mode == 'update') ? $request->mode : $this->mode;
            return ($this->mode != 'update') ? $this->addBrandQuery($request) : $this->updateBrandQuery($request);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * @param $request
     * @return bool|object|void|null
     */
    private function addBrandQuery($request)
    {
        try {
            $this->client = auth('api')->user()->userClientLink->ClientId;
            // check for brand name exist.
            $exist = $this->isBrandExist($request);
            if (!$exist->success)
                return $exist;
            // check for is companyname and domain exist.
            $company = $this->isCompanyExist($request);
            return ($company['domain'] > 0) ? $this->linkCompany($request) : $this->addNewBrandCompany($request);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * @param $request
     * @return void
     */
    private function updateBrandQuery($request)
    {
        try {
            $this->client = auth('api')->user()->userClientLink->ClientId;

            if ($request->BrandId) {
                return $this->checkSameRequest($request);
            }
            return (object)
            [
                'success' => false, 'message' => 'Invalid BrandId parsed.',
                'response' => ['brandId' => $request->BrandId]
            ];
            // check for is companyname and domain exist.
            //$company = $this->isCompanyExist($request);
            //return ($company['domain'] > 0) ? $this->linkCompany($request) : $this->addNewBrandCompany($request);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * @param $request
     * @return void
     */
    private function checkSameRequest($request)
    {
        try {
            $brand = Brand::find($request->BrandId);
            return ($brand->BrandName == $request->Name) ?
                $this->checkForDomainUpdate($request) : $this->updateBrandName($request);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    private function checkForDomainUpdate($request)
    {
        try {
            $domainCount = sizeof($request->Domain);

            foreach ($request->Domain as $domain) {
                $companyDomain = CompanyDomain::where('CompanyDomainName', $domain)->get();
                $company = CompanyBrand::where('BrandId', $request->BrandId)->first();
                ClientBrandDomain::where('BrandId', $request->BrandId)
                    ->whereIn('CompanyDomainId', $request->DeletedCompanyDomainId)
                    ->update(['Status' => 'Deleted']);
                // check for linked domains
                if ($companyDomain->count() > 0) {
                    $countDomainIds = ClientBrandDomain::where('BrandId', $request->BrandId)
                        ->where('CompanyDomainId', $companyDomain[0]->CompanyDomainId)
                        ->get();

                    if ($countDomainIds->count() < 1) {
                        ClientBrandDomain::create([
                            'ClientId' => $this->client,
                            'BrandId' => $request->BrandId,
                            'CompanyDomainId' => $companyDomain[0]->CompanyDomainId,
                            'Status' => 'Active'
                        ]);
                    } else {
                        $updateDomain = ClientBrandDomain::find($countDomainIds[0]->ClientBrandDomainId);
                        $updateDomain->Status = 'Active';
                        $updateDomain->save();
                    }
                } else {
                    $brand = Brand::find($request->BrandId);
                    $this->addCompanyNewDomain($domain, $company->CompanyId, $brand);
                }
            }
            return (object) [
                'success' => true, 'message' => 'Brand Updated Successfully.',
                'response' => ['brandId' => $request->BrandId, 'companyId' => $company->CompanyId]
            ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    private function updateBrandName($request)
    {
        try {
            $counter = Brand::where('BrandId', '<>', $request->BrandId)
                        ->where('BrandName', $request->Name)
                        ->get()
                        ->count();
            if ($counter > 0) {
                return (object) [
                    'success' => false,
                    'code' => 422,
                    'Name' => $request->Name,
                    'response' => ['brandId' => $request->BrandId]
                ];
            } else {
                $company = $this->isCompanyExist($request);
                return ($company['domain'] > 0) ? $this->linkCompany($request) : $this->addNewBrandCompany($request);
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }


    /**
     *
     * @param $request
     * @return array|void
     */
    private function addNewBrandCompany($request)
    {
        try {
            $domain = trimDomain($request->Domain);
            $companycount = CompanyDomain::whereIn('CompanyDomainName', $domain)->get();
            if ($companycount->count() < 1) {
                $brand = $this->addBrandCompanyQuery($request);
                $company = $this->createCompany($request);
                $this->createCompanyBrand($brand, $company);
                $this->addCompanyDomain($domain, $brand, $company->CompanyId);
                $this->createOrUpdateAddress(
                    $request,
                    $this->client,
                    auth('api')->user()->UserId,
                    $company->CompanyId,
                    $brand->BrandId
                );
                return (object) [
                    'success' => true, 'message' => 'Brand created successfully.',
                    'response' => ['companyId' => $company->CompanyId, 'brandId' => $brand->BrandId]
                ];
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * @param $request
     * @return mixed
     */
    private function createCompany($request)
    {
        try {
            return Company::create([
                'CompanyName' => $request->Name,
                'ClientId' => $this->client,
                'CompanyStatus' => 'Active'
            ]);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * @param $request
     * @return object
     */
    private function linkCompany($request)
    {
        try {
            $domain = trimDomain($request->Domain);
            $company = CompanyDomain::whereIn('CompanyDomainName', $domain)->get();
            $brand =  $this->addBrandCompanyQuery($request, $company[0]->CompanyId);
            if (!$request->BrandId) {
                $this->createCompanyBrand($brand, $company);
                $this->addCompanyDomain($domain, $brand, $company[0]->CompanyId);
                $this->createOrUpdateAddress(
                    $request,
                    $this->client,
                    auth('api')->user()->UserId,
                    $company[0]->CompanyId,
                    $brand->BrandId
                );
            }
            $message = ($request->BrandId) ? 'Brand updated successfully.' : 'Brand created successfully.';
            return (object) [
                'success' => true, 'message' => $message,
                'response' =>  ['companyId' => $company[0]->CompanyId, 'brandId' => $brand->BrandId]
            ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * @param $brand
     * @param $company
     * @return mixed
     */
    private function createCompanyBrand($brand, $company)
    {
        try {
            $companyId = !empty($company->CompanyId) ?  $company->CompanyId : $company[0]->CompanyId;
            return CompanyBrand::updateOrCreate(
                [
                    'BrandId' => $brand->BrandId,
                    'CompanyId' => $companyId,
                ],[
                    'CompanyBrandStatus' => 'Active'
                ]
            );
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * @param $domains
     * @param $companyId
     * @return void
     */
    private function addCompanyDomain($domains, $brand, $companyId = null)
    {
        try {
            $domainIds = [];
            foreach ($domains as $domain) {
                $companyDomain = CompanyDomain::where('CompanyDomainName', $domain)->get();
                $companyId = ($companyId != null) ? $companyId : $companyDomain[0]->CompanyId;
                if ($companyDomain->count() < 1) {
                    $domains = CompanyDomain::create([
                        'CompanyId' => $companyId,
                        'CompanyDomainName' => $domain,
                        'ClientIdAddedBy' => $this->client,
                        'CompanyDomainStatus' => 'Active'
                    ]);
                    $domainIds[] = $domains->CompanyDomainId;
                } else {
                    $domainIds[] = $companyDomain[0]->CompanyDomainId;
                }
            }
            $this->clientBrandDomain($domainIds, $brand);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    private function addCompanyNewDomain($domain, $brand, $companyId = null)
    {
        try {
            $domainIds = [];
            $companyDomain = CompanyDomain::where('CompanyDomainName', $domain)->get();
            $companyId = ($companyId != null) ? $companyId : $companyDomain[0]->ComapnyId;
            if ($companyDomain->count() < 1) {
                $domains = CompanyDomain::create([
                    'CompanyId' => $companyId,
                    'CompanyDomainName' => $domain,
                    'ClientIdAddedBy' => $this->client,
                    'CompanyDomainStatus' => 'Active'
                ]);
                $domainIds[] = $domains->CompanyDomainId;
            } else {
                $domainIds[] = $companyDomain[0]->CompanyDomainId;
            }
            $this->clientBrandDomain($domainIds, $brand);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * @param $domainIds
     * @param $brand
     * @return void
     */
    private function clientBrandDomain($domainIds, $brand)
    {
        try {
            foreach ($domainIds as $domainId) {
                $compandyBrandAddressDomain = ClientBrandDomain::where('BrandId', $brand->BrandId)
                    ->where('ClientId', $this->client)
                    ->where('CompanyDomainId', $domainId)
                    ->get();
                if ($compandyBrandAddressDomain->count() < 1) {
                    ClientBrandDomain::create([
                        'ClientId' => $this->client,
                        'BrandId' => $brand->BrandId,
                        'CompanyDomainId' => $domainId,
                        'Status' => 'Active'
                    ]);
                } else {
                    ClientBrandDomain::updateOrCreate([
                            'ClientId' => $this->client,
                            'BrandId' => $brand->BrandId,
                            'CompanyDomainId' => $domainId,
                        ],
                        [
                            'Status' => 'Active'
                        ]
                    );
                }
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     *  This used to add brand company
     * @param $request
     * @param $companyId
     * @return mixed
     */
    private function addBrandCompanyQuery($request)
    {
        try {
            if ($request->BrandId && $request->mode == 'update') {
                $brand = Brand::find($request->BrandId);
                $brand->BrandName = $request->Name;
                $brand->save();
                return $brand;
            }
            return Brand::updateOrCreate([
                'BrandName' => $request->Name,
            ],[
                'ClientId' => $this->client,
                'BrandStatus' => 'Active'
            ]);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     *  This is used to check Company Exist
     *
     * @param $request
     * @return mixed
     */
    private function isCompanyExist($request)
    {
        try {
            $domaincount = $this->isCompanyDomainExist($request);
            return array('domain' => $domaincount);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * This used to check Domian exist.
     *
     * @param $request
     * @param $companyId
     * @return mixed
     */
    private function isCompanyDomainExist($request)
    {
        try {
            $count = CompanyDomain::whereIn('CompanyDomainName', trimDomain($request->Domain))->get();
            return  $count->count();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * This used to check brand exist or not.
     *
     * @param $request
     * @return bool|object
     */
    private function isBrandExist($request)
    {
        try {
            $counter = Brand::where(['BrandName' => $request->Name])
                        ->where('BrandStatus', '<>', Brand::DELETED)
                        ->get()
                        ->count();
            if ($counter != 0) {
                return (object) array('success' => false, 'code' => 422, 'name' => $request->Name);
            }
            return (object) array('success' => true, 'code' => 200, 'name' => $request->Name);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    // fuzzy search for brand global list
    public static function searchingBrand($request)
    {
        try {
            $searchTerm = $request->get('searchTerm');
            $getBrand = BrandView::where('BrandName', 'LIKE', "%{$searchTerm}%")->orderBy('BrandName', 'ASC')
                ->limit(BrandProductMasterView::PAGE_COUNT)
                ->get();

            return $getBrand;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    // fuzzy search by exact brand name
    public static function searchingBrandByName($user, $request)
    {
        try {
            $user_id = $user->UserId;
            $userClient = UserClientLink::where('UserId', $user_id)->get();
            $client_id = $userClient[0]->ClientId; //clientId

            $searchTerm = $request->get('searchTerm');
            $getBrand = BrandView::where('BrandName', 'LIKE', $searchTerm)->orderBy('BrandName', 'ASC')->get();

            return $getBrand;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    // fuzzy search by exact brand name
    public static function searchingProductByName($request)
    {
        try {
            $searchTerm = $request->get('searchTerm');
            return BrandProductMasterView::where('ProductId', 'LIKE', "{$searchTerm}%")
                ->where('ProductStatus', BrandProductMasterView::ACTIVE)
                ->where('TechGroupStatus', '<>', BrandProductMasterView::DELETED)
                ->select('ProductId')
                ->orderBy('ProductId', 'ASC')
                ->limit(BrandProductMasterView::PAGE_COUNT)
                ->get();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }


    // Update brand
    public static function updateBrand($user, $request)
    {
        try {
            $brand_record = Brand::where('BrandID', $request->BrandID)
                                    ->where('ClientID', $user->userClientLink->ClientId)->get();

            // get address of the brand
            $addressId = $brand_record[0]->AddressBookId;

            $updateAddress = AddressBook::updateOrCreate(
                ['AddressBookId' => $addressId],
                $request->except('BrandID', 'Name')
            );
            Brand::where('BrandID', $request->BrandID)
                    ->update([
                        "BrandName" => $request->Name,
                        'AddressBookId' => gettype($updateAddress) == 'object' ?
                        $updateAddress->AddressBookId : $updateAddress
                    ]);

            return;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    // Get brand by ID
    public static function getBrandByID($request)
    {
        try {
            return BrandView::where('BrandID', $request->brand_id)->get();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    // Get products for dropdown
    public static function getBrandProducts($request)
    {
        try {
            if ($request->Paginate == 'Paginate') {
                $brand_products = BrandProductMasterView::where('ProductStatus', BrandProductMasterView::ACTIVE)
                    ->where('TechGroupStatus', '<>', BrandProductMasterView::DELETED)
                    ->when($request->SearchInput,
                            fn ($q) => $q->where('ProductId', 'like', "%{$request->SearchInput}%")
                            )
                    ->paginate(BrandView::PAGE_COUNT);
            } else {
                $brand_products = BrandProductMasterView::where('ProductStatus', BrandProductMasterView::ACTIVE)
                    ->where('TechGroupStatus', '<>', BrandProductMasterView::DELETED)
                    ->orderBy('ProductId', 'asc')
                    ->limit(BrandProductMasterView::PAGE_COUNT)->get();
            }
            return $brand_products;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * deactivate/remove brand if brand is added by me or used only by me
     *
     * @return bool
     */
    public static function deactivateOrRemoveBrand($request): bool
    {
        try {
            return Brand::where('BrandId', $request->BrandId)->update(['BrandStatus' => $request->Type]);
        } catch (\Exception $e) {
             throw new \Exception($e); //NOSONAR //NOSONAR
        }
    }

    /**
     * deactivate/remove product if brand is added by me or used only by me
     *
     * @return bool
     */
    public static function deactivateOrRemoveProduct($request): bool
    {
        try {
            $response = false;
            $product = BrandProductMaster::find($request->BrandProductId);
            if ($product) {
                $product->ProductStatus = $request->Type;
                $response = $product->save();
                }
            return $response;
        } catch (\Exception $e) {
             throw new \Exception($e); //NOSONAR //NOSONAR
        }
    }

    // fuzzy search for brand global list
    public static function searchingProduct($request)
    {
        try {
            $searchTerm = $request->get('searchTerm');
            return BrandProductMasterView::where('ProductId', 'LIKE', "%{$searchTerm}%")->orderBy('ProductId', 'ASC')
                    ->where('TechGroupStatus', '<>', BrandProductMasterView::DELETED)
                    ->where('ProductStatus', BrandProductMasterView::ACTIVE)
                    ->limit(BrandProductMasterView::PAGE_COUNT)
                    ->get();
        } catch (\Exception $e) {
             throw new \Exception($e); //NOSONAR
        }
    }

    // view products add by specific user
    public static function viewProducts($req)
    {
        try {
            $sort = getSorting($req->Sort, 'BrandProductId', 'desc');
            $clientId = auth('api')->user()->userClientLink->ClientId;
            return DB::query()->fromSub(function ($query) use ($req, $sort, $clientId){
                $query->selectRaw('
                        ProductId,
                        BrandProductMaster.BrandProductId,
                        COUNT(CASE WHEN it.ClientId <> ? AND it.ItemTechStatus <> ?
                                THEN it.ItemTechId ELSE NULL END) AS ItemTechCount', [$clientId, ItemTech::DELETED])
                        ->from('BrandProductMaster')
                        ->join('TechGroup as tg', 'tg.TechGroupId', 'BrandProductMaster.TechGroupId')
                        ->join('Brand as b', 'b.BrandId', 'BrandProductMaster.BrandId')
                        ->leftJoin('ItemTech as it', 'it.BrandProductId', 'BrandProductMaster.BrandProductId')
                        ->when($req->filled('searchTerm'),
                                fn ($q) => $q->where(fn($q) => $q->where('ProductId', 'LIKE', "%{$req->searchTerm}%")
                                ->orWhere('ProductDescription', 'LIKE', "%{$req->searchTerm}%")))
                        ->when(count($req->status) > 0, fn ($q) => $q->whereIn('ProductStatus', $req->status))
                        ->when(count($req->brandId) > 0,
                                fn ($q) => $q->whereIn(
                                            'BrandProductMaster.BrandId', $req->brandId
                                            )
                                        )
                        ->when(count($req->techGroupId) > 0,
                                fn ($q) => $q->whereIn(
                                                        'BrandProductMaster.TechGroupId', $req->techGroupId
                                                    )
                            )
                        ->where('ProductStatus', '<>', BrandProductMasterView::DELETED)
                        ->when($clientId != ADMIN_CLIENT_ID,
                                fn($q) => $q->where('BrandProductMaster.ClientId',
                                $clientId)
                                )
                        ->orderBy($sort['Column'], $sort['Value'])
                        ->groupByRaw('1,2')
                        ->skip(($req->page - 1) * $req->PerPage)->take($req->PerPage);
            }, 't1')->join('v_BrandProductMaster as b','b.BrandProductId','=','t1.BrandProductId')
            ->selectRaw('*, ItemTechCount > 0 AS IsUsed')->get();

        } catch (\Exception $e) {
             throw new \Exception($e); //NOSONAR
        }
    }

    /**
     *
     */
    public static function countProducts($req)
    {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            if ($clientId == ADMIN_CLIENT_ID &&
                !$req->searchTerm && !count($req->status) &&
                !count($req->brandId) &&
                !count($req->techGroupId)
            ) {
                return BrandProductMaster::count('BrandProductId') -
                        BrandProductMaster::where('ProductStatus', ItemTech::DELETED)
                        ->count('BrandProductId');
            }
            return BrandProductMaster::when($clientId != ADMIN_CLIENT_ID,
                    fn ($q) => $q->where('BrandProductMaster.ClientId', $clientId)
                    )
                ->when($req->filled('searchTerm'),
                    fn ($q) => $q->where(fn ($q) => $q->where('ProductId', 'LIKE', "%{$req->searchTerm}%")
                    ->orWhere('ProductDescription', 'LIKE', "%{$req->searchTerm}%")))
                ->when(count($req->status) > 0, fn ($q) => $q->whereIn('ProductStatus', $req->status))
                ->when(count($req->brandId) > 0, fn ($q) => $q->whereIn('BrandId', $req->brandId))
                ->when(count($req->techGroupId) > 0,
                        fn ($q) => $q->whereIn('BrandProductMaster.TechGroupId',
                        $req->techGroupId))
                ->where('ProductStatus', '<>', BrandProductMasterView::DELETED)
                ->join('TechGroup as tg', 'tg.TechGroupId', 'BrandProductMaster.TechGroupId')
                ->count();
        } catch (\Exception $e) {
             throw new \Exception($e); //NOSONAR
        }
    }

    // Get TechGroups
    public static function getTechGroups($request)
    {
        try {
            $groupD = array();
            if ($request->dropDown) {
                return DB::table('TechGroup')
                    ->select('GroupName', 'TechGroupId')
                    ->orderBy('GroupName', 'ASC')
                    ->when($request->searchName, fn ($q) => $q->where('GroupName', 'like', "%{$request->searchName}%"))
                    ->paginate($request->PerPage ? $request->PerPage : User::PAGE_COUNT_10);
            } else {
                $brandId = $request->BrandId;
                $techTypeId = $request->TechTypesId;
                $tech_groups = DB::table('v_screen_1')
                                ->where(function ($query) use ($request) {
                                    if ($request->IsTechGroupDeleted) {
                                        $query->where(function ($subQuery) use ($request) {
                                            $subQuery->where('TechGroupId', $request->TechGroupId)
                                                     ->where('Status', '<>', ItemTech::ACTIVE);
                                        })->orWhere('Status', 'Active');
                                    } else {
                                        // By default, select TechGroups with "Active" status
                                        $query->where('Status', 'Active');
                                    }
                                })
                                ->orderBy('Technology Groups', 'asc')
                                ->get();
                $parentTechGroups = $tech_groups->where('ParentGroupName', '');

                // Create a dictionary to store groups by their parent group name
                $groupsByParent = [];
                foreach ($tech_groups as $group) {
                    $group->children = []; // Initialize children array
                    $groupsByParent[$group->ParentGroupName][] = $group;
                }

                foreach ($parentTechGroups as $group) {
                    $groupData = array();
                    if ($brandId || $techTypeId) {
                        $checkProduct = self::checkProductCreated($brandId, $techTypeId, $group->{'TechGroupId'});
                        if ($checkProduct) {
                            $groupData['title'] = $group->{'Technology Groups'};
                            $groupData['key'] = $group->{'TechGroupId'};
                            $res = static::buildChildrenTree(
                                $group,
                                $groupsByParent,
                                $brandId,
                                $techTypeId
                            );
                            if (count($res)) {
                                $groupData['children'] = $res;
                            } else {
                                $groupData['isLeaf'] = true;
                            }
                        } else {
                            $res = static::buildChildrenTree(
                                $group,
                                $groupsByParent,
                                $brandId,
                                $techTypeId
                            );
                            $groupData = count($res) ? $res : null;
                        }
                    } else {
                        $groupData['title'] = $group->{'Technology Groups'};
                        $groupData['key'] = $group->{'TechGroupId'};
                        $res = static::buildChildrenTree(
                            $group,
                            $groupsByParent,
                            $brandId,
                            $techTypeId
                        );
                        if (count($res)) {
                            $groupData['children'] = $res;
                        } else {
                            $groupData['isLeaf'] = true;
                        }
                    }
                    if ($groupData) {
                        if (array_key_exists('title', $groupData)) {
                            array_push($groupD, $groupData);
                        } else {
                            $groupD = array_merge($groupD, [...$groupData]);
                        }
                    }
                }
            }
            return $groupD;
        } catch (\Exception $e) {
             throw new \Exception($e); //NOSONAR
        }
    }

    // Helper function to build children tree recursively
    private static function buildChildrenTree($group, &$groupsByParent, $brandId, $techTypeId)
    {
        $children = $groupsByParent[$group->{'Technology Groups'}] ?? [];
        $groupData = array();
        foreach ($children as $child) {
            $groupItem = array();
            if ($brandId || $techTypeId) {
                $checkProduct = self::checkProductCreated($brandId, $techTypeId, $child->{'TechGroupId'});
                if ($checkProduct) {
                    $groupItem['title'] = $child->{'Technology Groups'};
                    $groupItem['key'] = $child->{'TechGroupId'};
                    $res = static::buildChildrenTree($child,
                                    $groupsByParent,
                                    $brandId,
                                    $techTypeId
                                );
                    if (count($res)) {
                        $groupItem['children'] = $res;
                    } else {
                        $groupItem['isLeaf'] = true;
                    }
                } else {
                    $res = static::buildChildrenTree(
                                $child,
                                $groupsByParent,
                                $brandId,
                                $techTypeId
                            );
                    $groupItem = count($res) ? $res : null;
                }
            } else {
                $groupItem['title'] = $child->{'Technology Groups'};
                $groupItem['key'] = $child->{'TechGroupId'};
                $res = static::buildChildrenTree(
                            $child,
                            $groupsByParent,
                            $brandId,
                            $techTypeId
                        );
                if (count($res)) {
                    $groupItem['children'] = $res;
                } else {
                    $groupItem['isLeaf'] = true;
                }
            }
            if ($groupItem) {
                if (array_key_exists('title', $groupItem)) {
                    array_push($groupData, $groupItem);
                } else {
                    $groupData = array_merge($groupData, [...$groupItem]);
                }
            }
        }
        return $groupData;
    }

    private static function checkProductCreated($brandId, $techTypeId, $techGroupId)
    {
        $client = app('opensearch');

        $indexName = config('scout.opensearch.index');

        $filterArray = [
            [
                "term" =>  [
                    "ProductStatus.keyword" => "Active"
                ]
            ],
            [
                "term" =>  [
                    "TechGroupId" => $techGroupId
                ]
            ]
        ];

        if ($brandId) {
            array_push($filterArray,
                [
                    "term" =>  [
                        "BrandId" => $brandId
                    ]
                ]
            );
        }

        if ($techTypeId) {
            array_push($filterArray,
                [
                    "term" =>  [
                        "TechTypesId" => $techTypeId
                    ]
                ]
            );
        }

        $queryBody = [
            'from' => 0, // Starting position for the search results
            'size' => 10, // Number of records to return per page
            "query" =>  [
                "bool" =>  [
                    // Filtering documents based on certain criteria
                    "filter" => $filterArray,
                ]
            ]
        ];

        $response = $client->search([
                    'index' => $indexName,
                    'body' => $queryBody
                ]);

        if (!empty($response['hits']['hits'])) {
            return true;
        }
        return false;
    }

    // Get TechTypes
    public static function getTechTypes($request)
    {
        try {
            if ($request->TechGroupId || $request->BrandId) {
                return DB::table('TechTypes as tt')
                    ->leftJoin(BRAND_PRODUCT_MASTER_ALIAS, 'bpm.TechTypesId', '=', 'tt.TechTypesId')
                    ->when($request->TechGroupId, fn ($q) => $q->where('bpm.TechGroupId', $request->TechGroupId))
                    ->when($request->BrandId, fn ($q) => $q->where('bpm.BrandId', $request->BrandId))
                    ->select('tt.TechType', 'tt.TechTypesId')
                    ->distinct()
                    ->orderBy('tt.TechType', 'asc')
                    ->get()->toArray();
            }
            return DB::table('TechTypes')->get();
        } catch (\Exception $e) {
             throw new \Exception($e); //NOSONAR
        }
    }

    // add product
    public static function addUpdateProduct($request)
    {
        try {
            DB::beginTransaction();
            $client_id = auth('api')->user()->userClientLink->ClientId; //clientId
            $brandProductData = [
                "ClientId" => $client_id,
                "BrandId" => $request->get('BrandId'),
                "ProductId" => $request->get("ProductName"),
                "TechGroupId" => $request->get('TechGroupId'),
                "TechTypesId" => $request->get('TechTypesId'),
                "ProductDescription" => $request->get('ProductDescription'),
                "ProductFeatures" => $request->get('ProductFeatures'),
                "ProductStatus" => $request->get('ProductStatus')
            ];
            $existBrandProduct = BrandProductMaster::where(
                                    [
                                        'BrandId' => $request->get('BrandId'),
                                        'ProductId' => $request->get("ProductName"),
                                        'ProductStatus' => BrandProductMaster::DELETED
                                ])->first();
            if ($existBrandProduct) {
                $request->merge(['BrandProductId' => $existBrandProduct->BrandProductId]);
            }
            $product = BrandProductMaster::find($request->BrandProductId);
            if ($product) {
                if ($client_id != ADMIN_CLIENT_ID) {
                    $brandProductId = BrandProductMaster::updateOrCreate(
                                        ['BrandProductId' => $request->BrandProductId],
                                        $brandProductData
                                    );
                } else {
                    $brandProductData = array_filter($brandProductData, function($key) {
                        return $key != 'ClientId';
                    }, ARRAY_FILTER_USE_KEY);
                    $brandProductId = BrandProductMaster::updateOrCreate(
                                        ['BrandProductId' => $request->BrandProductId],
                                        $brandProductData
                                    );
                }
            } else {
                $brandProductId = BrandProductMaster::create($brandProductData);
            }

            //get itemTech data befor update
            $updateItem = ItemTech::where('BrandProductId', $request->BrandProductId)
                ->leftJoin('TechCostItemTechLink', 'TechCostItemTechLink.ItemTechId', '=', 'ItemTech.ItemTechId')
                ->leftJoin('TechCost as tc', 'tc.TechCostId', '=', 'TechCostItemTechLink.TechCostId')
                ->selectRaw('tc.*, ItemTech.*')
                ->get();

            //update ItemTech Table to update technology detail
            $itemTech = ItemTech::where('BrandProductId', $request->BrandProductId);
            if ($request->TechGroupId && $request->TechTypesId && !$request->LifeCycleStatusId) {
                $itemTech->update(['BrandId' => $request->BrandId, 'TechGroupId' => $request->TechGroupId]);
            } elseif ($request->TechTypesId && $request->LifeCycleStatusId) {
                $itemTech->update(
                                [
                                    'BrandId' => $request->BrandId,
                                    'TechGroupId' => $request->TechGroupId,
                                    'TechTypesId' => $request->TechTypesId,
                                    'LifeCycleStatusId' => $request->LifeCycleStatusId
                                ]);
            }

            // find costtype according to selected techtype
            $costType = DB::table('TechTypeCostTypeLink as ttcl')
                ->join('CostType as ct', 'ct.CostTypeId', '=', 'ttcl.CostTypeId')
                ->where('TechTypesId', $request->TechTypesId)->first();
            // find paymenttype according to selected costtype
            $paymentType = DB::table('CostTypePaymentTypeLink as ctptl')
                ->join('PaymentType as pt', 'pt.PaymentTypeId', '=', 'ctptl.PaymentTypeId')
                ->where('CostTypeId', $costType->CostTypeId)->first();
            // find paymentperiod according to selected paymenttype
            $paymentPeriod = DB::table('PaymentTypePaymentPeriodLink as pttl')
                ->join('PaymentPeriod as pt', 'pt.PaymentPeriodId', '=', 'pttl.PaymentPeriodId')
                ->where('PaymentTypeId', $paymentType->PaymentTypeId)->first();

            foreach ($updateItem as $item) {
                //only update if cost type was already selected for item tech to be updated
                if ($item->CostTypeId) {
                    TechCost::where('TechCostId', $item->TechCostId)->update(['CostTypeId' => $costType->CostTypeId]);
                }

                //only update if payment type was already selected for item tech to be updated
                if ($item->PaymentTypeId) {
                    TechCost::where('TechCostId', $item->TechCostId)
                            ->update(['PaymentTypeId' => $paymentType->PaymentTypeId]);
                }

                //only update if payment period was already selected for item tech to be updated
                if ($item->PaymentPeriodId) {
                    TechCost::where('TechCostId', $item->TechCostId)
                            ->update(['PaymentPeriodId' => $paymentPeriod->PaymentPeriodId]);
                }
            }

            $techGroupName = DB::table('TechGroup')
                        ->where('TechGroupId', $request->get('TechGroupId'))
                        ->value('GroupName');
            $cachedGroupData = DB::table('query_1_20230430')
                                ->where(
                                        [
                                            'GroupName' => $techGroupName,
                                            'TechGroupId' => $request->get('TechGroupId'),
                                            'BrandId' => $request->get('BrandId'),
                                            'TechTypesId' => $request->get('TechTypesId')
                                        ])->first();
            if (!$cachedGroupData) {
                DB::table('query_1_20230430')->insert(
                                            [
                                                'GroupName' => $techGroupName,
                                                'TechGroupId' => $request->get('TechGroupId'),
                                                'BrandId' => $request->get('BrandId'),
                                                'TechTypesId' => $request->get('TechTypesId')
                                            ]);
            }

            $clients = Contract::where('ClientIdFrom', $client_id)->whereIn('ContractStatusId',
                                [
                                    Contract::ACCEPTED,
                                    Contract::ACTIVE,
                                    Contract::REACTIVATED
                                ])->pluck('ClientIdTo')
                                ->toArray();
            Redis::set('updateTechChart: ' . $client_id, json_encode($clients));
            Redis::set('updateSharedTechChart: ' . $client_id, json_encode($clients));
            AssetTriggerJob::dispatch();
            static::updateItemTechLog($updateItem, $request, $costType, $paymentType, $paymentPeriod);
            DB::commit();
            return $brandProductId;
        } catch (\Exception $e) {
            DB::rollback();
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    //to update itemtech by updating product master
    public static function updateItemTechLog($updateItem, $request, $costType, $paymentType, $paymentPeriod)
    {
        try {
            $client_id = auth('api')->user()->userClientLink->ClientId; //clientId

            foreach ($updateItem as $updateItemTech) {
                $lifeCycleStatus = $updateItemTech->LifeCycleStatusId;
                $attributes = [];
                if ($request->TechGroupId != $updateItemTech->TechGroupId) {
                    $attributes['TechGroup'] = [
                        DB::table('TechGroup')->where('TechGroupId', $request->TechGroupId)->first()->GroupName,
                        DB::table('TechGroup')->where('TechGroupId', $updateItemTech->TechGroupId)->first()->GroupName
                    ];
                }
                if ($request->TechTypesId != $updateItemTech->TechTypesId){
                    $attributes['TechType'] = [
                        DB::table('TechTypes')->where('TechTypesId', $request->TechTypesId)->first()->TechType,
                        DB::table('TechTypes')->where('TechTypesId', $updateItemTech->TechTypesId)->first()->TechType
                    ];
                }
                if ($request->LifeCycleStatusId && $request->LifeCycleStatusId != $updateItemTech->LifeCycleStatusId) {
                    $attributes['LifeCycleStatus'] = [
                        DB::table('LifeCycleStatus')->where('LifeCycleStatusId', $request->LifeCycleStatusId)
                            ->first()
                            ->LifeCycleStatusName,
                        DB::table('LifeCycleStatus')->where('LifeCycleStatusId', $updateItemTech->LifeCycleStatusId)
                            ->first()
                            ->LifeCycleStatusName
                    ];
                }
                if ($request->BrandId && $request->BrandId != $updateItemTech->BrandId) {
                    $attributes['Brand'] = [
                        DB::table('Brand')->where('BrandId', $request->BrandId)->first()->BrandName,
                        DB::table('Brand')->where('BrandId', $updateItemTech->BrandId)->first()->BrandName
                    ];
                }
                if ($updateItemTech->CostTypeId && $costType->CostTypeId != $updateItemTech->CostTypeId){
                    $attributes['CostType'] = [
                        DB::table('CostType')->where('CostTypeId', $updateItemTech->CostTypeId)->first()->CostTypeName,
                        $costType->CostTypeName
                    ];
                }
                if ($updateItemTech->PaymentTypeId && $paymentType->PaymentTypeId != $updateItemTech->PaymentTypeId){
                    $attributes['PaymentType'] = [
                        DB::table('PaymentType')->where('PaymentTypeId', $updateItemTech->PaymentTypeId)
                        ->first()
                        ->PaymentTypeName,
                        $paymentType->PaymentTypeName
                    ];
                }
                if ($updateItemTech->PaymentPeriodId &&
                    $paymentPeriod->PaymentPeriodId != $updateItemTech->PaymentPeriodId
                    ){
                    $attributes['PaymentPeriod'] = [
                        DB::table('PaymentPeriod')->where('PaymentPeriodId', $updateItemTech->PaymentPeriodId)
                        ->first()
                        ->PaymentPeriodName,
                        $paymentPeriod->PaymentPeriodName
                    ];
                }
                //update itemTechLog table on update techgroup or techtype id
                foreach ($attributes as $attributeKey => $attributeValue) {
                    ItemTechLog::insert([
                        'ClientId' => $client_id,
                        'ItemTechId' => $updateItemTech->ItemTechId,
                        'ItemTechStatus' => $lifeCycleStatus,
                        'OldValue' => $attributeValue[1],
                        'NewValue' => $attributeValue[0],
                        'AreaChanged' => $attributeKey,
                        'IsUpdate' => ItemTechLog::UPDATE,
                        'Comment' => '',
                        'Status' => ItemTechLog::ACTIVE,
                        'UpdatedAt' => now(),
                        // 'CreatedBy' => auth('api')->user()->UserId,
                        'UpdatedBy' => auth('api')->user()->UserId,
                    ]);
                }
            }
        } catch (\Exception $e) {
             throw new \Exception($e); //NOSONAR
        }
    }

    // get product by id
    public static function getProductById($request)
    {
        try {
            $userDetails = auth('api')->user();
            $user_id = $userDetails->UserId;
            $userClient = UserClientLink::where('UserId', $user_id)->get();
            $client_id = $userClient[0]->ClientId; //clientId
            return BrandProductMasterView::where('BrandProductId', $request->get('BrandProductId'))
                    ->where('ClientId', $client_id)
                    ->get();
        } catch (\Exception $e) {
             throw new \Exception($e); //NOSONAR
        }
    }

    /**
     * get product listing on searching with product id or description
     * fetch data from v_BrandProductMaster view
     */
    public static function getProductsList($req)
    {
        try {
            $model = explode(' ', $req->Model);
            $modelQueryValues = [];
            $modelQuery = "";

            $capacity = explode(' ', $req->Capacity);
            $capacityQueryValues = [];
            $capacityQuery = "";

            $processor = explode(' ', $req->Processor);
            $processorQueryValues = [];
            $processorQuery = "";

            $searchInput = explode(' ', $req->SearchInput);
            $searchQueryLatest = "(";
            $searchQueryKeywords = "";

            if ($req->OCS) {
                if (count($model) > 1) {
                    for ($i = 0; $i < count($model) - 1; $i++) {
                        $modelQuery .= "field_value like ? or ";
                        $searchQueryLatest .= "ProductDescription like '%{$model[$i]}%' or " .
                                                "ProductFeatures like '%{$model[$i]}%' or " .
                                                "ProductId like '%{$model[$i]}%' or ";

                        array_push($modelQueryValues, "{$model[$i]}%");
                    }
                    $modelQuery .= "field_value like ?";
                    $searchQueryLatest .= "ProductDescription like '%{$model[count($model) - 1]}%'
                            OR ProductFeatures like '%{$model[count($model) - 1]}%'
                            OR ProductId like '%{$model[count($model) - 1]}%'";
                    array_push($modelQueryValues, "{$model[count($model) - 1]}%");
                } elseif (count($model) > 0) {
                    if ($model[0] != "") {
                        $modelQuery = "field_value like ?";
                        $searchQueryLatest .= "ProductDescription like '%{$model[0]}%'
                                            OR ProductFeatures like '%{$model[0]}%'
                                            OR ProductId like '%{$model[0]}%'";
                        array_push($modelQueryValues, "{$model[0]}%");
                    }
                }

                if (count($capacity) > 1) {
                    if (count($model) > 0 && $model[0] != "") {
                        $capacityQuery .= " or ";
                        $searchQueryLatest .= " or ";
                    }
                    for ($i = 0; $i < count($capacity) - 1; $i++) {
                        $capacityQuery .= "field_value like ? or ";
                        $searchQueryLatest .= "ProductDescription like '%{$capacity[$i]}%'
                                            OR ProductFeatures like '%{$capacity[$i]}%'
                                            OR ProductId like '%{$capacity[$i]}%'
                                            OR ";

                        array_push($capacityQueryValues, "{$capacity[$i]}%");
                    }
                    $capacityQuery .= "field_value like ?";
                    $searchQueryLatest .= "ProductDescription like '%{$capacity[count($capacity) - 1]}%'
                                    OR ProductFeatures like '%{$capacity[count($capacity) - 1]}%'
                                    OR ProductId like '%{$capacity[count($capacity) - 1]}%'";
                    array_push($capacityQueryValues, "{$capacity[count($capacity) - 1]}%");
                } elseif (count($capacity) > 0 && count($capacity) <= 1) {
                    if ($capacity[0] != "") {
                        if (count($model) > 0 && $model[0] != "") {
                            $capacityQuery .= " or ";
                            $searchQueryLatest .= " or ";
                        }
                        $capacityQuery .= "field_value like ?";
                        $searchQueryLatest .= "ProductDescription like '%{$capacity[0]}%'
                                                or ProductFeatures like '%{$capacity[0]}%'
                                                or ProductId like '%{$capacity[0]}%'";
                        array_push($capacityQueryValues, "{$capacity[0]}%");
                    }
                }

                if (count($processor) > 1) {
                    if ((count($capacity) > 0 && $capacity[0] != "") || (count($model) > 0 && $model[0] != "")) {
                        $processorQuery .= " or ";
                        $searchQueryLatest .= " or ";
                    }
                    for ($i = 0; $i < count($processor) - 1; $i++) {
                        $processorQuery .= "field_value like ? or ";
                        $searchQueryLatest .= "ProductDescription like '%{$processor[$i]}%'
                                                or ProductFeatures like '%{$processor[$i]}%'
                                                or ProductId like '%{$processor[$i]}%' or ";
                        array_push($processorQueryValues, "{$processor[$i]}%");
                    }
                    $processorQuery .= "field_value like ?";
                    $searchQueryLatest .= "ProductDescription like '%{$processor[$i]}%'
                                            or ProductFeatures like '%{$processor[$i]}%'
                                            or ProductId like '%{$processor[$i]}%'";
                    array_push($processorQueryValues, "{$processor[count($processor) - 1]}%");
                } elseif (count($processor) > 0 && count($processor) <= 1) {
                    if ($processor[0] != "") {
                        if ((count($capacity) > 0 && $capacity[0] != "") || (count($model) > 0 && $model[0] != "")) {
                            $processorQuery .= " or ";
                            $searchQueryLatest .= " or ";
                        }
                        $processorQuery .= "field_value like ?";
                        $searchQueryLatest .= "ProductDescription like '%{$processor[0]}%'
                                                or ProductFeatures like '%{$processor[0]}%'
                                                or ProductId like '%{$processor[0]}%'";
                        array_push($processorQueryValues, "{$processor[0]}%");
                    }
                }
            }

            if ($req->SearchInput) {
                if ((count($capacity) > 0 && $capacity[0] != "") ||
                    (count($model) > 0 && $model[0] != "") ||
                    (count($processor) > 0 && $processor[0] != "")
                ) {
                    $searchQueryLatest .= " or ";
                }
                for ($i = 0; $i < count($searchInput) - 1; $i++) {
                    $searchQueryLatest .= "ProductDescription like '%{$searchInput[$i]}%'
                                            or ProductFeatures like '%{$searchInput[$i]}%'
                                            or ProductId like '%{$searchInput[$i]}%' or ";
                    $searchQueryKeywords .= "field_value like '{$searchInput[$i]}%' or ";
                }
                $searchQueryLatest .= "ProductDescription like '%{$searchInput[count($searchInput) - 1]}%'
                                        or ProductFeatures like '%{$searchInput[$i]}%'
                                        or ProductId like '%{$searchInput[$i]}%')
                                        and CreatedAt between '" .
                                        now('UTC')->subHours(5)->toDateTimeString() .
                                        "' and '" .
                                        now('UTC')->toDateTimeString() . "'
                                        and ProductStatus = '" . ACTIVE . "'";
                $searchQueryKeywords .= "field_value like '{$searchInput[count($searchInput) - 1]}%'";
            } else {
                $searchQueryLatest .= ") and CreatedAt between '" .
                                now('UTC')->subHours(5)->toDateTimeString() . "' and '" .
                                now('UTC')->toDateTimeString() . "' and ProductStatus = '" .
                                ACTIVE . "'";
            }

            return BrandProductMasterScreenView::select(
                'BrandProductId',
                'BrandId',
                'TechType',
                'GroupName',
                'BrandName',
                'ProductId',
                'ProductDescription',
                'ProductFeatures',
                'TechTypesId',
                'TechGroupId',
                'EndOfLife'
            )->when(
                    $req->OCS,
                    fn ($q) => $q->join(DB::raw('(select BrandProductId bpid from BrandProductKeywords where ' .
                                $modelQuery . $capacityQuery . $processorQuery . '
                        order by if (field_name="ProdId",field_value,"") asc limit ? offset ?) as t'), function ($q) {
                        $q->on('v_BrandProductMaster_Screen.BrandProductId', 't.bpId');
                    })->setBindings(
                            [
                                ...array_merge($modelQueryValues,
                                                $capacityQueryValues,
                                                $processorQueryValues),
                                                $req->Records, ($req->page - 1) * $req->Records
                            ])
                )
                ->when(
                    $req->SearchInput,
                    fn ($q) => $q->join(DB::raw('
                                                (
                                                    select BrandProductId bpid,
                                                    field_name,count(Id) cnt from BrandProductKeywords where '
                                                    . $searchQueryKeywords .
                                                    ' group by 1,2 having cnt >= ?) as t'
                                                ), function ($q) {
                        $q->on('v_BrandProductMaster_Screen.BrandProductId', 't.bpId');
                    })
                    ->setBindings([count(explode(' ', $req->SearchInput) ?? [])])
                    ->where('ProductStatus', ACTIVE)
                    ->where(fn($q) => $q->where('ProductId', 'like', "%{$req->SearchInput}%")
                        ->orWhere('ProductFeatures', 'like', "%{$req->SearchInput}%")
                        ->orWhere('ProductDescription', 'like', "%{$req->SearchInput}%")
                    )
                )
                ->when($req->BrandProductId, fn ($q) => $q->where('BrandProductId', $req->BrandProductId))
                ->when($req->BrandId, fn ($q) => $q->where('BrandId', $req->BrandId))
                ->when($req->TechType, fn ($q) => $q->where('TechType', $req->TechType))
                ->when($req->GroupName, fn ($q) => $q->where('GroupName', $req->GroupName))
                ->where(function ($query) use ($req) {
                    if ($req->IsTechGroupDeleted) {
                        $query->where(function ($subQuery) use ($req) {
                            $subQuery->where('BrandProductId', $req->DeletedBrandProductId)
                                        ->where('TechGroupStatus', '<>', ItemTech::ACTIVE);
                        })->orWhere('TechGroupStatus', ItemTech::ACTIVE);
                    } else {
                        // By default, select TechGroups with "Active" status
                        $query->where('TechGroupStatus', ItemTech::ACTIVE);
                    }
                })
                ->orderBy('ProductId', 'asc')
                ->distinct()
                ->skip(($req->page - 1) * $req->Records)->take($req->Records)->get();
        } catch (\Exception $e) {
             throw new \Exception($e); //NOSONAR
        }
    }

    /**
     * get product list for add technology dropdown using opensearch
     * fetch data from BrandProductMaster table
     */
    public static function getProductsListDropdown($req)
    {
        try{
            $filteredSort = [];
            if ($req->has('Sort')) {
                $filteredSort = array_filter($req->Sort, function($value) {
                    return $value !== null;
                });
            }

            $modelSearchInput = $req->Model ? trim(cleanString($req->Model)) : null;
            $capacitySearchInput = $req->Capacity ? trim(cleanString($req->Capacity)) : null;
            $processorSearchInput = $req->Processor ? trim(cleanString($req->Processor)) : null;
            $searchInput = $req->SearchInput ? trim($req->SearchInput) : null;
            if (
                $modelSearchInput === null &&
                $capacitySearchInput === null &&
                $processorSearchInput === null &&
                $searchInput === null
            ) {
                $searchQuery = null;
            } else {
                $searchQuery = ($modelSearchInput ? $modelSearchInput . ' ' : '') .
                                ($capacitySearchInput ? $capacitySearchInput . ' ' : '') .
                                ($processorSearchInput ? $processorSearchInput . ' ' : '') .
                                ($searchInput ? $searchInput : '');
            }

            $client = app('opensearch');

            $indexName = config('scout.opensearch.index');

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

            if (isset($searchQuery)) {
                $searchInput = $req->OCS ? $searchQuery : "*" . $searchQuery . "*";
            } else {
                $searchInput = null;
            }
            $searchQueryArray = [];

            if ($searchInput) {
                array_push($searchQueryArray,
                    [
                        "multi_match" => [
                            "query" => $searchInput,
                            "fields" => [
                                "ProductId^2",        // Boosting ProductId field with a higher priority
                                "ProductDescription",
                                "ProductFeatures"
                            ],
                            "type" => "phrase_prefix",
                            "operator" => "AND",
                            "boost" => 4
                        ]
                    ],
                    [
                        "multi_match" => [
                            "query" => $searchInput,
                            "fields" => [
                                "ProductId^2",        // Boosting ProductId field with a higher priority
                                "ProductDescription",
                                "ProductFeatures"
                            ],
                            "type" => "cross_fields",
                            "operator" => "AND",
                            "boost" => 4
                        ]
                    ],
                    [
                        "multi_match" => [
                            "query" => $searchInput,
                            "fields" => [
                                "ProductId^2",        // Boosting ProductId field with a higher priority
                                "ProductDescription",
                                "ProductFeatures"
                            ],
                            "type" => "most_fields",
                            "operator" => "OR",
                            "boost" => 4,
                            "fuzziness" => "Auto"
                        ]
                    ],
                    [
                        "match" => [
                            "ProductDescription.ngram" => [
                                "query" => $searchInput
                            ]
                        ]
                    ],
                    [
                        "match" => [
                            "ProductId.ngram" => [
                                "query" => $searchInput,
                                "boost" => 2
                            ]
                        ]
                    ],
                    [
                        "match" => [
                            "ProductFeatures.ngram" => [
                                "query" => $searchInput
                            ]
                        ]
                    ]
                );
            }

            if ($req->filled('BrandId')) {
                array_push($filterArray,
                    [
                        "term" =>  [
                            "BrandId" => $req->BrandId
                        ]
                    ]
                );
            }

            $techIdsFilterArray = [];
            if ($req->filled('TechGroupId')) {
                $techHierarchy = DB::table('v_screen_1_Technology_SubGroups')
                                   ->where('TechGroupId', $req->TechGroupId)->first();
                if ($techHierarchy) {
                    $techHierarchyIds = explode('/', $techHierarchy->display_hierarchy);
                    foreach($techHierarchyIds as $value) {
                        array_push($techIdsFilterArray,
                            [
                                "term" =>  [
                                    "TechGroupId" => $value
                                ]
                            ]
                        );
                    }

                    array_push($filterArray,
                        [
                            "bool" => [
                                "should" => $techIdsFilterArray,
                                "minimum_should_match" => 1
                            ]
                        ]
                    );
                }
            }

            if ($req->filled('TechTypeId')) {
                array_push($filterArray,
                    [
                        "term" =>  [
                            "TechTypesId" => $req->TechTypeId
                        ]
                    ]
                );
            }

            if ($req->filled('BrandProductId')) {
                array_push($filterArray,
                    [
                        "term" =>  [
                            "BrandProductId" => $req->BrandProductId
                        ]
                    ]
                );
            }

            $from = ($req->Page - 1) * $req->Records;
            if (empty($filteredSort)) {
                if (count($searchQueryArray)) {
                    $queryBody = [
                            'from' => $from, // Starting position for the search results
                            'size' => $req->Records, // Number of records to return per page
                            "query" =>  [
                                "bool" =>  [
                                    // Filtering documents based on certain criteria
                                    "filter" => $filterArray,
                                    // Must clauses for documents that should match at least one of them
                                    "should" => $searchQueryArray,
                                    "minimum_should_match" => 1
                                ]
                            ],
                            "min_score" => 1
                        ];
                } else {
                    $queryBody = [
                            'from' => $from, // Starting position for the search results
                            'size' => $req->Records, // Number of records to return per page
                            "query" =>  [
                                "bool" =>  [
                                    // Filtering documents based on certain criteria
                                    "filter" => $filterArray,
                                ]
                            ]
                        ];
                }
            } else {
                $sort = getSorting($req->Sort, 'ProductId', 'asc');
                if (count($searchQueryArray)) {
                $queryBody = [
                        'from' => $from, // Starting position for the search results
                        'size' => $req->Records, // Number of records to return per page
                        "query" =>  [
                            "bool" =>  [
                                // Filtering documents based on certain criteria
                                "filter" => $filterArray,
                                // Must clauses for documents that should match at least one of them
                                "should" => $searchQueryArray,
                                "minimum_should_match" => 1
                            ]
                        ],
                        "sort" => [
                            [
                                $sort['Column'] . ".keyword" => [
                                    // Sorting documents based on a specific column and value
                                    "order" => $sort['Value']
                                ]
                            ]
                        ],
                        "min_score" => 1
                    ];
                } else {
                    $queryBody = [
                        'from' => $from, // Starting position for the search results
                        'size' => $req->Records, // Number of records to return per page
                        "query" =>  [
                            "bool" =>  [
                                // Filtering documents based on certain criteria
                                "filter" => $filterArray,
                            ]
                        ],
                        "sort" => [
                            [
                                $sort['Column'] . ".keyword" => [
                                    // Sorting documents based on a specific column and value
                                    "order" => $sort['Value']
                                ]
                            ]
                        ]
                    ];
                }
            }
            $response = $client->search([
                    'index' => $indexName,
                    'body' => $queryBody
                ]);
            $data = [];
            if (!empty($response['hits']['hits'])) {
                foreach ($response['hits']['hits'] as $product) {
                    array_push($data, $product['_source']);
                }
            }
            $responseData = new \stdClass;
            $responseData->data = $data;
            $responseData->total = $response['hits']['total']['value'];
            return $responseData;
        } catch (\Exception $e) {
             throw new \Exception($e); //NOSONAR //NOSONAR
        }
    }

    /**
     * get product attributes depending upon groupname and techtype
     * fetch data from v_AddTech_Attributes view
     */
    public static function getProductAttributes($req)
    {
        try {
            //get created attributes from super admin
            $createdAttrs = DB::table('v_AddTech_Attributes')
                            ->select('TechAttributeId',
                                'Name',
                                'Type',
                                'ValueList',
                                'Mandatory',
                                'Status',
                                'DisplayOrder',
                                'GroupName',
                                'maxlength',
                                'UnitOfMeasure')
                ->where('GroupName', $req->GroupName)->where('TechType', $req->TechType)
                ->where('Status', User::Active);

            //get created attributes ids
            $createdAttrsIds = $createdAttrs->pluck('TechAttributeId');

            //discovered OCS asset may have Mac Address/Host name which is not present in selected product
            if (property_exists($req, 'RequestedOCSParams')) {
                $data = DB::table('TechAttributes')
                    ->selectRaw('TechAttributesId as TechAttributeId,
                        AttributeName as Name,
                        DataType as Type,
                        Null as ValueList,
                        IsMandatory as Mandatory,
                        TechAttributesStatus as Status,
                        null as DisplayOrder,
                        null as GroupName,
                        max_length as maxlength,
                        UnitOfMeasure')
                    ->whereIn('AttributeName', explode(',', $req->RequestedOCSParams))
                    ->where('TechAttributesStatus', User::Active);
            }
            //get all preset attributes for techtype and get  only those which does not exists in createdattribute ids
            $defaultAttrs = DB::table('v_AddTech_Attributes')
                ->select(
                    'TechAttributeId',
                    'Name',
                    'Type',
                    'ValueList',
                    'Mandatory',
                    'Status',
                    'DisplayOrder',
                    'GroupName',
                    'maxlength',
                    'UnitOfMeasure')
                ->where('GroupName', 'TechTypAttributes')
                ->whereNotIn('TechAttributeId', $createdAttrsIds)
                ->where('TechType', $req->TechType)
                ->where('Status', User::Active)
                ->when(isset($data), fn ($q) => $q->union($data))
                ->get();


            //merge both preset and created attributes
            $res = $createdAttrs->get()->merge($defaultAttrs)->unique('TechAttributeId');
            foreach ($res as $attr) {
                if ($attr->Type == 'DropDown') {
                    $attr->ValueList = explode("|", $attr->ValueList);
                }
            }
            $nonAttributes = []; // this array will be used in bulk edit technology
            if (property_exists($req, 'BulkEdit') && $req->BulkEdit) {
                $nonAttributes = TechAttributes::whereNotIn('TechAttributesId',
                                        $res->pluck('TechAttributeId')->toArray()
                                    )
                                    ->selectRaw('TechAttributesId as TechAttributeId,
                                        AttributeName as Name,
                                        DataType as Type,
                                        IsMandatory as Mandatory,
                                        TechAttributesStatus as Status,
                                        max_length as maxlength,
                                        UnitOfMeasure as UnitOfMeasure')
                                    ->get()->map(function ($q) {
                                        // Update only the "Name" attribute
                                        $q->Name = '[' . $q->Name . ']';
                                        return $q;
                                    });
                $res = $res->merge($nonAttributes);
            }
            return $res;
        } catch (\Exception $e) {
             throw new \Exception($e); //NOSONAR
        }
    }

    /**
     * get status list for tech lifecycle
     * fetch data from LifeCycleStatus table
     */
    public static function getLifeCycleStatusList($req)
    {
        try {
            return DB::table('v_LifeCycleStatus')->select('LifeCycleStatusId', 'LifeCycleStatusName')
                ->where('LifeCycleStatus', User::Active)
                ->where('TechTypesId', $req->TechTypesId)
                ->orderBy('LifeCycleStatusName')
                ->get();
        } catch (\Exception $e) {
             throw new \Exception($e); //NOSONAR
        }
    }

    private static function getAttributeAcceptedValues($attributeId, $type, $name = null,$value = null)
    {
        try {
            return getAttributeAccepted($attributeId, $type, $name , $value);
        } catch (\Exception $e) {
             throw new \Exception($e); //NOSONAR
        }
    }

    private static function getLifeCycleListStatus($techTypeId)
    {
        try {
            $statuses = DB::table('LifeCycleStatus')->select('LifeCycleStatusName')
                ->where('LifeCycleStatus', User::Active)
                ->where('TechTypesId', $techTypeId)
                ->get();
            $list = [];
            foreach ($statuses as $status) {
                $list[] = $status->LifeCycleStatusName;
            }
            return $list;
        } catch (\Exception $e) {
             throw new \Exception($e); //NOSONAR
        }
    }
    /**
     * get department list with departmentid
     * fetch data from department table
     */
    public static function getDepartmentList()
    {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            return Department::where('DepartmentStatus', Department::ACTIVE)
                ->where(function ($q) use ($clientId) {
                    $q->whereNull('ClientId')
                        ->orWhere('ClientId', $clientId);
                })
                ->select('DepartmentName', 'DepartmentId')
                ->get();
        } catch (\Exception $e) {
             throw new \Exception($e); //NOSONAR
        }
    }

    /**
     * search team members + new assignees created in itemassigned and user table
     * fetch data from users, userclientlink and itemassigned table
     */
    public static function searchTeamMembersAndAssignees($req)
    {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            $teamMemberIds = UserClientLink::where('ClientId', $clientId)
                ->select('UserId')
                ->get()
                ->toArray();
            $assignees = DB::table('ItemAssigned')->where('ClientId', $clientId)
                ->whereNotNull('FirstName')
                ->where(function ($q) use ($req) {
                    $q->whereRaw("CONCAT(FirstName, ' ', COALESCE(LastName, '')) LIKE ?", ["%{$req->SearchInput}%"])
                        ->orWhere('AssignedEmployeeId', $req->SearchInput);
                })->select(DB::raw(
                    'concat(FirstName," ",ifnull(LastName, "")) as AssignTo,
                    AssignedEmployeeId as AssignId'
                ));

            return User::whereIn('UserId', $teamMemberIds)
                ->where('UserStatus', User::Active)
                ->where(function ($q) use ($req) {
                    $q->whereRaw("concat(FirstName,' ',LastName) = ?", [$req->SearchInput])
                        ->orWhere("EmployeeId", $req->SearchInput);
                })
                ->select(DB::raw("concat(FirstName,' ',LastName) as AssignTo, EmployeeId as AssignId"))
                ->union($assignees)->get();
        } catch (\Exception $e) {
             throw new \Exception($e); //NOSONAR
        }
    }

    /**
     * get team members + new assignees created in itemassigned table
     * fetch data from users, userclientlink and itemassigned table
     */
    public static function getTeamMembersAndAssignees()
    {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            $teamMemberIds = UserClientLink::where('ClientId', $clientId)
                ->pluck('UserId')
                ->toArray();
            $allAssignees = DB::table('ItemAssigned')->where('ClientId', $clientId)->pluck('UserId')->toArray();
            $activeAssignees = DB::table('ItemAssigned as ia')->where('ClientId', $clientId)
                ->leftjoin('User as u', 'u.UserId', '=', 'ia.UserId')
                ->select(DB::raw(
                    '(case when u.FirstName is null then concat(ia.FirstName," ",ifnull(ia.LastName, ""))
                        else concat(u.FirstName," ",ifnull(u.LastName, "")) end) as AssignTo,
                    (case when AssignedEmployeeId is null then EmployeeId else AssignedEmployeeId end) as AssignId,
                    u.UserId, ItemAssignedId'
                ))->where('ItemAssignedStatus', ACTIVE)
                ->where(fn ($q) => $q->whereNull('u.UserStatus')
                                    ->orWhere(fn ($q) => $q->whereNotNull('u.UserStatus')
                                        ->where('u.UserStatus', ACTIVE)
                                    ));

            $teamMemberIds = array_diff($teamMemberIds, $allAssignees);
            return DB::table('User')
                ->whereIn('UserId', $teamMemberIds)
                ->where('UserStatus', User::Active)
                ->select(DB::raw(
                    "concat(FirstName,' ',ifnull(LastName, '')) as AssignTo,
                    EmployeeId as AssignId,
                    UserId, '' as ItemAssignedId"
                ))
                ->union($activeAssignees)->orderBy('AssignTo', 'asc')->get();
        } catch (\Exception $e) {
             throw new \Exception($e); //NOSONAR
        }
    }

    /**
     * get supplier from view v_Partner
     * list only 20 partners at a time in list
     */
    public static function getSupplier()
    {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            $res = DB::table('v_Partner')->select('CompanyId as PartnerId', 'CompanyName as PartnerName')
                ->distinct()
                ->where('CompanyRoleName', 'Supplier')
                ->where('PartnerStatus', User::Active)
                ->where(function ($q) use ($clientId) {
                    $q->where('ClientId', $clientId)->orWhere('ClientId', BrandProductMasterView::ADMIN);
                })->orderBy('CompanyName')->get();
            return $res;
        } catch (\Exception $e) {
             throw new \Exception($e); //NOSONAR
        }
    }

    /**
     * get support partner from view v_Partner
     * list only 20 partners at a time in list
     */
    public static function getSupportPartner()
    {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            $res = DB::table('v_Partner')->select('CompanyId as PartnerId', 'CompanyName as PartnerName')
                ->distinct()
                ->where('CompanyRoleName', 'Support Partner')
                ->where('PartnerStatus', User::Active)
                ->where(function ($q) use ($clientId) {
                    $q->where('ClientId', $clientId)->orWhere('ClientId', BrandProductMasterView::ADMIN);
                })->orderBy('CompanyName')->get();
            return $res;
        } catch (\Exception $e) {
             throw new \Exception($e); //NOSONAR
        }
    }

    /**
     * add technology
     * insert data in itemtech table
     */
    public static function createItemTech($req, $isBulkEdit=null) //NOSONAR
    {
        try {
            $assetsInfo = self::getTechCount($req);
            Log::channel('bulk-upload-tech')->info('Total asset count and created asset count', [
                'Object' => $assetsInfo,
                'Timestamp' => now('UTC')
            ]);
            if ($assetsInfo['TechnologyCount'] == $assetsInfo['MaxAssets']) {
                throw new \Exception( //NOSONAR
                                __('message.assets_limit_exceeded'),
                                 Response::HTTP_UNPROCESSABLE_ENTITY);
            }
            $getItemTechId = '';
            DB::beginTransaction();
            $req->merge([
                'PurchaseDt' => static::changeDateFormat($req->PurchaseDt),
                'WarrantyEndDt' => static::changeDateFormat($req->WarrantyEndDt),
                'StatusChangeDt' => $req->filled('StatusChangeDt') ?
                                    static::changeDateFormat($req->StatusChangeDt) : now(),
                'FirstPaymentDate' => static::changeDateFormat($req->FirstPaymentDate),
                'LastPaymentDate' => static::changeDateFormat($req->LastPaymentDate),
                'RenewalDate' => static::changeDateFormat($req->RenewalDate),
                'BudgetCurrencyID' => $req->BudgetCurrencyID ?? '1',
                'ActualPaymentCurrencyID' => $req->ActualPaymentCurrencyID ?? '1',
            ]);
            $except = preg_grep('/^DYNA_/', array_keys($req->all()));

            // Get all keys that start with 'TECHDYNA_'
            $keysStartingWithTechDyna = preg_grep('/^TECHDYNA_/', array_keys($req->all()));

            // Filter out keys with null values
            $exceptCost = array_filter($keysStartingWithTechDyna, function($key) use ($req) {
                return $req[$key] !== null;
            });

            $employeeIdType = array_merge($except, $keysStartingWithTechDyna);

            Log::channel('bulk-upload-tech')->info('Request parameters while creating asset', [
                'Object' => $req->all(),
                'Timestamp' => now('UTC')
            ]);

            array_push($employeeIdType, 'EmployeeId', 'Type', 'ItemTechDocLink',
                                        'ItemTechDeleteDoc', 'RequestedOCSAttributes',
                                        'CostTypeId', 'PaymentTypeId', 'PaymentPeriodId',
                                        'FirstPaymentDate', 'LastPaymentDate', 'BudgetPaymentValue',
                                        'LastActualPaymentValue', 'ActualPaymentCurrencyID',
                                        'BudgetCurrencyID', 'RenewalDate', 'PaymentPartnerId',
                                        'CostPurchaseOrderNo', 'AssignTo', 'SupportPartnerId',
                                        'SupplierId', 'UserId', 'LocationName', 'DepartmentName',
                                        'BrandName', 'ProductId', 'ProductDescription',
                                        'ProductFeatures', 'OldBrandId', 'Commit',
                                        'OldBrandProductId', 'OldCostTypeId');
            // AssetDiscoverySoftwareFromCommand property explains this software is being added from scheduler
            if (!$req->has('AssetDiscoverySoftwareFromCommand') && !$req->has('UI')) {
                $user = auth('api')->user();
                $userClientLink = $user->userClientLink;
                $clientId = $userClientLink->ClientId;
            }
            elseif ($req->has('UI')){
                $user =  User::with(['userClientLink', 'userClientLink.userClient'])->find($req->UserId);
                $clientId = $req->ClientId;
                $userClientLink = $user->userClientLink;
            }
            else {
                $user = (object)$req->User;
                $clientId = $req->ClientId;
                $userClientLink = (object)$req->clientLink;
            }

            $attr = $req->except($employeeIdType);

            //update AssetId with ClientId + ItemtechId if chosen internal for org assetid setting
            if ($req->has('UI')) {
                $assetConfig= $user->userClientLink->userClient->AssetIdConfig;
            } else {
                $assetConfig = !$req->has('AssetDiscoverySoftwareFromCommand') ?
                                auth('api')->user()->userClientLink->userClient->AssetIdConfig :
                                $req->AssetConfig;
            }
            $maxAssetId = ItemTech::where('ClientId', $clientId)
                                ->where('AssetId', 'like', "{$clientId}-%")
                                ->selectRaw("MAX(
                                    CAST(
                                        CASE
                                            WHEN SUBSTRING_INDEX(AssetId, '-', -1) REGEXP '^[0-9]+$'
                                            THEN SUBSTRING_INDEX(AssetId, '-', -1)
                                            ELSE '0'
                                        END AS UNSIGNED)
                                    ) AS MaxAssetId")
                                ->first()->MaxAssetId;

            $newAssetId = !$maxAssetId ? 1 : $maxAssetId + 1;
            if ($assetConfig == Client::COMPLETE) {
                if ($req->Type != 'Update') {
                    $req->merge([
                        'AssetId' => $clientId.'-'.$newAssetId
                    ]);
                } else {
                    $req->merge([
                        'AssetId' => ItemTech::where('ItemTechId', $req->ItemTechId)
                                        ->first()->AssetId
                    ]);
                }
            }

            /** Retrieve asset data for assets with the same serial number or asset ID
            * This function returns an array with information about the existing assets
            * including their IDs, and flags indicating if the serial number, MAC address,
            * or asset ID already exist in the system.
            */
            $assetsData = self::findAssetWithSameSerialOrAssetId($req, $clientId);

            Log::channel('bulk-upload-tech')->info('Asset already exists', [
                'Object' => $assetsData,
                'Timestamp' => now('UTC')
            ]);

            // return assets list if found exist assets
            if (count($assetsData['assetIds'])) {
                // Fetch existing assets from the database
                $existAssets = DB::table('v_dashboard_technology_tech_list as vd')
                ->leftJoin(ITEMTECHATTRIBUTES_ALIAS, 'vd.ItemTechId', '=', 'ita.ItemTechId')
                ->leftJoin(TECHATTRIBUTES_ALIAS, 'ita.AttributeId', '=', 'ta.TechAttributesId')
                ->select(
                    'vd.ClientId',
                    'vd.ItemTechId',
                    'vd.Item',
                    'vd.Brand',
                    'vd.ProductDescription',
                    'vd.Status',
                    'vd.Components',
                    'vd.TechTypesId',
                    'vd.TechType',
                    'vd.ItemTechStatus',
                    DB::raw('LocationName as LocationId'),
                    DB::raw('AssignID as AssignId'),
                    'vd.ProductId',
                    'vd.AssetId',
                    DB::raw('ita.TechAttributeValue as AttributeValue'),
                    DB::raw('ta.AttributeName as AttributeName'),
                    'vd.CreatedAt'
                )->whereIn('vd.ItemTechId', $assetsData['assetIds'])->get();

                // Group the assets by ItemTechId
                $groupedData = $existAssets->groupBy('ItemTechId');
                $allAssets = [];
                $itemTechIds = [];

                foreach ($groupedData as $key => $assets) {
                    $data = null;
                    foreach ($assets as $asset) {
                        $itemTechId = $asset->ItemTechId;
                        $attributeName = $asset->AttributeName;
                        $attributeValue = $asset->AttributeValue;

                        if (!isset($itemTechIds[$itemTechId])) {
                            // Create a new object for the first occurrence of ItemTechId
                            $data = $asset;
                            $data->{$attributeName} = $attributeValue;
                            unset($asset->AttributeName, $asset->AttributeValue);
                            $itemTechIds[$itemTechId] = true;
                        } else {
                            if ($data) {
                                $data->{$attributeName} = $attributeValue;
                                unset($asset->AttributeName, $asset->AttributeValue);
                            }
                        }
                    }
                    $allAssets[] = $data;
                }
                $message = [];
                if ($assetsData['isAssetIdExists']) {
                    Log::channel('bulk-upload-tech')->info('Inside-item-tech', [
                        'Object' => 'AssetId already exists',
                        'Timestamp' => now('UTC')
                    ]);
                    array_push($message, 'Asset ID');
                }
                if ($assetsData['isSerialNoExists']) {
                    Log::channel('bulk-upload-tech')->info('Inside-item-tech', [
                        'Object' => 'Serial number already exists',
                        'Timestamp' => now('UTC')
                    ]);
                    array_push($message, 'Serial Number');
                }
                if ($assetsData['isMacAddressExists']) {
                    Log::channel('bulk-upload-tech')->info('Inside-item-tech', [
                        'Object' => 'Mac address already exists',
                        'Timestamp' => now('UTC')
                    ]);
                    array_push($message, 'Mac Address');
                }
                return [
                    'exists' => true,
                    'assets' => $allAssets,
                    'isMacAddressExists' => $assetsData['isMacAddressExists'],
                    'message' => __('message.asset_exists', [
                            'name' => preg_replace("((.*),)",
                            "$1 and",
                            implode(', ', $message)
                        )
                    ])
                ];
            }

            if ($req->Type != 'Update') {
                $attr['CreatedBy'] = $req->has('UI') ? auth('api')->user()->UserId : $user->UserId;
            }

            $attr['UpdatedBy'] = $req->has('UI') ? auth('api')->user()->UserId : $user->UserId;
            if (!$req->ItemAssignedId) {
                //check if member exists in ItemAssigned table
                $member = ItemAssigned::firstOrCreate(['UserId' => $req->UserId, 'ClientId' => $clientId]);
                $assignedUser = User::find($req->UserId); // checking if employeeid exists in User table
                $attr['ItemAssignedId'] = $member->ItemAssignedId;
            } else {
                $attr['ItemAssignedId'] = $req->ItemAssignedId;
            }

            if ($req->Type != 'Update') {
                if ($assetConfig == Client::COMPLETE) {
                    $attr['AssetId'] = $clientId . '-' . $newAssetId;
                }

                // send alert to admin if new attribute added
                $template = DB::table('AlertTemplate')->where('AlertSourceTypeId', Alert::MAC_ATTRIBUTE_ADDED)->first();
                $attributes = TechAttributes::whereIn(
                                        'AttributeName',
                                        $req->RequestedOCSAttributes ?? []
                            )->pluck('AttributeName', 'TechAttributesId')
                            ->toArray();
                // send alert to admin/subadmins, fetch all users of admin
                $adminUsers = UserClientLinkModel::join('User as u', 'u.UserId', 'UserClientLink.UserId')
                                    ->where(['ClientId' => ADMIN_CLIENT_ID, 'u.UserStatus' => ACTIVE])
                                    ->pluck('u.UserId')->toArray();
                foreach($attributes as $attributeId => $attributeName) {
                    foreach($adminUsers as $userId) {
                        Alert::insert([
                            'ClientId' => ADMIN_CLIENT_ID,
                            'UserId' => $userId,
                            'EntityId' => 0,
                            'AlertType' => 'System',
                            'Content' => str_replace(['<Attribute>', '<TechGroup>', '<TechType>', '<ClientName>'],
                                        [
                                            $req->{'DYNA_'.$attributeId}.' '.$attributeName,
                                            DB::table('TechGroup')
                                                ->where('TechGroupId', $req->TechGroupId)->first()->GroupName,
                                            DB::table('TechTypes')
                                                ->where('TechTypesId', $req->TechTypesId)->first()->TechType,
                                            DB::table('Company')
                                                ->where('CompanyId', $userClientLink->CompanyId)->first()->CompanyName
                                        ],
                                        $template->TemplateDesc),
                            'AlertSourceTypeId' => Alert::MAC_ATTRIBUTE_ADDED
                        ]);
                    }
                }

                $nAttr = $attr;
                $nAttr['SupportPartnerId'] = $req->SupportPartnerId;
                $nAttr['SupplierId'] = $req->SupplierId;
                $nAttr['PaymentPartnerId'] = $req->PaymentPartnerId;
                $itemTechCreated = ItemTech::create($nAttr); // create itemtech
                // update Upated by attribute in itemtechcreated
                if ($req->has('UI')) {
                    $itemTechCreated->UpdatedBy = auth('api')->user()->UserId;
                }

                Log::channel('bulk-upload-tech')->info('Item tech properties', [
                    'Object' => $attr,
                    'Timestamp' => now('UTC')
                ]);
                // to be applied only in add asset
                if ($req->RequestedOCSAttributes && count($req->RequestedOCSAttributes)) {
                    ExportFiles::dispatch(
                        TECH_ADDED,
                        [],
                        $user,
                        TECH_ADDED,
                        ADMIN_CLIENT_ID,
                        [
                            'ItemTechId' => $itemTechCreated->ItemTechId,
                            'ID' => $req->Id,
                            'Entity' => $req->Entity
                        ]
                    );
                }

                //calling job to call event for generating qr code.
                CreateItemTechQr::dispatch($itemTechCreated->ItemTechId);
               if (!$req->OCS && !$req->AssetDiscoverySoftwareFromCommand)
               {
                    static::insertInLog(
                        $itemTechCreated->ItemTechId,
                        'Created At',
                        $itemTechCreated->LifeCycleStatusId,
                        $itemTechCreated->Comment,
                        $itemTechCreated->UpdatedBy,
                        $itemTechCreated->UpdatedAt,
                        '',
                        ItemTechLog::setValue('Technology', now()),
                        $itemTechCreated->ItemAssignedId,
                        null,
                        1
                    );
               }
                if (isset($assignedUser) && $assignedUser) {
                    $assignedMemberClientId = UserClientLink::where('UserId', $assignedUser->UserId)->first()->ClientId;
                }

                if ($req->OCS || $req->AssetDiscoverySoftwareFromCommand) {
                    $hardwareIdsArray = explode(',', $req->HardwareId);
                    $softwareIdsArray = explode(',', $req->Id);
                    $deviceName = $req->{'Computer/Host Name'} ?? $req->{'Host Name'} ?? '';
                    foreach ($hardwareIdsArray as $key => $value) {
                        DB::table(config('database.connections.mysql_ocs.database') . '.matched_assets')
                            ->insert([
                                'ITEMTECHID' => $itemTechCreated->ItemTechId,
                                'HARDWARE_ID' => $value,
                                'ENTITYID' => $softwareIdsArray[$key],
                                'ENTITY' => $req->Entity,
                                'MACADDR' => $req->MacAddress,
                                'UUID' => $req->UUID,
                                'DEVICENAME' => $req->Entity == 'Hardware' ? $deviceName : ''
                            ]);
                    }
                    $updateBy = ($req->AssetDiscoverySoftwareFromCommand) ?
                        $req->aadUserId :
                        $itemTechCreated->UpdatedBy;
                    $comment = ($req->AssetDiscoverySoftwareFromCommand) ? $req->Comment:
                        __('message.created_by', ['name' => 'Asset Discovery']);

                     // Insert in itemTechLog for OCS
                     static::insertInLog(
                        $itemTechCreated->ItemTechId,
                        'Created At',
                        $itemTechCreated->LifeCycleStatusId,
                        $comment,
                        $updateBy,
                        $itemTechCreated->UpdatedAt,
                        '',
                        ItemTechLog::setValue('Technology', now()),
                        null,
                        null,
                    1);
                }
                $getItemTechId = $itemTechCreated->ItemTechId;
            } else {
                $itemTech = ItemTech::find($req->ItemTechId);
                $itemTechCreated = ItemTech::where('ItemTechId', $req->ItemTechId)->update($attr);
                $locationChange = false;
                $itemAssigned = ItemAssigned::where('ItemAssignedId', $attr['ItemAssignedId'])->first();
                $department = Department::where('DepartmentId', $attr['DepartmentId'])->first()->DepartmentName;
                if ($itemAssigned->FirstName) {
                    $assigned = $itemAssigned->FirstName . ' ' . $itemAssigned->LastName;
                } else {
                    $userInf = User::find($itemAssigned->UserId);
                    $assigned = $userInf->FirstName . ' ' . $userInf->LastName;
                }
                if (isset($assignedUser) && $assignedUser) {
                    $assignedMemberClientId = UserClientLink::where('UserId', $itemAssigned->UserId)->first()->ClientId;
                }
                foreach ($attr as $key => $value) {
                    $oldEntityId = null;
                    $newEntityId = null;
                    if (ItemTechLog::setValue($key, $value) != $value){
                        $oldEntityId = $itemTech->{$key} ?? null;
                        $newEntityId = $value ?? null;
                    }
                    if ($key != 'Comment' && $key != 'LifeCycleStatusId' && $itemTech->{$key} != $value) {
                        static::insertInLog(
                            $req->ItemTechId,
                            $key,
                            $attr['LifeCycleStatusId'],
                            $attr['Comment'],
                            $attr['UpdatedBy'],
                            now(),
                            ItemTechLog::setValue($key, $itemTech->{$key}),
                            ItemTechLog::setValue($key, $value),
                            $assigned,
                            $department,
                            ItemTechLog::UPDATE,
                            $oldEntityId,
                            $newEntityId,
                        );
                        if ($key == 'AddressBookId') {
                            $locationChange = true;
                        }
                    }
                    if ($key == 'LifeCycleStatusId') {
                        $new = DB::table('LifeCycleStatus')
                                ->where('LifeCycleStatusId', $value)
                                ->first()->LifeCycleStatusName;
                        $old = DB::table('LifeCycleStatus')
                                ->where('LifeCycleStatusId', $itemTech->{$key})
                                ->first()->LifeCycleStatusName;
                        if ($new != $old) {
                            static::insertInLog(
                                $req->ItemTechId,
                                $key,
                                $attr['LifeCycleStatusId'],
                                $attr['Comment'],
                                $attr['UpdatedBy'],
                                now(),
                                $old,
                                $new,
                                $assigned,
                                $department
                            );
                        }
                    }
                }
                $getItemTechId = $req->ItemTechId;
            }

            $partners = [];
            if ($req->has('SupplierId')) {
                $partners['SupplierId'] = $req->SupplierId;
            }
            if ($req->has('SupportPartnerId')) {
                $partners['SupportPartnerId'] = $req->SupportPartnerId;
            }

            if ($req->Type == 'Update') {
                self::getItemPartners($partners, $req->ItemTechId, 'Update', $itemTech, $attr, $assigned, $department);
            }
            // if (!$partnerType) {
            //insert this itemtech in contractitemtech for dynamic contract
            $locationTypeId = AddressBook::find($req->AddressBookId)->LocationTypeId;
            $brand = CompanyBrand::where('BrandId', $req->BrandId)->first();
            $oldBrand = CompanyBrand::where('BrandId', $req->OldBrandId)->first();

            if (!$brand || ($req->Type == 'Update' && !$oldBrand)) {
                DB::rollBack();
                throw new \Exception(__('message.no_company_brand'));//NOSONAR
            }
            $manufacturerId = $brand->CompanyId;
            if ($req->Type == 'Update') {
                $oldManufacturerId = $oldBrand->CompanyId;
            }

            $contractLocationIds = DB::table('ContractLocation')
                                        ->where('LocationTypeId', $locationTypeId)
                                        ->pluck('ContractId')->toArray();
            $contractBrandIds = DB::table('ContractBrand')
                                        ->where('BrandId', $req->OldBrandId)
                                        ->pluck('ContractId')->toArray();

            //select only those contractId which has same location and brand as in this itemtech
            $contractIds = array_intersect($contractLocationIds, $contractBrandIds);
            $manufactContract = Contract::where([
                    'ContractTypeId' => 1,
                    'CompanyIdTo' => isset($oldManufacturerId) ? $oldManufacturerId : $manufacturerId
                ])->whereIn('ContractId', $contractIds)
                ->distinct()
                ->pluck('ContractId')->toArray();

            if ($req->Type === 'Update') {
                $oldLocationTypeId = AddressBook::find($itemTech->AddressBookId)->LocationTypeId;
                $dynamicContracts = ContractItemTech::join(
                        'Contract as c', 'c.ContractId', '=', 'ContractItemTech.ContractId'
                    )->where('ItemTechId', $req->ItemTechId)
                    ->where('ContractStatusId', Contract::ACTIVE)
                    ->where('IsDynamic', Contract::DYNAMIC)
                    ->distinct()
                    ->pluck('c.ContractId')->toArray();

                $dynamicContractsRefId = Contract::whereIn('ContractId', $manufactContract)
                                            ->where('IsDynamic', Contract::DYNAMIC)
                                            ->pluck('ContractIdReference')->toArray();
                // fetch static contract data based on item tech
                // as asset brand can be changed but it will continue to share
                $staticContractsRefId = ContractItemTech::where('ItemTechId', $req->ItemTechId)
                                            ->join('Contract as c', 'c.ContractId', 'ContractItemTech.ContractId')
                                            ->where('IsDynamic', Contract::STATIC)
                                            ->pluck('ContractIdReference')->toArray();

                // brand change on update will result in
                // static contract will continue to have asset
                // asset will be removed from dynamic contract
                if ($manufacturerId != $oldManufacturerId &&
                    !$req->Commit &&
                    (count($dynamicContractsRefId) ||
                    count($staticContractsRefId))
                    ) {
                    return [
                        'DynamicContracts' => $dynamicContractsRefId,
                        'StaticContracts' => $staticContractsRefId
                    ];
                }

                if ($locationTypeId !== $oldLocationTypeId) {
                    // mark all dynamic contracts current ItemTech as deleted
                    ContractItemTech::whereIn('ContractId', $dynamicContracts)
                                    ->where('ItemTechId', $req->ItemTechId)
                                    ->update(['ContractItemTechStatus' => ContractItemTech::DELETED]);
                }
            }

            $supplierContract = Contract::where(
                                                [
                                                    'ContractTypeId' => 3,
                                                    'CompanyIdTo' => $req->SupplierId
                                                ])
                                ->whereIn('ContractId', $contractLocationIds)
                                ->pluck('ContractId')
                                ->toArray();
            $sPartnerContract = Contract::where(
                                                [
                                                    'ContractTypeId' => 2,
                                                    'CompanyIdTo' => $req->SupportPartnerId
                                            ])
                                ->whereIn('ContractId', $contractLocationIds)
                                ->pluck('ContractId')
                                ->toArray();
            $contractIds = array_merge($manufactContract, $supplierContract, $sPartnerContract);
            foreach ($contractIds as $contractId) {
                $contract = Contract::find($contractId);
                if ($contract->IsDynamic) {
                    $subs = Subscription::where('ClientId', $contract->ClientIdTo)->first();
                    if ($subs) {
                        $planSlot = $subs->planSlot ? $subs->planSlot->MaxAssets : 0;
                        $plan = $subs->plan->MaxAssets;
                        $assets = $planSlot + $plan;
                        $companyId = CompanyClientLink::where('ClientId', $contract->ClientIdTo)->first()->CompanyId;
                        $contracts = Contract::where('CompanyIdTo', $companyId)
                                    ->whereIn('ContractStatusId', [
                                                    Contract::contractStatus('Accept'),
                                                    Contract::contractStatus('Reactivate')
                                            ])
                                    ->pluck('ContractId')
                                    ->toArray();
                        $assetsShared = DB::table('ContractItemTech')
                                        ->whereIn('ContractId', $contracts)
                                        ->where('ContractItemTechStatus', 1)
                                        ->count();
                    }

                    if (($subs && $assetsShared < $assets) || !$subs) {
                        ContractItemTech::updateOrCreate(
                                                    [
                                                        'ContractId' => $contractId,
                                                        'ItemTechId' => $req->Type != 'Update'
                                                        ? $itemTechCreated->ItemTechId
                                                        : $req->ItemTechId],
                                                        ['ContractItemTechStatus' => ContractItemTech::ACTIVE
                                                    ]
                                                );
                        // Emit socket event for all partner with active contract
                        GetMemberAndPartnerForSharedAssets::dispatch(
                            !$req->has('AssetDiscoverySoftwareFromCommand') ? auth('api')->user()->UserId : $req->UserId,
                            $contract->ClientIdTo,
                            $getItemTechId);
                    } elseif ($subs && $assetsShared > $assets) {
                        ContractItemTech::updateOrCreate(
                                                    [
                                                        'ContractId' => $contractId,
                                                        'ItemTechId' => $req->Type != 'Update'
                                                        ? $itemTechCreated->ItemTechId
                                                        : $req->ItemTechId],
                                                        ['ContractItemTechStatus' => ContractItemTech::INACTIVE
                                                    ]);
                    }
                }
            }

            if ($req->Type === 'Update') {
                //update location in static contracts which have this technology(ItemTechId)
                $contractLocations = ContractLocation::where('LocationTypeId', $locationTypeId)
                                    ->pluck('ContractId')
                                    ->toArray();
                $staticContracts = ContractItemTech::join(
                                    'Contract as c',
                                    'c.ContractId', '=', 'ContractItemTech.ContractId'
                                    )
                    ->join('ContractLocation as cl', 'cl.ContractId', '=', 'c.ContractId')
                    ->where('ItemTechId', $req->ItemTechId)
                    ->where('ContractStatusId', Contract::ACTIVE)
                    ->where('IsDynamic', Contract::STATIC)
                    ->whereNotIn('c.ContractId', $contractLocations)
                    ->distinct()
                    ->selectRaw('c.ContractId, ' . $locationTypeId . ' as LocationTypeId')->get()->toArray();
                ContractLocation::insert($staticContracts);
            }

            // create dynamic attribute values in ItemTechAttributes table
            $itemTechAttributeCreated = static::createItemtechAttributes(
                                        $except,
                                        $req->all(),
                                        $req->Type != 'Update'
                                        ? $itemTechCreated->ItemTechId
                                        : $req->ItemTechId
                                    );

            $fileNames = array();
            $oldFiles = DB::table('ItemTechDocumentLink')
                        ->where('ItemTechId', $req->ItemTechId)
                        ->pluck('DocumentOriginalName')
                        ->toArray();
            $remainFiles = DB::table('ItemTechDocumentLink')
                            ->where('ItemTechId', $req->ItemTechId)
                            ->whereNotIn(
                                        'DocumentBucketKey',
                                        $req->ItemTechDeleteDoc
                                        ? $req->ItemTechDeleteDoc
                                        : []
                                    )
                            ->pluck('DocumentOriginalName')
                            ->toArray();
            foreach ($req->ItemTechDocLink as $file) {
                // if DocumentLinkDB is not present then it means image already uploaded
                if (array_key_exists('DocumentLinkDB', $file)) {
                    array_push($fileNames, [
                        'DocumentBucketKey' => $file['DocumentBucketKey'],
                        'DocumentLink' => $file['DocumentLinkDB'],
                        'DocumentOriginalName' => $file['DocumentOriginalName'],
                        'ItemTechId' => $req->Type != 'Update' ? $itemTechCreated->ItemTechId : $req->ItemTechId
                    ]);
                }
            }

            // If technology parameter has ItemTechDeleteDoc
            // param then on save remove all selected files from database and S3
            if ($req->ItemTechDeleteDoc && count($req->ItemTechDeleteDoc)) {
                $newParamForRemoveFiles = new \stdClass;
                $newParamForRemoveFiles->DocumentBucketKey = $req->ItemTechDeleteDoc;
                self::removeFiles($newParamForRemoveFiles);
            }
            // Emit socket for
            // all team members:-
            GetMemberAndPartnerForSharedAssets::dispatch(
                !$req->has('AssetDiscoverySoftwareFromCommand') ? auth('api')->user()->UserId : $req->UserId,
                !$req->has('AssetDiscoverySoftwareFromCommand')?
                    auth('api')->user()->userClientLink->ClientId:
                    $req->ClientId,
                $getItemTechId);
            $newImages = implode(',',
                array_merge($remainFiles,
                    array_map(fn ($q) => $q['DocumentOriginalName'], $fileNames)
                )
            );
            if ($req->Type == 'Update' || $itemTechCreated && $itemTechAttributeCreated) {
                Log::channel('bulk-upload-tech')->info('check asset and group attributes created', [
                    'Object' => array($itemTechCreated, $itemTechAttributeCreated, $req->Type),
                    'Timestamp' => now('UTC')
                ]);
                // delete images and create new list of images as old(which will not delete) + new(to be uploaded)
                if ($req->Type == 'Update' && $req->has('ItemTechDeleteDoc') && count($req->ItemTechDeleteDoc)) {
                    static::insertInLog(
                        $req->ItemTechId,
                        'Attachment Removed',
                        $attr['LifeCycleStatusId'],
                        $attr['Comment'],
                        $user->UserId,
                        now(),
                        implode(',', $oldFiles),
                        $newImages,
                        null,
                        null
                    );
                }
                // create entry in itemtechdocumentlink table if docs uploaded
                if ($req->has('ItemTechDocLink') && count($req->ItemTechDocLink)) {
                    if ($req->Type == 'Update') {
                        static::insertInLog(
                            $req->ItemTechId,
                            'New Attachment',
                            $attr['LifeCycleStatusId'],
                            $attr['Comment'],
                            $user->UserId,
                            now(),
                            implode(',', $oldFiles),
                            $newImages,
                            null,
                            null
                        );
                    }
                    DB::table('ItemTechDocumentLink')
                        ->insert($fileNames);
                }

                if ($req->Type != 'Update') {
                    // insert current created tech in itemtechhierarchy as child with no parent
                    DB::table('ItemTechHierarchy')
                        ->insert(['ItemTechChildId' => $itemTechCreated->ItemTechId, 'ClientId' => $clientId]);

                    $parent = DB::table('ItemTech')
                                ->where(
                                    'ItemTechId',
                                        $req->has('ItemTechParentId') ?
                                            $req->ItemTechParentId :
                                            $req->ItemTechId
                                )->first();
                    // if ItemTechParentId exists then parent exists of current tech
                    if ($req->has('ItemTechParentId')) {
                        DB::table('ItemTechHierarchy')
                            ->insert([
                                'ItemTechChildId' => $itemTechCreated->ItemTechId,
                                'ItemTechParentId' => $req->ItemTechParentId,
                                'ClientId' => $clientId
                        ]);
                        static::insertInLog(
                            $itemTechCreated->ItemTechId,
                            'New Parent',
                            $itemTechCreated->LifeCycleStatusId,
                            $itemTechCreated->Comment,
                            $itemTechCreated->UpdatedBy,
                            $itemTechCreated->UpdatedAt,
                            '',
                            ItemTechLog::setValue('Components', $parent->BrandProductId),
                            null,
                            null,
                            1
                        );
                        static::insertInLog(
                            $req->ItemTechParentId,
                            'New Component',
                            $parent->LifeCycleStatusId,
                            $parent->Comment,
                            $parent->UpdatedBy,
                            $parent->UpdatedAt,
                            '',
                            ItemTechLog::setValue('Components', $itemTechCreated->BrandProductId),
                            null,
                            null,
                            1
                        );
                    } elseif ($req->has('ParentToBeCreated')) {
                        DB::table('ItemTechHierarchy')
                            ->insert([
                                'ItemTechChildId' => $req->ItemTechId,
                                'ItemTechParentId' => $itemTechCreated->ItemTechId,
                                'ClientId' => $clientId
                            ]);
                        static::insertInLog(
                            $itemTechCreated->ItemTechId,
                            'New Component',
                            $itemTechCreated->LifeCycleStatusId,
                            $itemTechCreated->Comment,
                            $itemTechCreated->UpdatedBy,
                            $itemTechCreated->UpdatedAt,
                            '',
                            ItemTechLog::setValue('Components', $parent->BrandProductId),
                            null,
                            null,
                            1
                        );
                        static::insertInLog(
                            $parent->ItemTechId,
                            'New Parent',
                            $parent->LifeCycleStatusId,
                            $parent->Comment,
                            $parent->UpdatedBy,
                            $parent->UpdatedAt,
                            '',
                            ItemTechLog::setValue('Components', $itemTechCreated->BrandProductId),
                            null,
                            null,
                            1
                        );
                    }
                }
                static::createUpdateTechCost(
                    $req,
                    $req->all(),
                    $req->Type != 'Update' ? $itemTechCreated->ItemTechId : $req->ItemTechId,
                    $exceptCost
                );
                $clients = Contract::where('ClientIdFrom', $clientId)
                                ->whereIn('ContractStatusId',
                                    [
                                        Contract::ACCEPTED,
                                        Contract::ACTIVE,
                                        Contract::REACTIVATED
                                    ])
                                ->pluck('ClientIdTo')->toArray();
                Redis::set('updateTechChart: ' . $clientId, json_encode($clients));
                Redis::set('updateSharedTechChart: ' . $clientId, json_encode($clients));
                AssetTriggerJob::dispatch();
                DB::commit();
                Log::channel('bulk-upload-tech')->info(
                    $req->Type != 'Update' ? $itemTechCreated->ItemTechId : $req->ItemTechId, [
                    'Object' => 'This line suggests current record has been committed to database.',
                    'Timestamp' => now('UTC')
                ]);

                if ($req->Type !== UPDATE) {
                    static::techAlert(
                        $req->BrandProductId,
                        isset($assignedUser) && $assignedUser ? $assignedMemberClientId : null,
                        isset($assignedUser) && $assignedUser ? $assignedUser->UserId : null,
                        'Create',
                        $itemTechCreated->ItemTechId,
                        $user->UserId,
                        $clientId
                    );
                } else {
                    if ($locationChange){
                        static::techAlert(
                            $req->BrandProductId,
                            isset($assignedUser) && $assignedUser ? $assignedMemberClientId : null,
                            $itemAssigned->UserId,
                            UPDATE_LOCATION,
                            $req->ItemTechId,
                            $user->UserId,
                            $clientId,
                            'Location'
                        );
                    }
                    else {
                        static::techAlert(
                            $req->BrandProductId,
                            isset($assignedUser) && $assignedUser ? $assignedMemberClientId : null,
                            isset($assignedUser) && $assignedUser ? $assignedUser->UserId : null,
                            'Update',
                            $req->ItemTechId,
                            $user->UserId,
                            $clientId
                        );
                    }
                }

                $assetId =  ItemTech::where(
                            'ItemtechId',
                            $req->Type != 'Update'
                            ? $itemTechCreated->ItemTechId
                            : $req->ItemTechId
                        )->first();
                ExportFiles::dispatch(
                    TECH_ADDED,
                    [],
                    $user,
                    TECH_ADDED,
                    $user->UserId,
                    [
                        'ItemTechId' => $req->Type != 'Update' ? $itemTechCreated->ItemTechId : $req->ItemTechId,
                        'ID' => $req->Id,
                        'AssetId' => $req->Type != 'Update' ? $assetId->AssetId : $req->AssetId,
                        'Entity' => $req->Entity
                    ]
                );

                /**
                 * This section of code checks the asset limit.
                 * If the asset limit reaches a specific value (25, 50, 75, 90),
                 * it will generate a new notification.
                */
                $AssetLimitNotification = ClientAlertConfig::where(
                    'ClientId', $clientId
                )->first('AssetLimitNotification');

                /* If the AssetLimitNotification column is empty,
                it means that the client has disabled notifications for certain asset limit.*/
                if ($AssetLimitNotification && $AssetLimitNotification['AssetLimitNotification']){
                    $assetsInfo = self::getTechCount($req);
                    $technologyCount = $assetsInfo['TechnologyCount'];
                    $maxAssets = $assetsInfo['MaxAssets'];

                    // Calculate the percentage of technology utilization
                    $percentageOfTechnologyUsed = ($technologyCount / $maxAssets) * 100;
                    $percentageOfTechnologyUsed = (int)$percentageOfTechnologyUsed;

                    // Check if the usage percentage exceeds the asset limit notification threshold
                    $limitValue = (int)$AssetLimitNotification['AssetLimitNotification'];
                    if ($percentageOfTechnologyUsed == $limitValue){
                        AssetLimitNotification::dispatch($clientId, $limitValue);
                    }
                }

                if ($isBulkEdit){
                    return true;
                }
                return [
                    'ItemTechId' => $req->Type != 'Update' ? $itemTechCreated->ItemTechId : $req->ItemTechId,
                    'ItemTechParentId' => $req->ItemTechParentId,
                    'BrandName' => $req->BrandName,
                    'ProductId' => $req->ProductId,
                    'AssetId' => $req->Type != 'Update' ? $assetId->AssetId : $req->AssetId

                ];
            }
            DB::rollBack();
            Log::channel('bulk-upload-tech')->info('asset record roll back', [
                'Object' => 'This line suggests
                            current record has been rolled back from database.',
                'Timestamp' => now('UTC')
            ]);
            return false;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * check if asset(s) exists with same serial number or asset id
     * @param req Request
     */
    public static function findAssetWithSameSerialOrAssetId($req, $clientId)
    {
        try {
            $dynamicAttributes = array_filter(array_keys($req->all()), fn ($q) => str_starts_with($q, 'DYNA_'));
            $assets = [];
            $isSerialNoExists = false;
            $isMacAddressExists = false;
            foreach ($dynamicAttributes as $attribute) {
                $attr = str_replace('DYNA_', '', $attribute);
                $techAttribue = TechAttributes::findorFail($attr);
                if (($techAttribue->AttributeName == 'Serial Number' ||
                    $techAttribue->AttributeName == TechAttributes::SERIAL_NO) &&
                    !is_null($req->{$attribute})
                    ) {
                    $itemTech = ItemTech::where([
                        'ClientId' => !$req->has('AssetDiscoverySoftwareFromCommand') ?
                                            auth('api')->user()->userClientLink->ClientId : $req->ClientId,
                        'BrandId' => $req->BrandId,
                        'BrandProductId' => $req->BrandProductId,
                    ])->where('ItemTechId', '<>', $req->ItemTechId)->pluck('ItemTechId')->toArray();
                    $serialNoAssets = ItemTechAttributes::whereIn('ItemTechId', $itemTech)
                        ->where('AttributeId', $attr) // check only serial no/number
                        ->where('TechAttributeValue', $req->{$attribute}) // don;t check against null values
                        ->pluck('TechAttributeValue', 'ItemTechId')->toArray();
                    $isSerialNoExists = count($serialNoAssets) ? true : false;
                    foreach ($serialNoAssets as $asset => $attributeValue) {
                        array_push($assets, $asset);
                    }
                } elseif (($techAttribue->AttributeName == MAC_ADDRESS) && !is_null($req->{$attribute})) {
                    $itemTech = ItemTech::where([
                        'ClientId' => !$req->has('AssetDiscoverySoftwareFromCommand') ?
                                            auth('api')->user()->userClientLink->ClientId : $req->ClientId,
                    ])->where('ItemTechId', '<>', $req->ItemTechId)->pluck('ItemTechId')->toArray();
                    $macAddressAssets = ItemTechAttributes::whereIn('ItemTechId', $itemTech)
                        ->where('AttributeId', $attr) // check only serial no/number
                        ->where('TechAttributeValue', $req->{$attribute}) // don;t check against null values
                        ->pluck('TechAttributeValue', 'ItemTechId')->toArray();
                    $isMacAddressExists = count($macAddressAssets) ? true : false;
                    foreach ($macAddressAssets as $asset => $attributeValue) {
                        array_push($assets, $asset);
                    }
                }
            }

            $assetIdAssets = ItemTech::where('ClientId', $clientId)
                ->where('AssetId', $req->AssetId)
                ->where('ItemTechId', '<>', $req->ItemTechId)
                ->pluck('ItemTechId')->toArray();
            $isAssetIdExists = count($assetIdAssets) ? true : false;
            return [
                'assetIds' => array_merge($assets, $assetIdAssets),
                'isSerialNoExists' => $isSerialNoExists,
                'isMacAddressExists' => $isMacAddressExists,
                'isAssetIdExists' => $isAssetIdExists
            ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * update item with new partners
     *
     * @param arrayofSupplierSupport,itemTechId
     * @return bool
     */
    public static function getItemPartners(
        $arr,
        $itemTechId,
        $type = null,
        $itemTech = null,
        $attr = [],
        $assigned = null,
        $department = null
    )
    {
        try {
            $oldData = ItemTech::where('ItemTechId', $itemTechId)->first();
            $data = ItemTech::where('ItemTechId', $itemTechId)->update($arr);
            // this condition is executed when supplier/support partner is updated from edit page
            if ($type == 'Update') {
                if (array_key_exists('SupplierId', $arr) && $oldData->SupplierId != $arr['SupplierId']) {
                    static::insertInLog(
                        $itemTechId,
                        'SupplierId',
                        $attr['LifeCycleStatusId'],
                        $attr['Comment'],
                        $attr['UpdatedBy'],
                        now(),
                        ItemTechLog::setValue('SupplierId', $itemTech->{'SupplierId'}),
                        ItemTechLog::setValue('SupplierId', $arr['SupplierId']),
                        $assigned,
                        $department
                    );
                }

                if (array_key_exists('SupportPartnerId', $arr) &&
                    $oldData->SupportPartnerId != $arr['SupportPartnerId']) {
                    static::insertInLog(
                        $itemTechId,
                        'SupportPartnerId',
                        $attr['LifeCycleStatusId'],
                        $attr['Comment'],
                        $attr['UpdatedBy'],
                        now(),
                        ItemTechLog::setValue('SupportPartnerId', $itemTech->{'SupportPartnerId'}),
                        ItemTechLog::setValue('SupportPartnerId', $arr['SupportPartnerId']),
                        $assigned,
                        $department
                    );
                }
            }

            // this condition executes when this method is executed from item-partners API
            // when supplier/support partner is upated from partners tab in details section
            if ($type == 'external') {
                $itemTech       = ItemTech::find($itemTechId);
                if (array_key_exists('SupplierId', $arr) && $oldData->SupplierId != $arr['SupplierId']) {
                    static::insertInLog(
                        $itemTechId,
                        'SupplierId',
                        $itemTech->LifeCycleStatusId,
                        $itemTech->Comment,
                        $itemTech->UpdatedBy,
                        now(),
                        ItemTechLog::setValue('SupplierId', $oldData->{'SupplierId'}),
                        ItemTechLog::setValue('SupplierId', $itemTech['SupplierId']),
                        $itemTech->ItemAssignedId,
                        $itemTech->DepartmentId
                    );
                }

                if (array_key_exists('SupportPartnerId', $arr) &&
                    $oldData->SupportPartnerId != $arr['SupportPartnerId']) {
                    static::insertInLog(
                        $itemTechId,
                        'SupportPartnerId',
                        $itemTech->LifeCycleStatusId,
                        $itemTech->Comment,
                        $itemTech->UpdatedBy,
                        now(),
                        ItemTechLog::setValue('SupportPartnerId', $oldData->{'SupportPartnerId'}),
                        ItemTechLog::setValue('SupportPartnerId', $itemTech['SupportPartnerId']),
                        $itemTech->ItemAssignedId,
                        $itemTech->DepartmentId
                    );
                }
                $supplier = checkItemSharedInContract(
                        $itemTech->SupplierId,
                        $itemTechId,
                        Contract::ENDUSER_TO_SUPPLIER
                    );
                $supportPartner = checkItemSharedInContract(
                                $itemTech->SupportPartnerId,
                                $itemTechId,
                                Contract::ENDUSER_TO_SUPPORTPARTNER
                            );
                // Socket Events
                $getContractId  = getContractIds($itemTechId, ItemTech::NOTREQUIRED);
                foreach ($getContractId as $contractId) {
                    $contract = Contract::find($contractId);
                    if ($contract->IsDynamic) {
                        // Emit socket event for all partner with active contract
                        GetMemberAndPartnerForSharedAssets::dispatch(
                                    auth('api')->user()->UserId,
                                    $contract->ClientIdTo,
                                    $itemTechId
                                );
                    }
                }
                // Emit socket for all team members:-
                GetMemberAndPartnerForSharedAssets::dispatch(
                            auth('api')->user()->UserId,
                            auth('api')->user()->userClientLink->ClientId,
                            $itemTechId
                        );
                return [
                    'SupplierId'         => $itemTech->SupplierId,
                    'SupportPartnerId'   => $itemTech->SupportPartnerId,
                    'sharedWithSupplier' => $supplier ? true : false,
                    'sharedWithSupport'  => $supportPartner ? true : false,
                ];
            }
            return $data;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * insert or update tech cost
     */
    public static function createUpdateTechCost($req, $attributes, $itemTechId, $attributeKeys)
    {
        try {
            DB::beginTransaction();
            $updateAlert = false;
            $techCostLink = TechCostItemTechLink::where('ItemTechId', $itemTechId)->first();
            $techCostId = $techCostLink ? $techCostLink->TechCostId : null;
            $costData = $req->only(
                            'CostTypeId',
                            'PaymentTypeId',
                            'PaymentPeriodId',
                            'FirstPaymentDate',
                            'LastPaymentDate',
                            'BudgetPaymentValue',
                            'LastActualPaymentValue',
                            'ActualPaymentCurrencyID',
                            'BudgetCurrencyID',
                            'RenewalDate',
                            'PaymentPartnerId'
                        );
            if (!$req->has('AssetDiscoverySoftwareFromCommand')) {
                $user = auth('api')->user();
                $clientId = $user->userClientLink->ClientId;
                $costData['ClientId'] = $clientId;
            } else {
                $costData['ClientId'] = $req->ClientId;
            }
            // Replace the comma from string and convert it into a double data type
            $costData['BudgetPaymentValue'] = $req->BudgetPaymentValue
                                            ? (float)str_replace(',', '', $req->BudgetPaymentValue)
                                            : null;
            $costData['LastActualPaymentValue'] = $req->LastActualPaymentValue
                                                ? (float)str_replace(',', '', $req->LastActualPaymentValue)
                                                : null;
            $item = ItemTech::find($itemTechId);
            if ($req->has('UI')) {
                $item->UpdatedBy = auth('api')->user()->UserId;
            }
            // update changed attributes in itemtechlog table
            if ($techCostId) {
                $techCostDetails = TechCost::find($techCostId);
                foreach ($costData as $key => $val) {
                    if ($techCostDetails->{$key} != $val) {
                        $updateAlert = true;
                        static::insertInLog(
                            $itemTechId,
                            $key,
                            $item->LifeCycleStatusId,
                            $item->Comment,
                            $item->UpdatedBy,
                            $item->UpdatedAt,
                            ItemTechLog::setValue($key, $techCostDetails->{$key}),
                            ItemTechLog::setValue($key, $costData[$key]),
                            null,
                            null
                        );
                    }
                }
            }

            $techCost = TechCost::updateOrCreate(['TechCostId' => $techCostId], $costData);
            $attributes['TechCostId'] = $techCostId ?? $techCost->TechCostId;
            // insert dynamic sttributes
            static::createTechCostAttributes($attributeKeys, $attributes, $techCostId, $item);

            if (!$techCostId) {
                TechCostItemTechLink::create(
                    [
                        'ClientId' => !$req->has('AssetDiscoverySoftwareFromCommand') ?
                                            auth('api')->user()->userClientLink->ClientId:
                                            $req->ClientId,
                        'ItemTechId' => $itemTechId,
                        'TechCostId' => $techCost->TechCostId
                    ]
                );
            }

            if ($techCost) {
                DB::commit();
                return true;
            }
            DB::rollBack();
            return false;
        } catch (\Exception $e) {
            DB::rollBack();
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * insert cost dynamic attributes in techcostattribute table
     */
    public static function createTechCostAttributes($attributeKeys, $attributes, $techCostId, $item)
    {
        try {
            //check if dynamic attributes exists in table or not
            $techCostDBAttribute = TechCostAttribute::where('TechCostId', $techCostId)
                                ->pluck('CostTypeAttributeId')
                                ->toArray();
            $costAttributes = DB::table('CostTypeAttributeLink')
                        ->where('CostTypeId',
                                isset($attributes['OldCostTypeId']) &&
                                $attributes['OldCostTypeId']
                                ? $attributes['OldCostTypeId']
                                : null
                            )
                        ->where('Status', ACTIVE)
                        ->where('CostTypeAttributeId', '<>', CostTypeAttribute::COST_CENTER)
                        ->pluck('CostTypeAttributeId')->toArray();

            $allAttrs = preg_replace(
                        '/^TECHDYNA_/',
                        '',
                        array_filter(
                        $attributeKeys,
                        fn($el) => str_starts_with($el, 'TECHDYNA_')
                        )
                    );

            // taking difference to check if old attributes can be logged
            $oldAttrs = array_diff($allAttrs, $costAttributes);

            // filter attribute Ids which are present in db not in request, insert these, update rest
            $attrs = array_filter($allAttrs, fn ($el) => !in_array($el, $techCostDBAttribute));
            $costTypeAttribute = array();
            $updateAlert = false;
            foreach ($attrs as $attr) {
                $costTypeAttr = CostTypeAttribute::find($attr);
                $data = array();
                $data['ClientId'] = !array_key_exists('AssetDiscoverySoftwareFromCommand', $attributes) ?
                                        auth('api')->user()->userClientLink->ClientId:
                                        $attributes['ClientId'];
                $data['TechCostId'] = $attributes['TechCostId'];
                $data['CostTypeAttributeId'] = $costTypeAttr->CostTypeAttributeId;
                $data['CostTypeAttributeValue'] = $attributes['TECHDYNA_' . $attr];
                array_push($costTypeAttribute, $data);
            }

            // log attribute if as added if it was previously added and later deleted, then added again
            foreach($oldAttrs as $attr) {
                $costTypeAttr = CostTypeAttribute::find($attr);
                static::insertInLog(
                    $item->ItemTechId,
                    $costTypeAttr->CostTypeAttributeName.'$$Add',
                    $item->LifeCycleStatusId,
                    $item->Comment,
                    $item->UpdatedBy,
                    $item->UpdatedAt,
                    $attributes['TECHDYNA_' . $attr],
                    $attributes['TECHDYNA_' . $attr] ?? '',
                    null,
                    null
                );
            }

            if (count($costTypeAttribute) > 0) {
                Log::channel('bulk-upload-tech')->info('Asset cost attributes', [
                    'Object' => $costTypeAttribute,
                    'Timestamp' => now('UTC'),
                    'Type' => 'Cost-attributes-saved'
                ]);
                TechCostAttribute::insert($costTypeAttribute);
            }

            if (isset($attributes['OldCostTypeId']) &&
                $attributes['OldCostTypeId'] &&
                $attributes['OldCostTypeId'] != $attributes['CostTypeId']
                ) {
                $oldCostAttributes = DB::table('CostTypeAttributeLink as ctl')
                        ->join('CostTypeAttribute as ct', 'ct.CostTypeAttributeId', 'ctl.CostTypeAttributeId')
                        ->where('CostTypeId', $attributes['OldCostTypeId'])
                        ->where('ctl.Status', ACTIVE)
                        ->where('ct.Status', ACTIVE)
                        ->where('ct.CostTypeAttributeId', '<>', CostTypeAttribute::COST_CENTER)
                        ->pluck('CostTypeAttributeName', 'ct.CostTypeAttributeId')->toArray();

                foreach($oldCostAttributes as $oldAttrId => $oldAttributeName) {
                    if (!in_array($oldAttrId, $allAttrs)) {
                        $techCostAttr = TechCostAttribute::where([
                            'TechCostId' => $techCostId,
                            'CostTypeAttributeId' => $oldAttrId
                        ])->first();
                        TechCostAttribute::where([
                            'TechCostId' => $techCostId,
                            'CostTypeAttributeId' => $oldAttrId
                        ])->update(['CostTypeAttributeValue' => '']);
                        static::insertInLog(
                            $item->ItemTechId,
                            $oldAttributeName.'$$Del',
                            $item->LifeCycleStatusId,
                            $item->Comment,
                            $item->UpdatedBy,
                            $item->UpdatedAt,
                            $techCostAttr->CostTypeAttributeValue ?? '', '',
                            null,
                            null
                        );
                    }
                }
            }

            foreach ($techCostDBAttribute as $attr) {
                $costTypeAttr = CostTypeAttribute::find($attr);
                if (in_array('TECHDYNA_' . $attr, array_keys($attributes))) {
                    $techCostAttr = TechCostAttribute::where([
                            'TechCostId' => $techCostId,
                            'CostTypeAttributeId' => $attr
                        ])->first();
                    if ($techCostAttr && $techCostAttr->CostTypeAttributeValue != $attributes['TECHDYNA_' . $attr]) {
                        static::insertInLog(
                            $item->ItemTechId,
                            $costTypeAttr->CostTypeAttributeName,
                            $item->LifeCycleStatusId,
                            $item->Comment,
                            $item->UpdatedBy,
                            $item->UpdatedAt,
                            $techCostAttr->CostAttributeValue,
                            $attributes['TECHDYNA_' . $attr] ?? '',
                            null,
                            null
                        );
                    }
                    $techCostAttr->update(['CostTypeAttributeValue' => $attributes['TECHDYNA_' . $attr]]);
                }
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * insert dynamic attributes value in ItemTechAttributes table
     */
    public static function createItemtechAttributes($attributeKeys, $attributes, $itemTechId)
    {
        try {
            $res = preg_replace('/^DYNA_/', '', array_filter($attributeKeys, fn($el) => str_starts_with($el, 'DYNA_')));
            $array = array();
            $updateAlert = false;
            foreach ($res as $row) {
                $attributeInfo = TechAttributes::find($row);
                $createAttr = array();
                $dataType = $attributeInfo->DataType;
                $createAttr['UnitOfMeasure'] = $attributeInfo->UnitOfMeasure;
                if ($attributes['DYNA_' . $row]) {
                    if ($dataType == 'Date' || $dataType == 'DateTime') {
                        $createAttr['TechAttributeValue'] = static::changeDateFormat($attributes['DYNA_' . $row]);
                    } else {
                        $createAttr['TechAttributeValue'] = $attributes['DYNA_' . $row];
                    }
                } else {
                    $createAttr['TechAttributeValue'] = '';
                }
                $createAttr['AttributeId'] = $row;
                $createAttr['ItemTechId'] = $itemTechId;
                array_push($array, $createAttr);
            }

            if ($attributes['Type'] != 'Update') {
                Log::channel('bulk-upload-tech')->info('Asset attributes', [
                    'Object' => $array,
                    'Timestamp' => now('UTC'),
                ]);
                $itemTechAttribute = ItemTechAttributes::insert($array);
                Log::channel('bulk-upload-tech')->info('Group attributes created', [
                    'Object' => $itemTechAttribute,
                    'Timestamp' => now('UTC')
                ]);
            } else {
                $itemTechAttribute = null;
                $item = ItemTech::find($itemTechId);

                // check if productid changed
                // if yes then mark old attribute as deleted in log table if not in new attributes list
                if ($attributes['OldBrandProductId'] != $attributes['BrandProductId']) {
                    $product = BrandProductMaster::where('BrandProductId', $attributes['OldBrandProductId'])->first();
                    //global data associated with tech type only
                    $techAttributes = TechTypeTechAttributeLink::with('techAttribute')
                                    ->where(['TechTypesId' => $product->TechTypesId])
                        ->whereHas('techAttribute', fn ($q) => $q->where('TechAttributesStatus', 'Active'))
                        ->pluck('TechAttributeId')->toArray();
                    //global data associated with tech group and tech type
                    $techGroupLinkId = TechGroupTechTypeLink::where(
                                        [
                                            'TechGroupId' => $product->TechGroupId,
                                            'TechTypesId' => $product->TechTypesId
                                        ]
                                    )->first();
                    if ($techGroupLinkId) {
                        $groupAndTypeLinkedAttributes = TechGroupTypeTechAttrbuteLink::with('techAttribute')
                            ->where([
                                'TechGroupTypeId' => $techGroupLinkId->TechGroup_TechType_LinkId,
                                'Status' => 'Active'
                            ])->whereHas('techAttribute', fn ($q) => $q->where('TechAttributesStatus', 'Active'))
                            ->pluck('TechAttributeId')->toArray();
                    }
                    $techAttributes = array_unique(
                        array_merge(
                            $techAttributes,
                            isset($groupAndTypeLinkedAttributes) ? $groupAndTypeLinkedAttributes : []
                        )
                    );

                    foreach($techAttributes as $attributeId) {
                        if (!in_array($attributeId, $res)) {
                            $itemAttribute = ItemTechAttributes::where([
                                'AttributeId' => $attributeId,
                                'ItemTechId' => $itemTechId
                            ])->first();
                            ItemTechAttributes::where([
                                'AttributeId' => $attributeId,
                                'ItemTechId' => $itemTechId
                            ])->update(['TechAttributeValue' => '']);
                            static::insertInLog(
                                $attributes['ItemTechId'],
                                TechAttributes::find($attributeId)->AttributeName.'$$Del',
                                $item->LifeCycleStatusId,
                                $item->Comment,
                                $item->UpdatedBy,
                                $item->UpdatedAt,
                                is_null($itemAttribute) ? '' : $itemAttribute->TechAttributeValue,
                                '',
                                null,
                                null
                            );
                        }
                    }

                    // check if OCS attribute was part of tech but not product, so on edit remove it
                    $ocsAttributes = DB::table('TechAttributes')
                        ->selectRaw(
                                    'TechAttributesId as TechAttributeId,
                                    AttributeName as Name,
                                    DataType as Type,
                                    Null as ValueList,
                                    IsMandatory as Mandatory,
                                    TechAttributesStatus as Status,
                                    null as DisplayOrder,
                                    null as GroupName,
                                    max_length as maxlength,
                                    UnitOfMeasure'
                                )
                        ->whereIn('AttributeName', ['Computer/Host Name', 'IP Address', 'Serial Number', 'Mac Address'])
                        ->where('TechAttributesStatus', User::Active)
                        // except for those which are already logged as deleted in log table from above code
                        ->whereNotIn('TechAttributesId', $techAttributes)
                        ->pluck('TechAttributeId')->toArray();

                    foreach($ocsAttributes as $attributeId) {
                        if (!in_array($attributeId, $res)) {
                            $itemAttribute = ItemTechAttributes::where([
                                    'AttributeId' => $attributeId,
                                    'ItemTechId' => $itemTechId
                                ])->first();
                            if ($itemAttribute && $itemAttribute->TechAttributeValue) {
                                ItemTechAttributes::where([
                                    'AttributeId' => $attributeId,
                                    'ItemTechId' => $itemTechId
                                    ])->update(['TechAttributeValue' => '']);
                                static::insertInLog(
                                    $attributes['ItemTechId'],
                                    TechAttributes::find($attributeId)->AttributeName.'$$Del',
                                    $item->LifeCycleStatusId,
                                    $item->Comment,
                                    $item->UpdatedBy,
                                    $item->UpdatedAt,
                                    $itemAttribute->TechAttributeValue,
                                    '',
                                    null,
                                    null
                                );
                            }
                        }
                    }

                    foreach($res as $attributeId) {
                        if (!in_array($attributeId, $techAttributes)) {
                            $itemAttribute = ItemTechAttributes::where([
                                'AttributeId' => $attributeId,
                                'ItemTechId' => $itemTechId
                            ])->first();
                            static::insertInLog(
                                $attributes['ItemTechId'],
                                TechAttributes::find($attributeId)->AttributeName.'$$Add',
                                $item->LifeCycleStatusId,
                                $item->Comment,
                                $item->UpdatedBy,
                                $item->UpdatedAt,
                                '',
                                is_null($itemAttribute) ? '' : $itemAttribute->TechAttributeValue,
                                null,
                                null
                            );
                        }
                    }
                }
                foreach ($array as $attr) {
                    $itemAttribute = ItemTechAttributes::where([
                        'ItemTechId' => $attributes['ItemTechId'],
                        'AttributeId' => $attr['AttributeId']
                        ])->first();

                    if ($itemAttribute && $itemAttribute->TechAttributeValue != $attr['TechAttributeValue']) {
                        static::insertInLog(
                            $attributes['ItemTechId'],
                            TechAttributes::find($attr['AttributeId'])->AttributeName,
                            $item->LifeCycleStatusId,
                            $item->Comment,
                            $item->UpdatedBy,
                            $item->UpdatedAt,
                            is_null($itemAttribute) ? '' : $itemAttribute->TechAttributeValue,
                            $attr['TechAttributeValue'],
                            null,
                            null
                        );
                    }
                    $itemTechAttribute = ItemTechAttributes::updateOrInsert([
                        'ItemTechId' => $attributes['ItemTechId'],
                        'AttributeId' => $attr['AttributeId']
                    ], $attr);
                }
            }

            if ($itemTechAttribute) {
                return true;
            }
            return false;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    // get date in format: 2021-05-26T18:30:00.000Z
    // return Y-m-d
    public static function changeDateFormat($value, $format=null)
    {
        try {
            if (!$value) {
                return null;
            }
            $date = new DateTime($value);
            if (!$format) {
                return $date->format("Y-m-d");
            } else {
                return $date->format($format);
            }
        } catch (\Exception $e) {
             throw new \Exception($e); //NOSONAR
        }
    }

    /**
     * upload tech files to s3
     */
    public static function uploadTechFiles($req)
    {
        try {
            $fileNames = array();
            foreach ($req->Files as $file) {
                $fileName = uniqid() . '.' . $file->getClientOriginalExtension();
                $file->storeAs('TechnologyDocs/'.generateClientFolderName(), $fileName, S3_PRIVATE_BUCKET);
                $oldNewFileName = array();
                $oldNewFileName['ItemTechId'] = $req->ItemTechId;
                $oldNewFileName['DocumentBucketKey'] = $fileName;
                $oldNewFileName['DocumentOriginalName'] = $file->getClientOriginalName();
                $oldNewFileName['DocumentLink'] = Storage::disk(S3_PRIVATE_BUCKET)
                                                ->temporaryUrl(
                                                    'TechnologyDocs/'
                                                    .generateClientFolderName().
                                                    $fileName,
                                                    now()->addMinutes(20)
                                                );
                $oldNewFileName['DocumentLinkDB'] = explode('?', $oldNewFileName['DocumentLink'])[0];
                array_push($fileNames, $oldNewFileName);
            }

            if ($req->ItemTechId) {
                DB::table('ItemTechDocumentLink')->insert(
                    array_map(function ($q) {
                        $q['DocumentLink'] = $q['DocumentLinkDB'];
                        unset($q['DocumentLinkDB']);
                        return $q;
                    }, $fileNames)
                );
                // Socket Events
                $getContractId  = getContractIds($req->ItemTechId);
                foreach ($getContractId as $contractId) {
                    $contract = Contract::find($contractId);
                    if ($contract->IsDynamic) {
                        // Emit socket event for all partner with active contract
                        GetMemberAndPartnerForSharedAssets::dispatch(
                            !$req->has('AssetDiscoverySoftwareFromCommand') ? auth('api')->user()->UserId : $req->UserId,
                            $contract->ClientIdTo,
                            $req->ItemTechId
                        );
                    }
                }
                // Emit socket for all team members:-
                GetMemberAndPartnerForSharedAssets::dispatch(
                    !$req->has('AssetDiscoverySoftwareFromCommand')
                    ? auth('api')->user()->UserId
                    : $req->UserId,
                    !$req->has('AssetDiscoverySoftwareFromCommand')
                    ? auth('api')->user()->userClientLink->ClientId
                    : $req->ClientId,
                    $req->ItemTechId
                );
            }
            return $fileNames;
        } catch (Exception $e) {
             throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * display all tech added by logged in client
     */
    private static function getAddedTechListing($req, $itemIds)
    {
        try {
            self::$query  = DB::table(DB::raw("(
                    select
                        distinct
                        `it`.`ClientId` AS `ClientId`,
                        `it`.`ItemTechId` AS `ItemTechId`,
                        `it`.`GroupName` AS `Item`,
                        `it`.`BrandName` AS `Brand`,
                        `it`.`DepartmentName` AS `Department`,
                        `hie`.`ItemTechParentId` AS `ItemTechParentId`,
                        `mas`.`ProductId` AS `ProductId`,
                        `mas`.`ProductDescription` AS `ProductDescription`,
                        `mas`.`EndOfLife` AS `EndOfLife`,
                        `it`.`ItemTechStatus` AS `ItemTechStatus`,
                        `it`.`LifeCycleStatusName` AS `Status`,
                        `a`.`LocationReference` AS `LocationID`,
                        `it`.`AssignedName` AS `AssignID`,
                        `ty`.`LocationTypeName` AS `LocationName`,
                        `it`.`SupplierId` AS `SupplierId`,
                        `com1`.`CompanyName` AS `SupplierName`,
                        `it`.`SupportPartnerId` AS `SupportPartnerId`,
                        `com2`.`CompanyName` AS `SupportPartnerName`,
                        `it`.`TechGroupId` AS `TechGroupId`,
                        `it`.`GroupName` AS `GroupName`,
                        `it`.`TechTypesId` AS `TechTypesId`,
                        `it`.`TechType` AS `TechType`,
                        `it`.`CreatedAt` AS `CreatedAt`,
                        `it`.`UpdatedAt` AS `UpdatedAt`,
                        `it`.`BrandId` AS `BrandId`,
                        `it`.`AssetId` AS `AssetId`,
                        `iatt`.`TechAttributeValue` AS `TechAttributeValue`,
                        `iatt`.`AttributeId` AS `AttributeId`,
                        `tatt`.`AttributeName` AS `AttributeName`,
                        `it`.`PurchaseDt` AS `PurchaseDt`,
                        `it`.`WarrantyEndDt` AS `WarrantyEndDt`,
                        `it`.`ItemAssignedUserId` AS `ItemAssignedUserId`,
                        `it`.`ItemAssignedId` AS `ItemAssignedId`,
                        `ai`.`TAG` AS `Agent`
                        from (((((((((`v_ItemTech` `it`
                            join `BrandProductMaster` `mas`
                                on((`it`.`BrandProductId` = `mas`.`BrandProductId`))))
                            join `ItemTechHierarchy` `hie`
                                on((`it`.`ItemTechId` = `hie`.`ItemTechChildId`)))
                            join `AddressBook` `a`
                                on((`a`.`AddressBookId` = `it`.`AddressBookId`)))
                            join `LocationType` `ty`
                                on((`a`.`LocationTypeId` = `ty`.`LocationTypeId`)))
                            left join `Company` `com1`
                                on(((`com1`.`CompanyId` = `it`.`SupplierId`)
                                    and (`com1`.`CompanyStatus` in ('Active','Invited')))))
                            left join `Company` `com2`
                                on(((`com2`.`CompanyId` = `it`.`SupportPartnerId`)
                                    and (`com2`.`CompanyStatus` in ('Active','Invited')))))
                            left join (
                                `ItemTechAttributes` `iatt`
                                    join `TechAttributes` `tatt`
                                        on(((`tatt`.`TechAttributesId` = `iatt`.`AttributeId`)
                                        and (`tatt`.`AttributeName` in ('Serial No.','Serial Number'))
                                        and (`tatt`.`TechAttributesStatus` = 1))))
                                    on((`iatt`.`ItemTechId` = `it`.`ItemTechId`)))
                            left join (
                                select ".config('database.connections.mysql_ocs.database').
                                        ".`matched_assets`.`ITEMTECHID` AS `ITEMTECHID`,
                                        ".config('database.connections.mysql_ocs.database').
                                        ".`matched_assets`.`HARDWARE_ID` AS `HARDWARE_ID`,
                                        row_number()
                                            OVER (
                                                PARTITION BY ".config('database.connections.mysql_ocs.database').
                                                ".`matched_assets`.`ITEMTECHID` )  AS `rn`
                                            from ".config('database.connections.mysql_ocs.database').
                                            ".`matched_assets`) `ma`
                                        on(((`ma`.`ITEMTECHID` = `it`.`ItemTechId`)
                                            and (`ma`.`rn` = 1))))
                            left join ".config('database.connections.mysql_ocs.database').
                                    ".`accountinfo` `ai`
                                on((`ma`.`HARDWARE_ID` = `ai`.`HARDWARE_ID`))
                                order by `it`.`ItemTechId`) as vd")
                )->select(
                    'vd.ClientId',
                    'vd.ItemTechId',
                    'vd.Item',
                    DB::raw("group_concat(vd.ItemTechParentId) as ItemTechParentId"),
                    'vd.Brand',
                    'vd.ProductDescription',
                    'vd.Department',
                    'vd.Status',
                    'vd.TechTypesId',
                    'vd.TechType',
                    DB::raw(
                            "CASE WHEN vd.ItemTechStatus = 'Deleted'
                            THEN 'Removed'
                            ELSE vd.ItemTechStatus
                            END as ItemTechStatus"
                        ),
                    DB::raw('LocationName as LocationId'),
                    DB::raw('AssignID as AssignId'),
                    'vd.ProductId',
                    'vd.AssetId',
                    'vd.CreatedAt',
                    'vd.BrandId',
                    'vd.Agent'
                )->groupByRaw('1,2,3,5,6,7,8,9,10,11,12,13,14,15,16,17,18');
            $perPageCount = !property_exists($req, 'PerPage') ? ItemTech::PAGE_COUNT_10 : $req->PerPage;
            self::$query = property_exists($req, 'Export') && $req->Export
                ? self::addfilter($req, $itemIds)->get()
                : self::addfilter($req, $itemIds)->paginate($perPageCount);

            $statusDisposed = \DB::table('v_LifeCycleStatus')
                ->where('TechType', 'Hardware')
                ->where('LifeCycleStatusName', 'Disposed')
                ->first()->LifeCycleStatusId;
            property_exists($req, 'Export') && $req->Export ? self::$query : self::$query->getCollection();

            self::$query->transform(function ($rec) use ($itemIds, $statusDisposed) {
                if (count($itemIds)) {
                    $rec->{'Permission'} = $itemIds[$rec->ItemTechId]->Permission;
                    if ($itemIds[$rec->ItemTechId]->Status == 2 || $itemIds[$rec->ItemTechId]->Status == 4) {
                        $rec->{'Status'} = $itemIds[$rec->ItemTechId]->Status;
                    }
                } else {
                    $rec->{'Permission'} = null;
                }
                if ($rec->TechType == 'Hardware') {
                    $rec->DisposalId = $statusDisposed;
                }
                $rec->linkedAssetStatus  = self::checkforLinkAssets($rec->ItemTechId) ? true : false;
                $rec->uuid = Uuid::unique(md5($rec->ItemTechId));
                return $rec;
            }
        );
            return self::$query;
        } catch (Exception $e) {
             throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    private static function checkforLinkAssets($assetId)
    {
        try {
            $childCount = ItemTechHierarchy::where('ItemTechParentId', $assetId)
                                ->where('ItemTechHierarchyStatus', '<>', ItemTech::DELETED)
                                ->where('ItemTechChildId', '!=', Null)
                                ->get()->count();
            $parentCount  = ItemTechHierarchy::where('ItemTechChildId', $assetId)
                                ->where('ItemTechHierarchyStatus', '<>', ItemTech::DELETED)
                                ->where('ItemTechParentId', '!=', Null)
                                ->get()->count();
            if ($parentCount > 0 || $childCount > 0) {
                return true;
            }

            return false;
        } catch (\Exception $e) {
            dd($e->getTraceAsString());
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }


    private static function addfilter($req, $itemIds)
    {
        try {
            // Listing Sorting:-
            if ((property_exists($req, 'Export') && $req->Export && $req->All) || (!property_exists($req, 'Export'))) {
                $req->Sort = (array)$req->Sort;
                $sort = getSorting($req->Sort, 'Brand', 'asc');
                if (property_exists($req, 'isRemovedAssets') && $req->isRemovedAssets && $sort['Column'] == 'Status') {
                    $sort['Column'] = "ItemTechStatus";
                }
            }
            if (property_exists($req, 'Export') && $req->Export) {
                $clientId = $req->ClientId;
            } else {
                $clientId = auth('api')->user()->userClientLink->ClientId;
            }
            $role = UserRoleLink::where('UserId', $req->UserId)->first()->RoleId;
            $searchItemAssignedId = '';
            if (isset($req->searchUserId) && $req->searchUserId != '') {
                $searchItemAssignedId = ItemAssigned::where('UserId', $req->searchUserId)
                    ->value('ItemAssignedId') ?? '';
            }
            if (isset($req->searchItemAssignedId) && $req->searchItemAssignedId != '') {
                $searchItemAssignedId = $req->searchItemAssignedId;
            }
            $permission = ClientUserModulePermission::where(
                            [
                                'UserRoleId' => $role,
                                'ModulePermissionId' => ClientUserModulePermission::TECHHNOLOGY
                            ])->first();
            return self::$query->leftJoin('TechCostItemTechLink as tci', 'tci.ItemTechId', '=', 'vd.ItemTechId')
                ->leftJoin('TechCost as tc', 'tci.TechCostId', '=', 'tc.TechCostId')
                ->leftJoin('v_ItemTechAttributes as ita', function ($join) {
                    $join->on('ita.ItemTechId', '=', 'vd.ItemTechId')
                            ->where('ita.AttributeName', '=', 'Product Version');
                })
                ->when($req->ItemTechStatus, fn ($q) => $q->whereNotIn('vd.ItemTechStatus', $req->ItemTechStatus))
                ->when(
                    count($itemIds) > 0,
                    fn ($q) => $q->whereIn('vd.ItemTechId', array_keys((array)$itemIds)),
                    fn ($q) => $q->when(
                        $clientId != ADMIN_CLIENT_ID ||
                        !$permission ||
                        (
                            $permission &&
                            $permission->Access != ClientUserModulePermission::ACTION
                        ),
                        fn ($q) => $q->where('vd.ClientId', $clientId)
                    )
                )
                ->when(
                    property_exists($req, 'SearchInput'),
                    fn ($q) => $q->where(fn ($q) => $q->where('Brand', 'like', "%{$req->SearchInput}%")
                        ->orWhere('vd.ProductId', 'like', "%{$req->SearchInput}%")
                        ->orWhere('AssignID', 'like', "%{$req->SearchInput}%")
                        ->orWhere('AssetId', 'like', "%{$req->SearchInput}%")
                        ->orWhere('vd.ProductDescription', 'like', "%{$req->SearchInput}%")
                        ->orWhere('vd.TechAttributeValue', 'like', "%{$req->SearchInput}%")
                        ->orWhere('ita.TechAttributeValue', 'like', "%{$req->SearchInput}%"))
                )
                // searchItemAssignedId is used to fetch data for particular Assign with ItemAssignId
                ->when($searchItemAssignedId != '', fn ($q) => $q->where('ItemAssignedId', $searchItemAssignedId))
                // ***** This method filters data based on the presence of asset discovery tag *****//
                ->when(isset($req->fetchOnlyDiscoverdAssets), function ($q) use ($req) {
                    return $q->where('Agent', $req->fetchOnlyDiscoverdAssets == '1' ? '!=' : '=', null);
                })
                ->when($req->GroupName, function ($q) use ($req) {
                    if (property_exists($req, 'WithoutChildGroup') && $req->WithoutChildGroup) {
                        $q->whereIn('Item', $req->GroupName);
                    } else {
                        $q->whereIn(
                                'vd.TechGroupId',
                                explode
                                (
                                    '/',
                                    DB::table('v_screen_1_Technology_SubGroups')
                                    ->where('GroupName', $req->GroupName)
                                    ->first()
                                    ->display_hierarchy
                                )
                            );
                    }
                })
                ->when(
                        property_exists($req, 'UserId') &&
                        UserRoleLink::where(
                                            'UserId',
                                            $req->UserId)->first()->RoleId === UserRole::ASSET_USER,
                                            fn ($q) => $q->where('ItemAssignedUserId',
                                            $req->UserId
                                        )
                        )
                ->when(
                    property_exists($req, 'ParentOrChildId'),
                    fn ($q) => $q->where('vd.ItemTechId', '<>', $req->ParentOrChildId)
                        ->whereNotIn('vd.ItemTechId',
                                    DB::table('ItemTechHierarchy')
                                    ->where('ItemTechParentId', $req->ParentOrChildId)
                                    ->where('ItemTechHierarchyStatus', '<>', ItemTech::DELETED)
                                    ->pluck('ItemTechChildId')
                                    ->toArray())
                        ->whereNotIn('vd.ItemTechId',
                                    DB::table('ItemTechHierarchy')
                                    ->where('ItemTechChildId', $req->ParentOrChildId)
                                    ->where('ItemTechHierarchyStatus', '<>', ItemTech::DELETED)
                                    ->pluck('ItemTechParentId')
                                    ->filter(fn ($q) => $q != null)
                                    ->toArray())
                )
                ->when(
                        property_exists($req, 'TechTypes') &&
                        count($req->TechTypes) > 0,
                        fn ($q) => $q->whereIn('vd.TechType', $req->TechTypes)
                    )
                ->when(
                        (
                            property_exists($req, 'Export') &&
                            $req->Export && $req->All
                        ) ||
                        (!property_exists($req, 'Export')),
                        fn ($q) => $q->orderBy($sort['Column'], $sort['Value']),
                        fn ($q) => $q->orderBy('Brand', 'asc')
                    )
                ->when(
                        property_exists($req, 'Suppliers') &&
                        count($req->Suppliers) > 0,
                        fn ($q) => $q->whereIn('vd.SupplierName', $req->Suppliers)
                    )
                ->when($req->Manufacturer && count($req->Manufacturer) > 0, function ($q) use ($req) {
                    $brands = Company::whereIn('CompanyName', $req->Manufacturer)
                        ->join('CompanyBrand as cb', 'cb.CompanyId', '=', 'Company.CompanyId')
                        ->join('Brand as b', 'b.BrandId', '=', 'cb.BrandId')
                        ->pluck('b.BrandName')
                        ->toArray();
                    $q->whereIn('Brand', $brands);
                })->when(
                    property_exists($req, 'SupportPartners') &&
                    count($req->SupportPartners) > 0,
                    fn ($q) => $q->whereIn('SupportPartnerName', $req->SupportPartners)
                )
                ->when(
                    property_exists($req, 'LocationNames') &&
                    count($req->LocationNames) > 0,
                    fn ($q) => $q->whereIn('LocationName', $req->LocationNames)
                )
                ->when(
                    property_exists($req, 'BrandNames') &&
                    count($req->BrandNames) > 0,
                    fn ($q) => $q->whereIn('vd.Brand', $req->BrandNames)
                )->when(
                    property_exists($req, 'DepartmentNames') &&
                    count($req->DepartmentNames) > 0,
                    fn ($q) => $q->whereIn('vd.Department', $req->DepartmentNames)
                )->when(
                    property_exists($req, 'StatusNames') &&
                    count($req->StatusNames) > 0 &&
                    property_exists($req, 'isRemovedAssets') &&
                    !$req->isRemovedAssets,
                    fn ($q) => $q->whereIn('vd.Status', $req->StatusNames)
                )
                ->when(
                    property_exists($req, 'StatusNames') &&
                    count($req->StatusNames) > 0 &&
                    property_exists($req, 'isRemovedAssets') &&
                    $req->isRemovedAssets,
                    fn ($q) => $q->whereIn(
                        DB::raw("CASE WHEN vd.ItemTechStatus = 'Deleted'
                        THEN 'Removed'
                        ELSE vd.ItemTechStatus
                        END"
                    ),
                    $req->StatusNames)
                )
                ->when(!$req->SearchInput && !$req->SortBrand && count($req->StatusNames) == 0 && !$req->Child, fn ($q) => $q->whereNull('ItemTechParentId'))->when(
                    !$req->SearchInput &&
                    !$req->SortBrand &&
                    count($req->StatusNames) == 0 &&
                    !$req->Child,
                    fn ($q) => $q->whereNull('ItemTechParentId')
                )
                ->when(
                    property_exists($req, 'Year') &&
                    $req->Year,
                    fn ($q) => $q->whereYear('PurchaseDt', $req->Year)
                )
                ->when(
                    property_exists($req, 'Shared')
                    && $req->Shared,
                    fn ($q) => $q->whereIn('vd.ItemTechId', $req->SharedItemTechId)
                )
                ->when(property_exists($req, 'WithoutBudget') && $req->WithoutBudget, fn ($q) => $q->where('vd.TechType', '<>', 'Freeware'))
                ->when(
                    property_exists($req, 'KeyFilters'),
                    fn ($q) => $q->when(count($req->KeyFilters['Dates']), function ($q) use ($req) {
                            $fin = array_filter($req->KeyFilters['Dates'], fn ($q) => $q != 'NonActiveAssetsInFy' && $q != 'ActiveAssetsOutFy');
                            if (in_array('NonActiveAssetsInFy', $req->KeyFilters['Dates'])) {
                                $q->leftJoin('v_tmp', 'v_tmp.ItemTechId', '=', 'vd.ItemTechId')
                                    ->whereNotNull('v_tmp.fy_in_not_active');
                            } elseif (in_array('ActiveAssetsOutFy', $req->KeyFilters['Dates'])) {
                                $q->leftJoin('v_tmp', 'v_tmp.ItemTechId', '=', 'vd.ItemTechId')
                                    ->whereNotNull('v_tmp.fy_out_active');
                            }
                            $q->whereNull($fin);
                        })
                        ->when(count($req->KeyFilters['Finance']), function ($q) use ($req) {
                            $fin = array_filter(
                                $req->KeyFilters['Finance'],
                                fn ($q) => $q != 'ExpenseType' &&
                                $q != 'BudgetPaymentValue'
                            );
                            if (in_array('ExpenseType', $req->KeyFilters['Finance'])) {
                                $q->leftJoin('TechCostAttribute as tca', 'tca.TechCostId', '=', 'tc.TechCostId')
                                    ->leftJoin(
                                        'CostTypeAttribute as ct',
                                        'tca.CostTypeAttributeId', '=', 'ct.CostTypeAttributeId'
                                    )
                                    ->where(fn ($q) => $q->whereNull('ct.CostTypeAttributeName')
                                    ->orWhere(fn ($q) => $q->where('ct.CostTypeAttributeName', 'ExpenseType')
                                                            ->whereNull('tca.CostTypeAttributeValue')));
                            }
                            if (in_array('BudgetPaymentValue', $req->KeyFilters['Finance'])) {
                                if (
                                    property_exists($req, 'WithKeyFilters') &&
                                    in_array('Finance', $req->WithKeyFilters)
                                    ) {
                                    $q->whereNotNull('tc.BudgetPaymentValue');
                                } else {
                                    $q->whereNull('tc.BudgetPaymentValue');
                                }
                            }
                            if (property_exists($req, 'WithKeyFilters') && in_array('Finance', $req->WithKeyFilters)) {
                                $q->whereNotNull($fin);
                            } else {
                                $q->whereNull($fin);
                            }
                        })->when(count($req->KeyFilters['Partner']), function ($q) use ($req) {
                            $q->where('vd.TechTypesId', '<>', ItemTech::FREEWARE);
                            if (property_exists($req, 'WithKeyFilters') && in_array('Partner', $req->WithKeyFilters)) {
                                $q->whereNotNull($req->KeyFilters['Partner']);
                            } else {
                                $q->whereNull($req->KeyFilters['Partner']);
                            }
                        })
                        ->when(count($req->KeyFilters['AssetDetails']), function ($q) use ($req) {
                            $fin = array_filter($req->KeyFilters['AssetDetails'], fn ($q) => $q != 'SerialNumber');
                            if (in_array('SerialNumber', $req->KeyFilters['AssetDetails'])) {
                                $attributes = DB::table('TechGroup_TechType_Link as ttl')
                                ->join('TechGroup_TypeTechAttributeLink as tt',
                                'tt.TechGroupTypeId', '=', 'ttl.TechGroup_TechType_LinkId'
                                )
                                ->join(TECHATTRIBUTES_ALIAS, 'ta.TechAttributesId', '=', 'tt.TechAttributeId')
                                    ->where('ta.AttributeName', 'Serial Number')
                                    ->select('ta.TechAttributesId', 'ttl.TechTypesId')->get()->toArray();
                                $defaultAttributes = DB::table('TechTypeTechAttributeLink as ttl')
                                ->join(TECHATTRIBUTES_ALIAS, 'ta.TechAttributesId', '=', 'ttl.TechAttributeId')
                                    ->where('ta.AttributeName', 'Serial Number')
                                    ->selectRaw('ta.TechAttributesId, ttl.TechTypesId')->get()->toArray();
                                $attributes = array_merge($attributes, $defaultAttributes);
                                $items = ItemTech::leftJoin(ITEMTECHATTRIBUTES_ALIAS, fn ($q) =>
                                $q->on('ita.ItemTechId', '=', 'ItemTech.ItemTechId')
                                ->whereIn(
                                    'ita.AttributeId',
                                    array_map(fn ($el) => $el->TechAttributesId,
                                    $attributes)
                                    ))
                                    ->whereIn(
                                        'ItemTech.TechTypesId',
                                        array_map(fn ($el) => $el->TechTypesId,
                                        $attributes)
                                    )
                                    ->where(fn($q) => $q->whereNull('ita.TechAttributeValue')
                                                        ->orWhere('ita.TechAttributeValue', '')
                                    )
                                    ->pluck('ItemTech.ItemTechId');

                                $q->whereIn('vd.ItemTechId', $items);
                            }
                            if (
                                property_exists($req, 'WithKeyFilters') &&
                                in_array('AssetDetails', $req->WithKeyFilters)
                                ) {
                                $q->whereNotNull($fin)
                                    ->where('vd.TechTypesId', '<>', ItemTech::FREEWARE);
                            } else {
                                $q->whereNull($fin)
                                    ->where('vd.TechTypesId', '<>', ItemTech::FREEWARE);
                            }
                        })
                        ->when(property_exists($req, 'TechAge') && $req->TechAge !== null, function ($q) use ($req) {
                            $techAge = $req->TechAge;
                            $q->where('vd.Status', '<>', ItemTech::DISPOSEDNAME);
                            switch ($techAge) {
                                //Critical Aged Assests filters
                                case "Over5years":
                                    $q->whereNotNull('PurchaseDt')
                                        ->whereRaw('PurchaseDt <= Now()')
                                        ->whereRaw('PurchaseDt < (NOW() - INTERVAL 5 YEAR)');
                                    break;
                                case "Between3and5years":
                                    $q->whereNotNull('PurchaseDt')
                                        ->whereRaw('PurchaseDt <= Now()')
                                        ->whereRaw('PurchaseDt <= DATE_SUB(NOW(), INTERVAL 3 YEAR)')
                                        ->whereRaw('PurchaseDt >= DATE_SUB(NOW(), INTERVAL 5 YEAR)');
                                    break;
                                case "Lessthan3years":
                                    $q->whereNotNull('PurchaseDt')
                                        ->whereRaw('PurchaseDt <= NOW()')
                                        ->whereRaw('PurchaseDt > DATE_SUB(NOW(), INTERVAL 3 YEAR)');
                                    break;
                                // Past Due Renewals filters
                                case "Over12months":
                                    $q->whereNotNull('RenewalDate')
                                        ->whereRaw('RenewalDate <= Now()')
                                        ->whereRaw('RenewalDate < (NOW() - INTERVAL 12 MONTH)');
                                    break;
                                case "9-12month":
                                    $q->whereNotNull('RenewalDate')
                                        ->whereRaw('RenewalDate <= Now()')
                                        ->whereRaw('RenewalDate >= DATE_SUB(NOW(), INTERVAL 12 MONTH)')
                                        ->whereRaw('RenewalDate < DATE_SUB(NOW(), INTERVAL 9 MONTH)');
                                    break;
                                case "6-9month":
                                    $q->whereNotNull('RenewalDate')
                                        ->whereRaw('RenewalDate <= Now()')
                                        ->whereRaw('RenewalDate >= DATE_SUB(NOW(), INTERVAL 9 MONTH)')
                                        ->whereRaw('RenewalDate < DATE_SUB(NOW(), INTERVAL 6 MONTH)');
                                    break;
                                case "3-6month":
                                    $q->whereNotNull('RenewalDate')
                                        ->whereRaw('RenewalDate <= Now()')
                                        ->whereRaw('RenewalDate >= DATE_SUB(NOW(), INTERVAL 6 MONTH)')
                                        ->whereRaw('RenewalDate < DATE_SUB(NOW(), INTERVAL 3 MONTH)');
                                    break;
                                case "1-3month":
                                    $q->whereNotNull('RenewalDate')
                                        ->whereRaw('RenewalDate <= Now()')
                                        ->whereRaw('RenewalDate >= DATE_SUB(NOW(), INTERVAL 3 MONTH)')
                                        ->whereRaw('RenewalDate < DATE_SUB(NOW(), INTERVAL 1 MONTH)');
                                    break;
                                case "0-1month":
                                    $q->whereNotNull('RenewalDate')
                                        ->whereRaw('RenewalDate <= Now()')
                                        ->whereRaw('RenewalDate >= DATE_SUB(NOW(), INTERVAL 1 MONTH)')
                                        ->whereRaw('RenewalDate < NOW()');
                                    break;
                                // Upcoming Renewals filters
                                case "30days":
                                    $q->whereNotNull('RenewalDate')
                                        ->whereRaw('RenewalDate > Now()')
                                        ->whereRaw('RenewalDate <= DATE_ADD(NOW(), INTERVAL 30 DAY)');
                                    break;
                                case "60days":
                                    $q->whereNotNull('RenewalDate')
                                        ->whereRaw('RenewalDate > Now()')
                                        ->whereRaw('RenewalDate <= DATE_ADD(NOW(), INTERVAL 60 DAY)');
                                    break;
                                case "90days":
                                    $q->whereNotNull('RenewalDate')
                                        ->whereRaw('RenewalDate > Now()')
                                        ->whereRaw('RenewalDate <= DATE_ADD(NOW(), INTERVAL 90 DAY)');
                                    break;
                                case "120days":
                                    $q->whereNotNull('RenewalDate')
                                        ->whereRaw('RenewalDate > Now()')
                                        ->whereRaw('RenewalDate <= DATE_ADD(NOW(), INTERVAL 120 DAY)');
                                    break;
                                // Upcoming End Of Life filters
                                case "90daysEOL":
                                    $q->whereNotNull('EndOfLife')
                                        ->whereRaw('EndOfLife > Now()')
                                        ->whereRaw('EndOfLife <= DATE_ADD(NOW(), INTERVAL 90 DAY)');
                                    break;
                                case "180daysEOL":
                                    $q->whereNotNull('EndOfLife')
                                        ->whereRaw('EndOfLife > Now()')
                                        ->whereRaw('EndOfLife <= DATE_ADD(NOW(), INTERVAL 180 DAY)');
                                    break;
                                case "270daysEOL":
                                    $q->whereNotNull('EndOfLife')
                                        ->whereRaw('EndOfLife > Now()')
                                        ->whereRaw('EndOfLife <= DATE_ADD(NOW(), INTERVAL 270 DAY)');
                                    break;
                                case "360daysEOL":
                                    $q->whereNotNull('EndOfLife')
                                        ->whereRaw('EndOfLife > Now()')
                                        ->whereRaw('EndOfLife <= DATE_ADD(NOW(), INTERVAL 360 DAY)');
                                    break;
                                //Unknown Date filters
                                default:
                                $unknownFilter = [
                                    'UnknownAge' => 'PurchaseDt',
                                    'UnknownDateRenewals' => 'tc.RenewalDate',
                                    'UnknownDateEOL' => 'EndOfLife',
                                ];
                                if (array_key_exists($req->TechAge, $unknownFilter)) {
                                    $q->whereNull($unknownFilter[$req->TechAge]);
                                }
                            }
                        })
                        ->when(
                            property_exists($req, 'FiscalYearForecast') &&
                            $req->FiscalYearForecast !== null,
                            function ($q) use ($req) {
                            $columnName = $req->FiscalYearForecast;
                            $q->join('v_it_pack_ytd_fy as vit', 'vd.ItemTechId', '=', 'vit.ItemTechId');
                            if ($columnName == "Total") {
                                $q->whereRaw(
                                    "ABS(COALESCE(SUBSTRING_INDEX(CAST(YTD AS CHAR), '.', -1) *
                                    vit.BudgetPaymentValue,0)) +
                                    ABS(COALESCE(SUBSTRING_INDEX(CAST(Forecast AS CHAR),
                                    '.', -1) * vit.BudgetPaymentValue,0)) > 0"
                                    )
                                    ->whereNotNull('vit.BudgetPaymentValue');
                            } else {
                                $q->whereRaw("ABS(COALESCE(SUBSTRING_INDEX(CAST({$columnName} AS CHAR),
                                '.', -1) *
                                 vit.BudgetPaymentValue,0)) > 0")
                                    ->whereNotNull('vit.BudgetPaymentValue');
                            }
                        })
                        ->when(property_exists($req, 'CurrentvsPreviousYear') &&
                        $req->CurrentvsPreviousYear !== null,
                        function ($q) use ($req) {
                            $columnName = $req->CurrentvsPreviousYear;
                            $q->join('v_it_spend_assets_fy as vits', 'vd.ItemTechId', '=', 'vits.ItemTechId')
                            ->whereRaw("ABS(COALESCE(SUBSTRING_INDEX(CAST({$columnName} AS CHAR), '.', -1) *
                                        vits.BudgetPaymentValue,0)) > 0");
                        })
                        ->when(property_exists($req,'FiveYearForecast')&& $req->FiveYearForecast !== null,
                                                function ($q) use ($req) {
                            $columnName = $req->FiveYearForecast;
                            $q->join('v_it_forecast_spend_4_years',
                            'vd.ItemTechId', '=', 'v_it_forecast_spend_4_years.ItemTechId')
                             ->when(property_exists($req, 'ExpenseType') &&
                            $req->ExpenseType,
                            fn ($q) => $q->where('v_it_forecast_spend_4_years.ExpenseType',
                                                $req->ExpenseType)
                            )
                            ->whereNotNull("v_it_forecast_spend_4_years.{$columnName}");
                        })
                );
        } catch (\Exception $e) {
            throw new \Exception($e);//NOSONAR
        }
    }


    /**Bulk
     * get single Item tech from v_ItemTech view
     */
    public function getItemTech($req)
    {
        try {
            if (property_exists($req, 'Export') && $req->Export) {
               $user = User::find($req->UserId);
            } else {
                $user = auth('api')->user();
            }
            $userId = $user->userId;
            $itemTech = DB::table('v_ItemTech')
                ->where('v_ItemTech.ItemTechId', $req->ItemTechId)
                ->join('v_BrandProductMaster', 'v_ItemTech.BrandProductId', '=', 'v_BrandProductMaster.BrandProductId')
                ->join('v_ItemAssigned', 'v_ItemAssigned.ItemAssignedId', '=', 'v_ItemTech.ItemAssignedId')
                ->select(
                    DB::raw('v_ItemTech.BrandProductId'),
                    DB::raw('v_ItemTech.BrandId'),
                    DB::raw('v_ItemTech.ClientId as ClientId'),
                    DB::raw('v_ItemTech.ItemTechId as ItemTechId'),
                    DB::raw('v_ItemTech.TechType as TechnologyType'),
                    DB::raw('v_ItemTech.TechTypesId'),
                    DB::raw('v_ItemTech.TechGroupId'),
                    DB::raw('v_ItemTech.GroupName as TechnologyGroup'),
                    DB::raw('v_ItemTech.BrandName as Brand'),
                    DB::raw('v_BrandProductMaster.ProductId as ModelProductName'),
                    DB::raw('v_BrandProductMaster.ProductDescription as Description'),
                    DB::raw('v_BrandProductMaster.ProductFeatures as Features'),
                    DB::raw('v_ItemTech.AssetId as AssetId'),
                    DB::raw('v_ItemTech.PurchaseOrderNo'),
                    DB::raw('v_ItemTech.WarrantyEndDt'),
                    DB::raw('v_ItemTech.PurchaseDt'),
                    DB::raw('v_BrandProductMaster.EndOfLife'),
                    DB::raw('v_ItemTech.LifeCycleStatusName as Status'),
                    DB::raw('v_ItemTech.StatusChangeDt'),
                    DB::raw('v_ItemTech.Comment'),
                    DB::raw('v_ItemTech.AssignedName'),
                    DB::raw('v_ItemAssigned.AssignedEmployeeId as AssignedId'),
                    DB::raw('v_ItemTech.DepartmentName'),
                    DB::raw('v_ItemTech.DepartmentId'),
                    DB::raw('v_ItemTech.AddressBookId'),
                    DB::raw('v_ItemTech.SupportPartnerId'),
                    DB::raw('v_ItemTech.ItemAssignedId'),
                    DB::raw('v_ItemTech.SupplierId'),
                    DB::raw('v_ItemTech.CreatedAt'),
                    DB::raw('v_ItemTech.CostCenter'),
                    DB::raw('v_ItemTech.ItemTechStatus'),
                )
                ->distinct()
                ->first();
            $dateFormat = DateFormat::find($user->DateFormatId);
            $formattedDate = $dateFormat->Format == 'MM/DD/YYYY' ? 'm/d/Y' : $dateFormat->Format;
            $itemTech->isRemovedAsset = in_array($itemTech->ItemTechStatus,
                        [ItemTech::DELETED, ItemTech::INACTIVE]) ? true :false;
            $itemTech->ItemTechStatus = $itemTech->ItemTechStatus == ItemTech::DELETED ?
                        ItemTech::REMOVED : $itemTech->ItemTechStatus;
            $itemTech->TechGroupStatus = DB::table('TechGroup')
                        ->where('TechGroupId', $itemTech->TechGroupId)
                        ->value('TechGroupStatus');
            if (!property_exists($req, 'Export')) {
                // get partner count
                $partnersCount = DB::table('v_dashboard_technology_tech_details_partners')
                    ->when(
                        isset($this->userClientLink) && $this->role == ClientRole::ENDUSER,
                        fn ($q) => $q->where('ClientId',
                                    property_exists($req, 'Export') && $req->Export ?
                                    $req->ClientId : $this->client),
                        fn ($q) => $q->where('CompanyId',
                                    property_exists($req, 'Export') && $req->Export ?
                                    $req->CompanyId : $this->companyId)
                    )->where('ItemTechId', $req->ItemTechId)->count();
                // get parent count of selected asset
                $parentCount = DB::table('ItemTechHierarchy')->where('ItemTechChildId', $req->ItemTechId)
                    ->whereNotNull('ItemTechParentId')
                    ->where('ItemTechHierarchyStatus', '<>', ItemTech::DELETED)
                    ->count();
                //get component count of selected asset
                $componentsCount = DB::table('ItemTechHierarchy')->where('ItemTechParentId', $req->ItemTechId)
                    ->whereNotNull('ItemTechChildId')
                    ->where('ItemTechHierarchyStatus', '<>', ItemTech::DELETED)
                    ->count();
                //get message count of selected asset
                $inboxCount = Message::groupMessages($req->ItemTechId)
                    ->flagDeleteRead('Inbox', $userId)
                    // ->filterPartner($req->PartnerType)
                    ->selectRaw(
                        'ClientMessage.ClientMessageId,
                                ClientMessage.ClientId,
                                ClientMessage.UserId,
                                ClientMessageSubject,
                                ClientMessageDetail,
                                ClientMessage.IsPublic,
                                if (cm.IsFlaged is null or cm.IsFlaged = 0, 0, 1) Flag,
                                if (cm.IsRead is null or cm.IsRead = 0, 0, 1) IsRead,
                                ClientMessage.CreatedAt'
                    )->where(fn ($q) => $q->where('cm.IsDeleted', 0)->orWhere('cm.IsDeleted', null))
                    ->groupByRaw('1,2,3,4,5,6,7,8,9')
                    ->get()->count();
            }
            // attributes data which created while creating item tech
            $itemAttributes = ItemTechAttributes::where('ItemTechId', $req->ItemTechId)
                                ->pluck('TechAttributeValue',
                                    'AttributeId')
                                ->toArray();
            // global data associated
            // with tech type only
            $techAttributes = TechTypeTechAttributeLink::with('techAttribute')
                ->where(['TechTypesId' => $itemTech->TechTypesId])
                ->whereHas('techAttribute', fn ($q) => $q->where('TechAttributesStatus', 'Active'))
                ->pluck('TechAttributeId')->toArray();
            // global data associated
            // with tech group and tech type
            $techGroupLinkId = TechGroupTechTypeLink::where([
                'TechGroupId' => $itemTech->TechGroupId,
                'TechTypesId' => $itemTech->TechTypesId
            ])->first();
            if ($techGroupLinkId) {
                $groupAndTypeLinkedAttributes = TechGroupTypeTechAttrbuteLink::with('techAttribute')
                    ->where(['TechGroupTypeId' => $techGroupLinkId->TechGroup_TechType_LinkId, 'Status' => 'Active'])
                    ->whereHas('techAttribute', fn ($q) => $q->where('TechAttributesStatus', 'Active'))
                    ->pluck('TechAttributeId')->toArray();
            }
            $attributes = array_merge($techAttributes,
                            isset($groupAndTypeLinkedAttributes) ?
                            $groupAndTypeLinkedAttributes : []);
            $nonAttributes = []; // this array will be used in bulk edit technology
            if (property_exists($req, 'BulkEdit') && $req->BulkEdit) {
                $nonAttributes = TechAttributes::whereNotIn('TechAttributesId', $attributes)
                                ->where('TechAttributesStatus', '<>', ItemTech::DELETED)
                                ->pluck('TechAttributesId')->toArray();
                $itemTech->PurchaseDt = $itemTech->PurchaseDt ?
                    self::changeDateFormat($itemTech->PurchaseDt, DATE_FORMAT_UI_US) : null;
                $itemTech->StatusChangeDt = $itemTech->StatusChangeDt ?
                    self::changeDateFormat($itemTech->StatusChangeDt, DATE_FORMAT_UI_US) : null;
                $itemTech->WarrantyEndDt = $itemTech->WarrantyEndDt ?
                    self::changeDateFormat($itemTech->WarrantyEndDt, DATE_FORMAT_UI_US) : null;
            }

            $attributesToShow = array();
            foreach($itemAttributes as $attributeId => $attributeValue) {
                // check if selected tech group attributes
                // not in tech group/type as asset edited and
                // its tech type and group is changed
                // if not exist and empty then remove from API
                if (in_array($attributeId, $attributes)
                    || (!in_array($attributeId, $attributes) && $attributeValue != '')) {
                    array_push($attributesToShow, $attributeId);
                }
            }
            $techAttributes = array_unique($attributesToShow);

            $attributes = [];
            foreach ($techAttributes as $techAttribute) {
                $techAttribute = TechAttributes::find($techAttribute);
                $attribute = new stdClass;
                $unitOfMeasure = $techAttribute->UnitOfMeasure;
                $dataType = $techAttribute->DataType;
                $attribute->Name = $techAttribute->AttributeName;
                $attribute->AttributeId = $techAttribute->TechAttributesId;
                $attribute->ValueList = array_key_exists($techAttribute->TechAttributesId,
                                            $itemAttributes) ?
                                            $itemAttributes[$techAttribute->TechAttributesId] : "";
                $attribute->Mandatory = $techAttribute->IsMandatory;
                $attribute->Type = $dataType;
                $attribute->UnitOfMeasure = $unitOfMeasure;
                // here need to add code

                array_push($attributes, $attribute);
            }

            foreach ($nonAttributes as $nonAttribute) {
                $techAttribute = TechAttributes::find($nonAttribute);
                $attribute = new stdClass;
                $unitOfMeasure = $techAttribute->UnitOfMeasure;
                $dataType = $techAttribute->DataType;
                $attribute->Name = '['.$techAttribute->AttributeName.']';
                $attribute->AttributeId = $techAttribute->TechAttributesId;
                $attribute->ValueList = array_key_exists($techAttribute->TechAttributesId,
                                            $itemAttributes) ?
                                            $itemAttributes[$techAttribute->TechAttributesId] : "";
                $attribute->Mandatory = $techAttribute->IsMandatory;
                $attribute->Type = $dataType;
                $attribute->UnitOfMeasure = $unitOfMeasure;
                array_push($attributes, $attribute);
            }
            $itemTech->Attributes = $attributes;

            $techCostInfo = TechCostItemTechLink::where('ItemTechId', $req->ItemTechId)->first();
            $techCostId = $techCostInfo ? $techCostInfo->TechCostId : null;
            $costAttribute = TechCostAttribute::where('TechCostId', $techCostId)
                ->pluck('CostTypeAttributeValue', 'CostTypeAttributeId')->toArray();
            if ($techCostId) {
                $techCost = TechCost::find($techCostId);
                if (property_exists($req, 'BulkEdit')) {
                    $compName = Company::find($techCost->PaymentPartnerId);
                    $costTypeName = CostType::find($techCost->CostTypeId);
                    $paymentTypeName = PaymentType::find($techCost->PaymentTypeId);
                    $paymentPeriodName = PaymentPeriod::find($techCost->PaymentPeriodId);
                    $budgetName = Currency::find($techCost->BudgetCurrencyID);
                    $actualName = Currency::find($techCost->ActualPaymentCurrencyID);

                    $techCost->PaymentPartnerName = $compName ? $compName->CompanyName : null;
                    $techCost->CostTypeName = $costTypeName ? $costTypeName->CostTypeName : null;
                    $techCost->PaymentType = $paymentTypeName ? $paymentTypeName->PaymentTypeName : null;
                    $techCost->PaymentPeriod = $paymentPeriodName ? $paymentPeriodName->PaymentPeriodName : null;
                    $techCost->BudgetCurrency = $budgetName ? $budgetName->Name : null;
                    $techCost->ActualCurrency = $actualName ? $actualName->Name : null;

                    $techCost->LastPaymentDate = self::changeDateFormat($techCost->LastPaymentDate, DATE_FORMAT_UI_US);
                    $techCost->FirstPaymentDate = self::changeDateFormat(
                                $techCost->FirstPaymentDate, DATE_FORMAT_UI_US
                            );
                    $techCost->RenewalDate = self::changeDateFormat($techCost->RenewalDate, DATE_FORMAT_UI_US);
                }
                $itemTech->CostAttributes = $techCost;
                if (!property_exists($req, 'BulkEdit')) {
                    // Getting list of all Cost Type Attribute:-
                    $costAttributeList = DB::table('CostTypeAttributeLink')
                        ->where('CostTypeId', $techCost->CostTypeId)
                        ->where('Status', ACTIVE)
                        ->where('CostTypeAttributeId', '<>', CostTypeAttribute::COST_CENTER)
                        ->selectRaw('"" as CostTypeAttributeValue, CostTypeAttributeId')
                        ->pluck('CostTypeAttributeValue', 'CostTypeAttributeId')->toArray();
                    $costAttributeFinance = array();
                    $costAttributeContract = array();
                    foreach ($costAttributeList as $attrId => $attrVal) {
                        $data = new \stdClass;
                        $costAttributeData = CostTypeAttribute::find($attrId);
                        $data->CostTypeAttributeName = $costAttributeData->CostTypeAttributeName;
                        $data->CostTypeAttributeId = $costAttributeData->CostTypeAttributeId;
                        $data->DataType = $costAttributeData->DataType;
                        $data->IsMandatory = $costAttributeData->IsMandatory;
                        $data->max_length = $costAttributeData->max_length;
                        // Assign value if already present in TechCostAttribute
                        if (array_key_exists($attrId, $costAttribute)) {
                            $data->ValueList = $costAttributeData->DataType == 'DateTime'?
                                    self::changeDateFormat($costAttribute[$attrId], DATE_FORMAT_UI_US):
                                    $costAttribute[$attrId];
                        } else {
                            $data->ValueList = "";
                        }
                        if ($costAttributeData->Status == CostTypeAttribute::ACTIVE) {
                            if ($costAttributeData->AttributeType == 'Finance') {
                                array_push($costAttributeFinance, $data);
                            } else {
                                array_push($costAttributeContract, $data);
                            }
                        }
                    }
                    $itemTech->CostAttributeFinance = $costAttributeFinance;
                    $itemTech->CostAttributeContract = $costAttributeContract;
                } else {
                    $costAttributes = DB::table('CostTypeAttribute')->get();
                    $costAttributeList = DB::table('CostTypeAttributeLink')
                        ->where('CostTypeId', $techCost->CostTypeId)
                        ->where('Status', ACTIVE)
                        ->where('CostTypeAttributeId', '<>', CostTypeAttribute::COST_CENTER)
                        ->selectRaw('"" as CostTypeAttributeValue, CostTypeAttributeId')
                        ->pluck('CostTypeAttributeId')->toArray();
                    $costAttributeFinance = array();
                    $costAttributeContract = array();
                    foreach ($costAttributes as $attribute) {
                        if (!in_array($attribute->CostTypeAttributeId, $costAttributeList)) {
                            $attribute->CostTypeAttributeName = '['.$attribute->CostTypeAttributeName.']';
                        }
                        if ($attribute->Status == CostTypeAttribute::ACTIVE) {

                            if (array_key_exists($attribute->CostTypeAttributeId, $costAttribute)) {
                                $attribute->ValueList = $attribute->DataType == 'DateTime'?
                                        self::changeDateFormat(
                                            $costAttribute[$attribute->CostTypeAttributeId],
                                            // need to change this ternary operator else condition
                                            // if date format changes in user profile
                                            ($formattedDate)
                                        ):$costAttribute[$attribute->CostTypeAttributeId];
                            } else {
                                $attribute->ValueList = "";
                            }

                            if ($attribute->AttributeType == 'Finance') {
                                array_push($costAttributeFinance, $attribute);
                            } else {
                                array_push($costAttributeContract, $attribute);
                            }
                        }
                    }
                    $itemTech->CostAttributeFinance = $costAttributeFinance;
                    $itemTech->CostAttributeContract = $costAttributeContract;
                }
            } elseif (property_exists($req, 'BulkEdit') && $req->BulkEdit) {
                $costAttributes = DB::table('CostTypeAttribute')->get();
                $costAttributeFinance = array();
                $costAttributeContract = array();
                foreach ($costAttributes as $attribute) {
                    $attribute->CostTypeAttributeName = '['.$attribute->CostTypeAttributeName.']';
                    if ($attribute->Status == CostTypeAttribute::ACTIVE) {

                        if (array_key_exists($attribute->CostTypeAttributeId, $costAttribute)) {
                            $attribute->ValueList = $costAttribute[$attribute->CostTypeAttributeId];
                        } else {
                            $attribute->ValueList = "";
                        }

                        if ($attribute->AttributeType == 'Finance') {
                            array_push($costAttributeFinance, $attribute);
                        } else {
                            array_push($costAttributeContract, $attribute);
                        }

                    }
                }
                $itemTech->CostAttributeFinance = $costAttributeFinance;
                $itemTech->CostAttributeContract = $costAttributeContract;
            }
            $dbFiles = DB::table('ItemTechDocumentLink')
                ->where('ItemTechId', $req->ItemTechId)->get();
            $files = array();

            foreach ($dbFiles as $dbFile) {
                $file = array();
                // Check the location file if it present in public or private
                if (Storage::disk(S3_PUBLIC_BUCKET)->exists('TechnologyDocs/' . $dbFile->DocumentBucketKey)) {
                    // Generate a temporary URL from the public bucket
                    $file['DocumentLink'] = Storage::disk(S3_PUBLIC_BUCKET)
                                ->temporaryUrl('TechnologyDocs/' . $dbFile->DocumentBucketKey,
                                    now()->addMinutes(20)
                                );
                } else {
                    // Generate a temporary URL from the private bucket
                    $file['DocumentLink'] = Storage::disk(S3_PRIVATE_BUCKET)
                                ->temporaryUrl('TechnologyDocs/'.generateClientFolderName(
                                            isset($req->Export) ? $req->ClientId : '') . $dbFile->DocumentBucketKey,
                                            now()->addMinutes(20)
                                );
                }
                $file['DocumentOriginalName'] = $dbFile->DocumentOriginalName;
                $file['DocumentBucketKey'] = $dbFile->DocumentBucketKey;

                array_push($files, $file);
            }

            $itemTech->AddressBookName = AddressBook::with('location')
                    ->select('LocationTypeId',
                        'BuildingName',
                        'BuildingNo',
                        'Room',
                        'Floor',
                        'StreetAddress1',
                        'StreetAddress2',
                        'City',
                        'State',
                        'Zip',
                        'Country')
                    ->where('AddressBookId', $itemTech->AddressBookId)->first();
            $itemTech->SupportPartnerName = $itemTech->SupportPartnerId ?
                        DB::table('v_Partner')
                            ->where('CompanyId', $itemTech->SupportPartnerId)
                            ->first()->CompanyName : null;
            $itemTech->SupplierName = $itemTech->SupplierId ?
                        DB::table('v_Partner')
                            ->where('CompanyId', $itemTech->SupplierId)
                            ->first()->CompanyName : null;

            // for disposal and remove button
            $deleted = DB::table('v_LifeCycleStatus')
                        ->where(['TechType' => $itemTech->TechnologyType])->first();
            $disposal = DB::table('v_LifeCycleStatus')
                        ->where([
                            'TechType' => $itemTech->TechnologyType,
                            'LifeCycleStatusName' => ItemTech::DISPOSEDNAME
                        ])->first();
            $itemTech->DisposalId = $disposal ? $disposal->LifeCycleStatusId : null;
            $itemTech->RemoveId = $deleted ? $deleted->LifeCycleStatusId : null;

            $itemTech->Files = $files;
            if (!property_exists($req, 'Export')) {
                $itemTech->PartnerCount = $partnersCount;
                $itemTech->ParentCount = $parentCount;
                $itemTech->ComponentsCount = $componentsCount;
                $itemTech->MessageCount = $inboxCount;
                $itemTech->AttachmentCount = count($files);
            }
            $itemTech->linkedAssetStatus  = self::checkforLinkAssets($req->ItemTechId) ? true : false;
            if (!property_exists($req, 'Export') || (property_exists($req, 'Export') && !$req->Export)) {
                $supplier = checkItemSharedInContract(
                    $itemTech->SupplierId,
                    $req->ItemTechId,
                    Contract::ENDUSER_TO_SUPPLIER
                );
                $itemTech->sharedWithSupplier = $supplier ? true : false;
                $support = checkItemSharedInContract($itemTech->SupportPartnerId,
                        $req->ItemTechId,
                        Contract::ENDUSER_TO_SUPPORTPARTNER
                    );
                $itemTech->sharedWithSupport = $support ? true : false;
            }
            $matchedAsset = DB::table(config('database.connections.mysql_ocs.database') . '.matched_assets')
                        ->where('ITEMTECHID', $req->ItemTechId)
                        ->first();

            if ($matchedAsset) {
                if ($matchedAsset->ENTITY == 'Hardware') {
                    $hardware = DB::table(config('database.connections.mysql_ocs.database') . '.hardware as h')
                        ->join(config('database.connections.mysql_ocs.database') .
                                    '.accountinfo as ai',
                                    'ai.HARDWARE_ID', '=', 'h.ID'
                                    )
                        ->join(config('database.connections.mysql_ocs.database').'.networks as n', function($q) {
                            $q->on('n.HARDWARE_ID', '=', 'ai.HARDWARE_ID')
                                ->on('n.IPADDRESS', '=', DB::raw('trim(SUBSTRING_INDEX(`h`.`IPADDR`, "/", 1))'));
                        })
                        ->where('NAME', $matchedAsset->DEVICENAME)
                        ->selectRaw('h.ID as HardwareId,
                            ai.TAG as Tag,
                            h.USERID as ConnectedUser,
                            h.NAME as HostName,
                            h.WORKGROUP as WorkGroup,
                            h.OSNAME as OSName,
                            n.MACADDR as MacAddress')->first();
                    $itemTech->OCSHardwareDetails = $hardware;
                    $itemTech->OCSSoftwareDetails = null;
                } else {
                    $software = DB::table(config('database.connections.mysql_ocs.database') . '.hardware as h')
                    ->join(config('database.connections.mysql_ocs.database') .
                                    '.accountinfo as ai', 'ai.HARDWARE_ID', '=',
                                    'h.ID'
                                )
                    ->join(config('database.connections.mysql_ocs.database') .
                                    '.software as s', 's.HARDWARE_ID', '=', 'h.ID')
                    ->where('s.ID', $matchedAsset->ENTITYID)
                    ->selectRaw('s.ID as SoftwareId,
                        ai.TAG as Tag,
                        s.HARDWARE_ID as HardwareId')->first();
                    $itemTech->OCSHardwareDetails = null;
                    $itemTech->OCSSoftwareDetails = $software;
                }
            } else {
                $itemTech->OCSHardwareDetails = null;
                $itemTech->OCSSoftwareDetails = null;
            }
            return $itemTech;
        } catch (\Exception $e) {
             throw new \Exception($e); //NOSONAR
        }
    }

    /**
     * delete files from s3
     */
    public static function removeFiles($req)
    {
        try {
            RemoveTechFiles::dispatch($req->DocumentBucketKey, 'TechnologyDocs/'.generateClientFolderName());
            return DB::table('ItemTechDocumentLink')->whereIn('DocumentBucketKey', $req->DocumentBucketKey)->delete();
        } catch (Exception $e) {
             throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    // create technology log
    public static function insertInLog(...$req)
    {
        $itemTechId = $req[0];
        $areaChanged = $req[1];
        $statusId = $req[2];
        $comment = $req[3];
        $updatedBy = $req[4];
        $updatedAt = $req[5];
        $oldValue = $req[6];
        $newValue = $req[7];
        $assigned = $req[8];
        $department = $req[9];
        $isUpdate = $req[10] ?? 1;
        $oldEntityId = $req[11] ?? null;
        $newEntityId = $req[12] ?? null;
        try {
            ItemTechLog::create([
                'ItemTechId' => $itemTechId,
                'AreaChanged' => $areaChanged,
                'ItemTechStatus' => $statusId,
                'Comment' => $comment,
                'UpdatedBy' => $updatedBy,
                'UpdatedAt' => $updatedAt,
                'OldValue' => $oldValue,
                'OldEntityId' => $oldEntityId,
                'NewValue' => $newValue,
                'NewEntityId' => $newEntityId,
                'AssignedTo' => $assigned,
                'Department' => $department,
                'IsUpdate' => $isUpdate
            ]);
        } catch (\Exception $e) {
             throw new \Exception($e); //NOSONAR
        }
    }

    /**
     * download files from s3
     */
    public static function downloadFiles($req)
    {
        try {
            return Storage::download('TechnologyDocs/' . $req->DocumentBucketKey, $req->DocumentOriginalName);
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * get technology components according to ItemTechId
     */
    public static function getTechnologyComponents($req)
    {
        try {
            $req->TechGroupId = '';
            $req->BrandId = '';
            $techTypes = self::getTechTypes($req);

            foreach($techTypes as $techType) {
                // Converting into Array(Sorting Variables):-
                if (isset($req->{'Sort'.str_replace(' ', '', $techType->TechType)})) {
                    $req->{$techType->TechType} = json_decode(
                        $req->{'Sort'.str_replace(' ', '', $techType->TechType)},
                        true
                    );
                } else {
                    $req->{$techType->TechType} = (object)[
                        'Brand' => ''
                    ];
                }

                $components[$techType->TechType] = static::paginateComponents(
                        $req->ItemTechId,
                        $techType->TechType,
                        property_exists($req, 'PerPage'.str_replace(' ', '', $techType->TechType))
                            ? $req->{'PerPage'.str_replace(' ', '', $techType->TechType)} : null,
                        property_exists($req, 'page'.str_replace(' ', '', $techType->TechType))
                            ? $req->{'page'.str_replace(' ', '', $techType->TechType)} : null,
                        property_exists($req, 'ClientId') ? $req->ClientId : null,
                        $req->{$techType->TechType}
                    );
            }
            return $components;
        } catch (Exception $e) {
            dd($e->getMessage());
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    public static function paginateComponents($itemTechId, $type, $perPage, $page, $clientId, $sort)
    {
        try {
            // Getting sorting column and value:-
            $sort = getSorting($sort, 'ActionDate', 'desc');
            $techIds = DB::table('ItemTechHierarchy')->select('ItemTechChildId')
                ->where('ClientId', $perPage ? auth('api')->user()->userClientLink->ClientId : $clientId)
                ->where(fn ($q) => $q->where('ItemTechChildId', $itemTechId)->orWhere('ItemTechParentId', $itemTechId))
                ->where('ItemTechHierarchyStatus', '<>', ItemTech::DELETED)
                ->pluck('ItemTechChildId');
            $techComponents = \DB::table('v_ItemTech as it')
                ->selectRaw('it.ClientId,
                                                    it.ItemTechId,
                                                    it.AssetId,
                                                    it.TechType as TechnologyType,
                                                    it.BrandName as Brand,
                                                    mas.ProductId as ModelProductName,
                                                    it.LifeCycleStatusName as Status,
                                                    mas.ProductDescription as Description,
                                                    it.CreatedAt as ActionDate')
                ->join('BrandProductMaster as mas', 'mas.BrandProductId', '=', 'it.BrandProductId')
                ->where('it.ClientId', $perPage ? auth('api')->user()->userClientLink->ClientId : $clientId)
                ->where('it.ItemTechId', '<>', $itemTechId)
                ->where('it.ItemTechStatus', '<>', 'Deleted')
                ->whereIn('it.ItemTechId', $techIds)
                ->where('it.TechType', $type)
                ->orderBy($sort['Column'], $sort['Value']);
                $perPageCount = $perPage ? $perPage : ItemTech::PAGE_COUNT_10;
            return $perPage
                    ? $techComponents->paginate($perPageCount, ['*'], 'page', $page)
                    : $techComponents->get();
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * get technology parents according to ItemTechId
     */
    public static function getTechnologyParents($req)
    {
        try {
            $req->TechGroupId = '';
            $req->BrandId = '';
            $techTypes = self::getTechTypes($req);

            foreach($techTypes as $techType) {
                if (isset($req->{'Sort'.str_replace(' ', '', $techType->TechType)})) {
                    $req->{$techType->TechType} = json_decode(
                        $req->{'Sort'.str_replace(' ', '', $techType->TechType)},
                        true
                    );
                } else {
                    $req->{$techType->TechType} = (object)[
                        'Brand' => ''
                    ];
                }

                $parents[$techType->TechType] = static::paginateParents(
                    $req->{$techType->TechType},
                    $req->ItemTechId,
                    $techType->TechType,
                    property_exists($req, 'PerPage'.str_replace(' ', '', $techType->TechType))
                        ? $req->{'PerPage'.str_replace(' ', '', $techType->TechType)} : null,
                    property_exists($req, 'page'.str_replace(' ', '', $techType->TechType))
                        ? $req->{'page'.str_replace(' ', '', $techType->TechType)} : null,
                    property_exists($req, 'ClientId') ? $req->ClientId : null
                );
            }

            return $parents;
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * get tech parents
     */
    public static function paginateParents($sort, $itemTechId, $type, $perPage, $page, $clientId)
    {
        try {
            // Getting sorting column and value:-
            $sort = getSorting($sort, 'ActionDate', 'desc');

            $techIds = DB::table('ItemTechHierarchy')->select('ItemTechParentId')
                ->where('ClientId', $perPage ? auth('api')->user()->userClientLink->ClientId : $clientId)
                ->where(fn ($q) => $q->where('ItemTechChildId', $itemTechId))
                ->where('ItemTechHierarchyStatus', '<>', ItemTech::DELETED)
                ->pluck('ItemTechParentId');
            $techParents = \DB::table('v_ItemTech as it')
                ->selectRaw('it.ClientId,
                                                    it.ItemTechId,
                                                    it.AssetId,
                                                    it.TechType as TechnologyType,
                                                    it.BrandName as Brand,
                                                    mas.ProductId as ModelProductName,
                                                    it.LifeCycleStatusName as Status,
                                                    mas.ProductDescription as Description,
                                                    it.CreatedAt as ActionDate')
                ->join('BrandProductMaster as mas', 'mas.BrandProductId', '=', 'it.BrandProductId')
                ->where('it.ClientId', $perPage ? auth('api')->user()->userClientLink->ClientId : $clientId)
                ->where('it.ItemTechId', '<>', $itemTechId)
                ->where('it.ItemTechStatus', '<>', 'Deleted')
                ->whereIn('it.ItemTechId', $techIds)
                ->where('it.TechType', $type)
                ->orderBy($sort['Column'], $sort['Value']);
            $perPageCount = $perPage ? $perPage : ItemTech::PAGE_COUNT_10;
            return $perPage ?
                    $techParents->paginate(
                        $perPageCount,
                            ['*'],
                            'page',
                            $page
                    ):$techParents->get();
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * get technology history
     */
    public static function getTechnologyHistory($req)
    {
        try {
            $sorting = json_decode($req->Sort, true);
            $sort = getSorting($sorting, 'Date', 'desc');
            $res = ItemTechLog::where(['ItemTechId' => $req->ItemTechId, 'IsUpdate' => 1])
                ->selectRaw('
                    Id,
                    LogUpdatedAt as Date,
                    UpdatedBy as UserId,
                    Comment as comment,
                    OldValue,
                    NewValue,
                    AreaChanged,
                    ItemTechStatus as Status
                ')->orderBy($sort['Column'], $sort['Value'])
                ->paginate($req->PerPage ? $req->PerPage : ItemTech::PAGE_COUNT_10);
            $res->getCollection()->transform(function ($rec) {
                if ($rec->AreaChanged == 'Location') {
                    $rec->OldValue = DB::table(ADDRESSBOOK_ALIAS)
                                        ->join('LocationType as lt', 'ab.LocationTypeId', '=', 'lt.LocationTypeId')
                                        ->where('ab.AddressBookId', $rec->OldValue)
                                        ->select('lt.*')
                                        ->first()->LocationTypeName;
                    $rec->NewValue = DB::table(ADDRESSBOOK_ALIAS)
                                        ->join('LocationType as lt', 'ab.LocationTypeId', '=', 'lt.LocationTypeId')
                                        ->where('ab.AddressBookId', $rec->NewValue)
                                        ->select('lt.*')
                                        ->first()->LocationTypeName;
                }
                $rec->Status = DB::table('LifeCycleStatus')
                                    ->where('LifeCycleStatusid', $rec->Status)
                                    ->pluck('LifeCycleStatusName')->first();
                $user = User::find($rec->UserId);
                $rec->UserId = str_starts_with($user->EmployeeId, 'AAD_') ?
                                $user->FirstName . $user->LastName :
                                $user->Email;
                return $rec;
            });

            return $res;
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * get technology partner
     */
    public function getTechnologyPartner($req)
    {
        try {
            // Converting into Array(Sorting Variables):-
            if (!$req->Export) {
                $req->Sort = json_decode($req->Sort, true);
            }
            // Default Sorting will be based on BusinessName Column:-
            $orderByColumn = 'BusinessName';
            $orderByValue = 'asc';
            // Switch case for Sorting as there will be multiple columns:-
            switch ($req->Sort) {
                case $req->Sort['bussinessName'] == "asc" || $req->Sort['bussinessName'] == "desc":
                    $orderByColumn = 'BusinessName';
                    $orderByValue = $req->Sort['bussinessName'];
                    break;
                case $req->Sort['type'] == "asc" || $req->Sort['type'] == "desc":
                    $orderByColumn = 'PartnerType';
                    $orderByValue = $req->Sort['type'];
                    break;
                case $req->Sort['status'] == "asc" || $req->Sort['status'] == "desc":
                    $orderByColumn = 'ItemStatus';
                    $orderByValue = $req->Sort['status'];
                    break;
                case $req->Sort['contractId'] == "asc" || $req->Sort['contractId'] == "desc":
                    $orderByColumn = 'ContractId';
                    $orderByValue = $req->Sort['contractId'];
                    break;
                case $req->Sort['function'] == "asc" || $req->Sort['function'] == "desc":
                    $orderByColumn = 'IsDynamic';
                    $orderByValue = $req->Sort['function'];
                    break;
                case $req->Sort['contractStart'] == "asc" || $req->Sort['contractStart'] == "desc":
                    $orderByColumn = 'ContractStartDate';
                    $orderByValue = $req->Sort['contractStart'];
                    break;
                case $req->Sort['contractEnd'] == "asc" || $req->Sort['contractEnd'] == "desc":
                    $orderByColumn = 'ContractSEndDate';
                    $orderByValue = $req->Sort['contractEnd'];
                    break;
            }
            $data = DB::table('v_dashboard_technology_tech_details_partners')
                ->selectRaw(
                            'BusinessName,
                            PartnerType,
                            ContractType,
                            ContractStatus as Status,
                            ContractStartDate,
                            ContractSEndDate,
                            ContractIdReference as ContractId,
                            IsDynamic'
                        )
                ->when(
                    (
                        isset($this->userClientLink) &&
                        isset($this->role) &&
                        $this->role == ClientRole::ENDUSER) ||
                        $req->RoleId == ClientRole::ENDUSER,
                    fn ($q) => $q->where('ClientId',
                                property_exists($req, 'Export') &&
                                $req->Export
                                ? $req->ClientId
                                : $this->client
                            ),
                    fn ($q) => $q->where('CompanyId',
                                 property_exists($req, 'Export') &&
                                 $req->Export
                                 ? $req->CompanyId
                                 : $this->companyId
                                )
                )->where('ItemTechId', $req->ItemTechId)->orderBy($orderByColumn, $orderByValue);
                $perPageCount = property_exists($req, "PerPage") ? $req->PerPage : ItemTech::PAGE_COUNT_10;
            return property_exists($req, 'Export') &&
                                    $req->Export
                                    ? $data->get()
                                    : $data->paginate($perPageCount);
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * get technology location
     */
    public static function getTechnologyLocation($req)
    {
        $Sort = json_decode($req->Sort);
        //By Default sorting
        $orderByColumn = "itl.UpdatedAt";
        $orderByValue = 'desc';
        switch ($Sort) {
            case $Sort->LocationName == "asc" || $Sort->LocationName == "desc":
                $orderByColumn = "LocationName";
                $orderByValue = $Sort->LocationName;
                break;
            case $Sort->Department == "asc" || $Sort->Department == "desc":
                $orderByColumn = "itl.Department";
                $orderByValue = $Sort->Department;
                break;
            case $Sort->BuildingName == "asc" || $Sort->BuildingName == "desc":
                $orderByColumn = "ab.BuildingName";
                $orderByValue = $Sort->BuildingName;
                break;
            case $Sort->Floor == "asc" || $Sort->Floor == "desc":
                $orderByColumn = "ab.Floor";
                $orderByValue = $Sort->Floor;
                break;
            case $Sort->Room == "asc" || $Sort->Room == "desc":
                $orderByColumn = "ab.Room";
                $orderByValue = $Sort->Room;
                break;
            case $Sort->Assignee == "asc" || $Sort->Assignee == "desc":
                $orderByColumn = "itl.AssignedTo";
                $orderByValue = $Sort->Assignee;
                break;
            case $Sort->Date == "asc" || $Sort->Date == "desc":
                $orderByColumn = "Date";
                $orderByValue = $Sort->Date;
                break;
        }

        try {
            return DB::table('ItemTechLog as itl')
                ->where(
                        [
                            'itl.ItemTechId' => $req->ItemTechId,
                            'itl.AreaChanged' => 'Location'
                        ])
                ->leftjoin(ADDRESSBOOK_ALIAS, 'itl.OldValue', '=', 'ab.AddressBookId')
                ->leftjoin('LocationType as lt', 'ab.LocationTypeId', '=', 'lt.LocationTypeId')
                ->selectRaw(
                            'itl.Department,
                            itl.Id,
                            itl.AssignedTo,
                            ab.BuildingName,
                            ab.City,
                            itl.UpdatedAt as Date,
                            ab.Floor,
                            lt.LocationTypeName as LocationName,
                            ab.Room'
                        )
                ->orderBy($orderByColumn, $orderByValue)
                ->paginate($req->PerPage ? $req->PerPage : ItemTech::PAGE_COUNT_10);
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }


    /**
     * update lifecycle status to disposal
     */
    public static function updateTechStatus($req)
    {
        try {
            $lifeCycleStatus = DB::table('v_LifeCycleStatus')->where('LifeCycleStatusId', $req->Status)->first();
            $itemTech = ItemTech::find($req->ItemTechId);
            $user = auth('api')->user();
            $clientId = $user->userClientLink->ClientId;
            $assignedMember = ItemAssigned::where('ItemAssignedId', $itemTech->ItemAssignedId)->first()->UserId;
            if ($assignedMember) {
                $assignedUser = User::find($assignedMember);
                $assignedClientId = $assignedUser->userClientLink->ClientId;
            }
            $status = 'Update';
            $data = [
                $req->ItemTechId,
                'Status',
                $req->Status ? $req->Status : $itemTech->LifeCycleStatusId,
                $itemTech->Comment,
                $itemTech->UpdatedBy,
                $itemTech->UpdatedAt,
                ItemTechLog::setValue('LifeCycleStatusId', $itemTech->LifeCycleStatusId),
                $req->Status ? ItemTechLog::setValue('LifeCycleStatusId', $req->Status) : ItemTech::DELETED,
                null,
                null
            ];
            if (!$lifeCycleStatus) {
                DB::table('ContractItemTech')
                    ->where('ItemtechId', $req->ItemTechId)
                    ->update(['ContractItemTechStatus' => 3]);
                $data[1] = 'Component Removed';
                $data[6] = ItemTechLog::setValue('ItemTechStatus', $req->ItemTechId);
                array_push($data, 1);

                $status = 'Delete';
                $update = ItemTech::where('ItemTechId', $req->ItemTechId)->update(['ItemTechStatus' => 'Deleted']);
            } else {
                $update = ItemTech::where('ItemTechId', $req->ItemTechId)
                        ->update(['LifeCycleStatusId' => $req->Status]);
            }
            if ($update) {
                static::insertInLog(...$data);
                if ($assignedMember) {
                    static::techAlert(
                                        $req->BrandProductId,
                                        $assignedClientId,
                                        $assignedUser->UserId,
                                        $status,
                                        $req->ItemTechId,
                                        $user->UserId,
                                        $clientId
                                    );
                }
                $partners = Contract::where('ClientIdFrom', $clientId)
                    ->whereIn('ContractStatusId', [Contract::ACTIVE, Contract::REACTIVATED])
                    ->pluck('ClientIdTo')->toArray();
                Redis::set('updateTechChart: ' . $clientId, json_encode($partners));
                AssetTriggerJob::dispatch();
            }
            // Socket Events
            $getContractId  = getContractIds($req->ItemTechId);
            foreach ($getContractId as $contractId) {
                $contract = Contract::find($contractId);
                if ($contract->IsDynamic) {
                    // Emit socket event for all partner with active contract
                    GetMemberAndPartnerForSharedAssets::dispatch(
                                        auth('api')->user()->UserId,
                                        $contract->ClientIdTo,
                                        $req->ItemTechId
                                    );
                }
            }
            // Emit socket for all team members:-
            GetMemberAndPartnerForSharedAssets::dispatch(
                                    auth('api')->user()->UserId,
                                    $clientId,
                                    $req->ItemTechId
                                );
            return $update;
        } catch (Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * Restore removed and active assets
     */
    public static function restoreAssets($req)
    {
        try {
            $user = auth('api')->user();
            $clientId = $user->userClientLink->ClientId;
            foreach ($req->ItemTechId as $itemTechId) {
                $itemTech = ItemTech::find($itemTechId);
                $logData = [
                    $itemTechId,
                    'Component Restored',
                    $itemTech->LifeCycleStatusId,
                    $itemTech->Comment,
                    $itemTech->UpdatedBy,
                    $itemTech->UpdatedAt,
                    ItemTechLog::setValue('ItemTechStatus', $itemTechId),
                    ItemTech::ACTIVE,
                    null,
                    null
                ];
                DB::table('ContractItemTech')
                ->where('ItemtechId', $itemTechId)
                ->update(['ContractItemTechStatus' => ItemTech::ACTIVE]);
                array_push($logData, 1);
                $update = ItemTech::where('ItemTechId', $itemTechId)
                            ->update(['ItemTechStatus' => ItemTech::ACTIVE]);
                if ($update) {
                    static::insertInLog(...$logData);
                }

                // Socket Events
                $getContractId  = getContractIds($itemTechId);
                foreach ($getContractId as $contractId) {
                    $contract = Contract::find($contractId);
                    if ($contract->IsDynamic) {
                        // Emit socket event for all partner with active contract
                        GetMemberAndPartnerForSharedAssets::dispatch(
                            auth('api')->user()->UserId,
                            $contract->ClientIdTo,
                            $itemTechId
                        );
                    }
                }
                // Emit socket for all team members:-
                GetMemberAndPartnerForSharedAssets::dispatch(
                            auth('api')->user()->UserId,
                            auth('api')->user()->userClientLink->ClientId,
                            $itemTechId
                        );
            }
            $partners = Contract::where('ClientIdFrom', $clientId)
                ->whereIn('ContractStatusId', [Contract::ACTIVE, Contract::REACTIVATED])
                ->pluck('ClientIdTo')->toArray();
            Redis::set('updateTechChart: ' . $clientId, json_encode($partners));
            AssetTriggerJob::dispatch();
            return $update;
        } catch (Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR //NOSONAR
        }
    }

    /**
     * get current assets count and created assets count
     */
    public static function getTechCount($req)
    {
        try {
            $userClientLink = !$req->has('AssetDiscoverySoftwareFromCommand') ?
                            auth('api')->user()->userClientLink :
                            (object)$req->UserClientLink;
            $clientId = $userClientLink->ClientId;
            $subscription = $userClientLink->subscription;
            // optimization on query
            if ($userClientLink->userClient->RoleId != ClientRole::ENDUSER) {
                $contractIds = Contract::whereIn('ContractStatusId',
                                                [Contract::ACCEPTED,
                                                Contract::REACTIVATED,
                                                Contract::ACTIVE
                                                ])
                    ->where('ClientIdFrom', $clientId)->orWhere('ClientIdTo', $clientId)
                    ->distinct()
                    ->pluck('ContractId')->toArray();
                //users who chose me as partner
                $inactiveCount = DB::table('ContractItemTech')
                    ->whereIn('ContractId', $contractIds)
                    ->whereIn('ContractItemTechStatus', [2, 4])
                    ->count();


                $itemIds = DB::table('ContractItemTech')
                    ->where('ContractItemTechStatus', 1)
                    ->whereIn('ContractId', array_keys($contractIds))
                    ->pluck('ItemTechId');
                $totalCreatedAssets = DB::table('v_ItemTech')->whereIn('ItemTechId', $itemIds)
                    ->join('ItemTechHierarchy as ith', 'ith.ItemTechChildId', '=', 'v_ItemTech.ItemTechId')
                    ->whereNull('ith.ItemTechParentId')
                    ->where('v_ItemTech.ItemTechStatus', '<>', 'Deleted')
                    ->count();
            } else {
                $lifeCycleStatus = DB::table('v_LifeCycleStatus')
                    ->whereIn('LifeCycleStatusName', ['Inactive', 'Pending Inactive'])
                    ->pluck('LifeCycleStatusId');
                $inactiveCount = ItemTech::where('ItemTechStatus', ItemTech::INACTIVE)
                            ->where('ClientId', $clientId)
                            ->count();
                $totalCreatedAssets = DB::table('v_ItemTech')->where('ClientId', $userClientLink->ClientId)
                    ->where('ItemTechStatus', ACTIVE)
                    ->count();
            }
            $subscriber = false;
            $userRoleId = UserRoleLink::where('UserId', $userClientLink->UserId)
                ->first('RoleId');
            if (
                    $userRoleId->RoleId == UserRole::ENDUSERSUBSCRIBER ||
                    $userRoleId->RoleId == UserRole::SUPPLIERSUBSCRIBER ||
                    $userRoleId->RoleId == UserRole::MANUSUBSCRIBER ||
                    $userRoleId->RoleId == UserRole::SUPPORTSUBSCRIBER
                ) {
                $subscriber = true;
            }
            return [
                'Subscriber' => $subscriber,
                'TechnologyCount' => $totalCreatedAssets,
                'MaxAssets' => $subscription ? $subscription->MaxAssets : 0, // current assets
                'InactiveCount' => $inactiveCount
            ];
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * get notification for technology of current logged in user
     * fetch data from ItemTechLog table
     */
    public static function getTechNotification()
    {
        try {
            return DB::table('ItemTechLog')
                ->where('ClientId', auth('api')->user()->userClientLink->ClientId)
                ->whereColumn('CreatedBy', '<>', 'UpdatedBy')
                ->orderByDesc('UpdatedAt')->get();
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * get tech hierarchy for leftside panel
     * fetch data from v_screen_1 view
     */
    public static function techHierarchy($req)
    {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            // get tech in partners
            $partnerContracts = Contract::where('ClientIdTo', $clientId)
                ->whereIn('ContractStatusId', [Contract::ACTIVE, Contract::REACTIVATED])
                ->pluck('ContractId')->toArray();

            $partnerAssets = ContractItemTech::whereIn('ContractId', $partnerContracts)
                            ->pluck('ItemTechId')
                            ->toArray();
            $techGroupIds = ItemTech::when($clientId != ADMIN_CLIENT_ID, fn ($q) =>
                            $q->where('ClientId', $clientId)
                            ->whereIn('ItemTechId', $partnerAssets, 'or'))
                            ->pluck('TechGroupId')
                            ->toArray();
            $groupName = $req->GroupName;

            $groups = DB::query()->fromSub(function ($q) {
                $q->selectRaw(
                                'tg.GroupName,
                                tg.TechGroupId,
                                TechGroupParentId'
                            )->from('TechGroupHierarchy as tgh')
                            ->join('TechGroup as tg', 'tg.TechGroupId', 'tgh.TechGroupChildId');
            }, 'child')
                ->selectRaw(
                                'child.TechGroupId,
                                child.GroupName as `Technology Groups`,
                                tg.GroupName as ParentName'
                            )->leftJoin('TechGroup as tg', 'tg.TechGroupId', 'child.TechGroupParentId')
                ->distinct()
                ->get();

            if ($groupName) {
                $subGroups = $groups->where('ParentName', $groupName);
            } else {
                $subGroups = $groups->where('ParentName', null);
            }

            $techGroups = array();
            foreach ($subGroups as $group) {
                if (in_array($group->TechGroupId, $techGroupIds)) {
                    array_push($techGroups, $group);
                } else {
                    if (static::fetchChild($group->{'Technology Groups'}, $techGroupIds, $groups)) {
                        array_push($techGroups, $group);
                    };
                }
            }
            // send data with groupname
            if ($groupName) {
                $groupData = new stdClass;
                $groupData->{$groupName} = $techGroups;
            } else {
                $groupData = $techGroups;
            }
            return $groupData;
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }


    /**
     * fetch all the child groups
     */
    private static function fetchChild($groupName, $techGroupIds, $groups)
    {
        try {
            $subGroups = $groups->where('ParentName', $groupName);
            $techGroupFound = false;
            foreach ($subGroups as $group) {
                if (in_array($group->TechGroupId, $techGroupIds)) {
                    $techGroupFound = true;
                } else {
                    $techGroupFound = static::fetchChild($group->{'Technology Groups'}, $techGroupIds, $groups);
                }

                if ($techGroupFound) {
                    break;
                }
            }
            return $techGroupFound;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * check if current user is partner
     * if partner then get his companyid
     * acc to companyid fetch contracts
     * get items list along with permissions from ContractItemTech
     */
    public static function getContractItems($req)
    {
        try {
            $user = auth('api')->user();
            $contractIds = Contract::where('CompanyIdTo', property_exists($req, 'Export') &&
                        $req->Export ?
                        $req->CompanyId :
                        $user->userClientLink->CompanyId
                    )
                ->join('ContractType as ct', 'ct.ContractTypeId', '=', 'Contract.ContractTypeId')
                ->whereIn('ContractStatusId', [Contract::ACTIVE, Contract::REACTIVATED])
                ->where('ct.ClientRoleIdTo', property_exists($req, 'Export') &&
                        $req->Export ?
                        $req->RoleId :
                        $user->userClientLink->userClient->RoleId
                        )
                ->pluck('ContractPermissionId', 'ContractId')->toArray();

            $contractItems = DB::table('ContractItemTech')
                            ->whereIn('ContractItemTechStatus', [1, 2, 4])
                            ->whereIn('ContractId', array_keys($contractIds))
                            ->get();

            $items = array();
            // get each contract with permission
            foreach ($contractIds as $contractId => $permissionId) {
                //get list of itemtechid from contract
                $itemTechId = $contractItems->where('ContractId', '=', $contractId)
                            ->pluck('ContractItemTechStatus', 'ItemTechId');
                //return multiple values as one contract can have multiple tech
                // associate permission with each itemtech
                foreach ($itemTechId as $techId => $status) {
                    $obj = new \stdClass;
                    $obj->Status = $status;
                    // check if there is already tech exists with permission read, then overwrite it
                    if ((array_key_exists($techId, $items) &&
                        $items[$techId]->Permission == 1) ||
                        !array_key_exists($techId, $items)
                        ) {
                        $obj->Permission = $permissionId;
                    } else {
                        $obj->Permission = 1;
                    }
                    $items[$techId] = $obj;
                }
            }
            return self::getAddedTechListing($req, $items);
        } catch (Exception $e) {
            \Log::info($e->getMessage());
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * search tech hierarchy for leftside panel
     * fetch data from v_screen_1 view
     */
    public static function searchTechHierarchy($req)
    {
        try {
            $subGroups = DB::table('v_screen_1')
                        ->select('Technology Groups')
                        ->where('Status', '<>', ItemTech::DELETED)
                        ->where('Technology Groups', 'like', "%{$req->SearchInput}%")
                        ->get();
            $techTypes = static::getTechType($req->SearchInput);
            $brands = static::getBrandsList($req->SearchInput);
            $partners = static::getPartnersList();
            $locations = static::getLocationsList($req->SearchInput);
            $status = static::getStatusesList();

            return [
                'Groups' => $subGroups,
                'TechTypes' => $techTypes,
                'Brands' => $brands,
                'Partners' => $partners,
                'Locations' => $locations,
                'Status' => $status
            ];
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * get tech type
     * fetch data from techtype table
     */
    public static function getTechType($searchInput = '')
    {
        try {
            return DB::table('TechTypes')->select('TechType')
                ->where('TechTypesStatus', User::Active)
                ->where('TechType', 'like', "%{$searchInput}%")
                ->get();
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * Showing in sidebar
     * get brand list under which techs are added
     */
    public static function getBrandsList($searchInput = '')
    {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            return DB::table('ItemTech as it')
                ->join('Brand as b', 'b.BrandId', 'it.BrandId')
                ->when($clientId != ADMIN_CLIENT_ID, fn ($q) => $q->where('it.ClientId', $clientId))
                ->where('b.BrandName', 'like', "%{$searchInput}%")
                ->distinct()
                ->orderBy('b.BrandName', 'ASC')
                ->pluck('b.BrandName')->toArray();
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * Showing in dropdown
     * get brands order by name
     */
    public static function getBrandsOrderByName($request)
    {
        try {
            return DB::table('Brand')->where('BrandName', 'like', "%{$request->SearchInput}%")
                ->where('BrandStatus', BrandProductMasterView::ACTIVE)
                ->orderBy('BrandName', $request->OrderBy)
                ->paginate(BrandView::PAGE_COUNT);
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * Showing in dropdown
     * get products order by name
     */
    public static function getProductsOrderByName($request)
    {
        try {
            return DB::table('BrandProductMaster')
                ->where('ProductId', 'like', "%{$request->SearchInput}%")
                ->where('ProductStatus', BrandProductMasterView::ACTIVE)
                ->orderBy('ProductId', $request->OrderBy)
                ->skip(($request->page - 1) * 10)->take($request->Records)->get();
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * Showing in sidebar
     * get partners list which are associated to tech
     */
    public static function getPartnersList()
    {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            $partners = \DB::table('v_Partner')->select('CompanyName', 'CompanyRoleId')
                     ->when($clientId != ADMIN_CLIENT_ID, fn ($q) =>
                            $q->where(['ClientId' => $clientId])
                            )
                     ->groupByRaw('1, 2')->get();
            $brandIds = ItemTech::when($clientId != ADMIN_CLIENT_ID, fn ($q) =>
                         $q->where('ClientId', $clientId)
                         )->pluck('BrandId')
                        ->toArray();
            $companyIds = CompanyBrand::whereIn('BrandId', $brandIds)
                        ->pluck('CompanyId')
                        ->toArray();
            $manufacturers = Company::whereIn('CompanyId', $companyIds)
                        ->pluck('CompanyName')
                        ->toArray();
            return [
                'Manufacturers' => $manufacturers,
                'Suppliers' => $partners->where('CompanyRoleId', PartnerDetails::SUPPLIER)
                                ->pluck('CompanyName'),
                'SupportPartners' => $partners->where('CompanyRoleId', PartnerDetails::SUPPORTPARTNER)
                                ->pluck('CompanyName')
            ];
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * Show list in sidebar
     * get locations list which are associated to tech
     */
    public static function getLocationsList($searchInput = '')
    {
        try {
            $company = auth('api')->user()->userClientLink;
            $locationIds = CompanyAddress::join(
                            ADDRESSBOOK_ALIAS,
                            'CompanyAddress.AddressBookId',
                            '=',
                            'ab.AddressBookId'
                        )
                ->join('LocationType as lt', 'lt.LocationTypeId', '=', 'ab.LocationTypeId')
                ->join(CLIENT_ALIAS, 'c.ClientId', '=', 'CompanyAddress.ClientIdAddedBy')
                ->whereNull('ab.DeletedAt')
                ->where(['AddressTypeId' => AddressBook::OFFICE_ADR])
                ->when($company->ClientId != ADMIN_CLIENT_ID, fn ($q) =>
                        $q->where(
                                    [
                                        'CompanyId' => $company->CompanyId,
                                        'c.RoleId' => $company->userClient->RoleId
                                    ]
                                ))
                ->pluck('lt.LocationTypeId')->toArray();
            return LocationType::whereIn('LocationTypeId', $locationIds)
                ->where('LocationTypeName', 'like', "%{$searchInput}%")
                ->where('LocationTypeStatus', '<>', LocationType::DELETED)
                ->orderBy('LocationTypeName', 'ASC')
                ->distinct()
                ->pluck('LocationTypeName');
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * Show list in sidebar
     * get status list in sidebar from v_LifeCycleStatus view
     */
    public static function getStatusesList()
    {
        try {
            return DB::table('v_LifeCycleStatus')
                ->select('LifeCycleStatusName')
                ->distinct()->pluck('LifeCycleStatusName');
        } catch (Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * change message status
     */
    public static function changeMessageStatus($request)
    {
        try {
            DB::beginTransaction();
            $clientMessage = DB::table('ClientMessageLink')->where(['ClientMessageLinkId' => $request->ClientMessageLinkId, 'UserId' => $request->UserIdTo])->update([
                'IsPublic' => $request->IsPublic
            ]);
            if ($clientMessage) {
                DB::commit();
                return true;
            }

            DB::rollBack();
            return false;
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * Show list of recipients in add message drpdown
     */
    public static function getMessageRecipients($request)
    {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            $userIds = UserClientLink::where('ClientId', $clientId)->pluck('UserId')->toArray();
            $users = User::whereIn('UserId', $userIds)
                ->where('UserId', '<>', auth('api')->user()->UserId)
                ->selectRaw('UserId, Email, concat(FirstName, " ", Lastname) as UserName')
                ->when($request->filled('SearchRecipientEmail'), fn ($q) => $q->where('Email', 'like', "%{$request->SearchRecipientEmail}%"))
                ->get()->toArray();
            $clients = Contract::whereIn('ContractStatusId', [Contract::ACCEPTED, Contract::REACTIVATED, Contract::ACTIVE])
                ->when($request->filled('ItemTechId'), fn ($q) => $q->join('ContractItemTech as cit', 'cit.ContractId', '=', 'Contract.ContractId')->where('cit.ItemTechId', $request->ItemTechId))
                ->selectRaw('(CASE WHEN ClientIdFrom = ? THEN ClientIdTo WHEN ClientIdTo = ? THEN ClientIdFrom END) as ClientId', [$clientId, $clientId])
                ->get();
            $partnerIds = UserClientLink::whereIn('ClientId', $clients)->pluck('UserId')->toArray();
            $partners = User::whereIn('UserId', $partnerIds)
                ->selectRaw('UserId, Email, concat(FirstName, " ", Lastname) as UserName')
                ->when($request->filled('SearchRecipientEmail'), fn ($q) => $q->where('Email', 'like', "%{$request->SearchRecipientEmail}%"))
                ->get()->toArray();
            array_push($users, ...$partners);
            return $users;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }


    /**
     * get list of messages
     */
    public static function getMessages($request)
    {
        try {
            $userId = auth('api')->user()->UserId;
            $itemId = $request->ItemTechId;
            $deletedMsgs = DB::table('ClientMessagePublic')->where(['UserId' => $userId, 'IsDeleted' => 1])
                ->pluck('ClientMessageLinkId')->toArray();

            $message =  DB::table('v_MessageQuery')
                ->selectRaw(
                    'UserNameFrom as MessageFrom,
                                        UserNameTo as MessageTo,
                                        IF(UserIdFrom=(?),ClientRoleNameTo,ClientRoleNameFrom) PartnerType,
                                        ClientMessageSubject,
                                        ClientMessageDetail,
                                        EmailFrom,
                                        EmailTo,
                                        UserIdTo,
                                        UserIdFrom,
                                        IsPublicLink as IsPublic,
                                        CreatedAt as Date,
                                        ClientMessageId,
                                        ContractId,
                                        ClientMessageLinkId',
                    [$userId]
                )->where('ItemTechId', $itemId)
                ->whereNotIn('ClientMessageLinkId', $deletedMsgs)
                ->where(fn ($q) => $q->where('IsPublicLink', 1)
                    ->orWhere(
                        fn ($q) => $q->where('IsPublicLink', 0)
                            ->where(fn ($q) =>
                            $q->where('UserIdFrom', $userId)->orWhere('UserIdTo', $userId))
                    ))
                ->orderBy('CreatedAt', 'desc')
                ->paginate($request->PerPage ? $request->PerPage : ItemTech::PAGE_COUNT_10);
            $message->getCollection()->transform(function ($rec) use ($userId) {
                if ($rec->ContractId) {
                    $rec->ContractId = Contract::find($rec->ContractId)->ContractIdReference;
                }
                if ($rec->UserIdFrom == $userId || $rec->UserIdTo == $userId) {
                    $rec->Permission = 'Write';
                } else {
                    $rec->Permission = 'Read';
                }
                return $rec;
            });
            return $message;
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * get payment partner
     */
    public static function getPaymentPartner()
    {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            return DB::table('v_Partner')->select('CompanyId as PartnerId', 'CompanyName as PartnerName')
                ->distinct()
                ->where('PartnerStatus', User::Active)
                ->where('ClientId', $clientId)
                ->limit(20)->get();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * tech cost type
     */
    public static function getTechCostType($req)
    {
        try {
            return CostTypeView::select('CostTypeId', 'CostTypeName')
                        ->where('TechTypesId', $req->TechTypesId)
                        ->get();
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * tech payment period
     */
    public static function getPaymentPeriod($req)
    {
        try {
            return PaymentPeriodView::selectRaw('PaymentPeriodId, PaymentPeriodName')
                    ->where('PaymentTypeId', $req->PaymentTypeId)
                    ->get();
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }


    /**
     * tech payment type
     */
    public static function getPaymentType($req)
    {
        try {
            return PaymentTypeView::selectRaw('PaymentTypeId, PaymentTypeName')
                                ->where('CostTypeId', $req->CostTypeId)
                                ->orderBy('PaymentTypeName', 'asc')->get();
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }


    /**
     * get Tech Buget Payment
     *
     */
    public static function getTechBugetPayment()
    {
        try {
           return Currency::select('CurrencyId', 'CurrencyCode')->whereNull('DeletedAt')->get();
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * get Tech Cost Attributes
     *
     */
    public static function getTechCostAttributes($request)
    {
        try {
            if (!isset($request->BulkEdit)) {
                $costAttributes = CostAttributes::selectRaw('CostTypeAttributeId, CostTypeAttributeName, max(ValueList) as ValueList, IsMandatory, DataType, max_length, AttributeType, UnitOfMeasure')
                    ->when(!$request->Wizard, fn ($q) => $q->where('CostTypeId', $request->CostTypeId))
                    ->groupByRaw('1,2,4,5,6,7,8')->get();
            } else {
                $attributeIds = CostAttributes::select('CostTypeAttributeId')
                        ->where('CostTypeName', $request->CostTypeName)
                        ->pluck('CostTypeAttributeId')->toArray();
                $costAttributes = CostAttributes::selectRaw(
                        'CostTypeAttributeId,
                        CostTypeAttributeName,
                        max(ValueList) as ValueList,
                        IsMandatory,
                        DataType,
                        max_length,
                        AttributeType,
                        UnitOfMeasure')->where('CostTypeName', $request->CostTypeName)
                    ->groupByRaw('1,2,4,5,6,7,8')->get()
                    ->concat(CostTypeAttribute::selectRaw(
                        'CostTypeAttributeId,
                        CostTypeAttributeName,
                        "" as ValueList,
                        IsMandatory,
                        "" as DataType,
                        max_length,
                        AttributeType,
                        UnitOfMeasure')
                        ->get()->map(function($q) {
                            $q['CostTypeAttributeName'] = '[' . $q['CostTypeAttributeName'] . ']';
                            return $q;
                        })
                        ->whereNotIn('CostTypeAttributeId', $attributeIds));
            }
            $costAttributes->transform(function ($el) {
                if ($el->DataType == 'DropDown') {
                    $el->ValueList = explode(' | ', $el->ValueList);
                }
                return $el;
            });
            return !$request->Wizard ? $costAttributes->groupBy('AttributeType') : $costAttributes;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * insert item in alert if added or updated
     */
    public static function techAlert($productId, $assignedClientId, $assignedUserId, $updateOrCreate, $itemTechId, $userId, $clientId, $location = null)
    {
        try {
            TechAlert::dispatch($productId, $assignedClientId, $assignedUserId, $updateOrCreate, $itemTechId, $userId, $clientId, $location)->delay(now()->addSeconds(5));
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    protected $containing_product_or = false;
    protected $containing_description_or = false;
    protected $containing_features_or = false;

    protected $containing_product_and = false;
    protected $containing_description_and = false;
    protected $containing_features_and = false;

    protected $containing_product_not_or = false;
    protected $containing_discription_not_or = false;
    protected $containing_features_not_or = false;

    /**
     * This used to filter through advance search option.
     *
     * @param $request
     * @return mixed
     */
    public function advanceFilter($request)
    {
        try {
            $sort = getSorting($request->Sort, 'ProductId', 'asc');
            $this->brand = !empty($request->brand) ?  $request->brand : $this->brand;
            $this->brandtype = !empty($request->type) ? $request->type : $this->brandtype;
            $this->groupName = !empty($request->groupName) ? $request->groupName : $this->groupName;
            $this->filters = !empty($request->filter) ? (object) $request->filter : $this->filters;

            if (!empty($request->groupName)) {
                $techHierarchy = DB::table('v_screen_1_Technology_SubGroups')
                                   ->where('GroupName', $request->groupName)->first();
                if ($techHierarchy) {
                    $this->techHierarchyIds = explode('/', $techHierarchy->display_hierarchy);
                }
            }

            $this->productOr = strpos($this->filters->containing['product'], 'OR');
            $this->productDesOr = strpos($this->filters->containing['discription'], 'OR');
            $this->productFeatOr = strpos($this->filters->containing['features'], 'OR');

            // check if productid is present in request payload containing parameter
            $this->filters->containing['product'] = strpos($this->filters->containing['product'], 'OR') ? explode("OR", $this->filters->containing['product']) : explode(" ", $this->filters->containing['product']);
            $this->filters->containing['discription'] = strpos($this->filters->containing['discription'], 'OR') ? explode("OR", $this->filters->containing['discription']) : explode(" ", $this->filters->containing['discription']);
            $this->filters->containing['features'] = strpos($this->filters->containing['features'], 'OR') ? explode("OR", $this->filters->containing['features']) : explode(" ", $this->filters->containing['features']);

            $this->productNotOr = strpos($this->filters->not_containing['product'], 'OR');
            $this->productNotDesOr = strpos($this->filters->not_containing['discription'], 'OR');
            $this->productNotFeatOr = strpos($this->filters->not_containing['features'], 'OR');

            // not containing condition
            $this->filters->not_containing['product'] = strpos($this->filters->not_containing['product'], 'OR') ? explode("OR", $this->filters->not_containing['product']) : explode(" ", $this->filters->not_containing['product']);
            $this->filters->not_containing['discription'] = strpos($this->filters->not_containing['discription'], 'OR') ? explode("OR", $this->filters->not_containing['discription']) : explode(" ", $this->filters->not_containing['discription']);
            $this->filters->not_containing['features'] = strpos($this->filters->not_containing['features'], 'OR') ? explode("OR", $this->filters->not_containing['features']) : explode(" ", $this->filters->not_containing['features']);

            if (!empty($request->groupName)) {
                $techHierarchy = DB::table('v_screen_1_Technology_SubGroups')
                                   ->where('GroupName', $request->groupName)->first();
                if ($techHierarchy) {
                    $this->techHierarchyIds = explode('/', $techHierarchy->display_hierarchy);
                }
            }

            //advance search basic query
            $this->execute = BrandProductMasterView::select(
                'BrandProductId',
                'BrandId',
                'TechType',
                'GroupName',
                'BrandName',
                'ProductId',
                'ProductDescription',
                'ProductFeatures',
                'TechTypesId',
                'TechGroupId',
                'EndOfLife'
            )
                ->where('ProductStatus', BrandProductMasterView::ACTIVE);
            // Execution of Query with Filters
            //\DB::enableQueryLog();
            $this->execute = $this->executeQuery();
            // Result Set
            return $this->execute->orderBy(
                                            $sort['Column'],
                                            $sort['Value'])
                                    ->paginate($request->perPage ?? BrandProductMasterView::PAGE_COUNT);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR //NOSONAR
        }
    }


    /**
     * This used to set initial level query execution for advance filter
     *
     * @return mixed
     */
    private function executeQuery()
    {
        try {
            $product_c = $this->filters->containing['product'];
            $product_cd = $this->filters->containing['discription'];
            $product_cf = $this->filters->containing['features'];

            $product_cn = $this->filters->not_containing['product'];
            $product_cnd = $this->filters->not_containing['discription'];
            $product_cnf = $this->filters->not_containing['features'];

            $this->execute->when(!empty($this->brand), fn ($q) => $q->where('BrandId', $this->brand))
                ->when(!empty($this->brandtype), fn ($q) => $q->where('TechType', $this->brandtype))
                ->when(!empty($this->groupName), fn ($q) => $q->whereIn('TechGroupId', $this->techHierarchyIds))
                // filter with containing
                ->when(!empty($product_c), function ($q) use ($product_c) {
                    // dd($product_c);
                    if (strpos($product_c[0], "'") !== FALSE) {
                        $pz = str_ireplace("'", '', $product_c[0]);
                        $q->where('ProductId', $pz);
                    } else {
                        $condition = "ProductId like '%" . trim($product_c[0]) . "%'";
                        if (!$this->productOr) {
                            for ($i = 1; $i < sizeof($product_c); $i++) {
                                $condition = $condition . " and ProductId like '%" . trim($product_c[$i]) . "%'";
                            }
                        } else {
                            for ($i = 1; $i < sizeof($product_c); $i++) {
                                $condition = $condition . " or ProductId like '%" . trim($product_c[$i]) . "%'";
                            }
                        }
                        $q->whereRaw('(' . $condition . ')');
                    }
                })
                ->when(!empty($product_cd[0]), function ($q) use ($product_cd) {
                    if (strpos($product_cd[0], "'") !== FALSE) {
                        $pz = str_ireplace("'", '', $product_cd[0]);
                        $q->where('ProductDescription', $pz);
                    } else {
                        $condition = "ProductDescription like '%" . trim($product_cd[0]) . "%'";
                        if (!$this->productDesOr) {
                            for ($i = 1; $i < sizeof($product_cd); $i++) {
                                $condition = $condition . " and ProductDescription like '%" . trim($product_cd[$i]) . "%'";
                            }
                        } else {
                            for ($i = 1; $i < sizeof($product_cd); $i++) {
                                $condition = $condition . " or ProductDescription like '%" . trim($product_cd[$i]) . "%'";
                            }
                        }
                        $q->whereRaw('(' . $condition . ')');
                    }
                })
                ->when(!empty($product_cf[0]), function ($q) use ($product_cf) {
                    if (strpos($product_cf[0], "'") !== FALSE) {
                        $pz = str_ireplace("'", '', $product_cf[0]);
                        $q->where('ProductFeatures', $pz);
                    } else {
                        $condition = "ProductFeatures like '%" . trim($product_cf[0]) . "%'";
                        if (!$this->productFeatOr) {
                            for ($i = 1; $i < sizeof($product_cf); $i++) {
                                $condition = $condition . " and ProductFeatures like '%" . trim($product_cf[$i]) . "%'";
                            }
                        } else {
                            for ($i = 1; $i < sizeof($product_cf); $i++) {
                                $condition = $condition . " or ProductFeatures like '%" . trim($product_cf[$i]) . "%'";
                            }
                        }
                        $q->whereRaw('(' . $condition . ')');
                    }
                })
                // filter with not containing
                ->when(!empty($product_cn[0]), function ($q) use ($product_cn) {
                    if (strpos($product_cn[0], "'") !== FALSE) {
                        $pz = trim($product_cn[0]);
                        $x = str_ireplace("'",  "", $pz);
                        $q->where('ProductId', '<>', $x);
                    } else {
                        $condition = "ProductId like '%" . trim($product_cn[0]) . "%'";
                        if (!$this->productNotOr) {
                            for ($i = 1; $i < sizeof($product_cn); $i++) {
                                $condition = $condition . " and ProductId like '%" . trim($product_cn[$i]) . "%'";
                            }
                        } else {
                            for ($i = 1; $i < sizeof($product_cn); $i++) {
                                $condition = $condition . " or ProductId like '%" . trim($product_cn[$i]) . "%'";
                            }
                        }
                        $q->whereRaw('not (' . $condition . ')');
                    }
                })
                ->when(!empty($product_cnd[0]), function ($q) use ($product_cnd) {
                    if (strpos($product_cnd[0], "'") !== FALSE) {
                        $pz = trim($product_cnd[0]);
                        $x = str_ireplace("'",  "", $pz);
                        $q->where('ProductDescription', '<>', $x);
                    } else {
                        $condition = "ProductDescription like '%" . trim($product_cnd[0]) . "%'";
                        if (!$this->productNotDesOr) {
                            for ($i = 1; $i < sizeof($product_cnd); $i++) {
                                $condition = $condition . " and ProductDescription like '%" . trim($product_cnd[$i]) . "%'";
                            }
                        } else {
                            for ($i = 1; $i < sizeof($product_cnd); $i++) {
                                $condition = $condition . " or ProductDescription like '%" . trim($product_cnd[$i]) . "%'";
                            }
                        }
                        $q->whereRaw('not (' . $condition . ')');
                    }
                })
                ->when(!empty($product_cnf[0]), function ($q) use ($product_cnf) {
                    if (strpos($product_cnf[0], "'") !== FALSE) {
                        $pz = trim($product_cnf[0]);
                        $x = str_ireplace("'",  "", $pz);
                        $q->where('ProductFeatures', $x);
                    } else {
                        $condition = "ProductFeatures like '%" . trim($product_cnf[0]) . "%'";
                        if (!$this->productNotFeatOr) {
                            for ($i = 1; $i < sizeof($product_cnf); $i++) {
                                $condition = $condition . " and ProductFeatures like '%" . trim($product_cnf[$i]) . "%'";
                            }
                        } else {
                            for ($i = 1; $i < sizeof($product_cnf); $i++) {
                                $condition = $condition . " or ProductFeatures like '%" . trim($product_cnf[$i]) . "%'";
                            }
                        }
                        $q->whereRaw('not (' . $condition . ')');
                    }
                });
            return $this->execute;
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * validate product information
     */
    public static function validateProduct($request)
    {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            $res = [];
            Log::channel('bulk-upload-tech')->info('Validate products request', [
                'Request' => $request->all(),
                'Timestamp' => now('UTC')
            ]);
            foreach ($request->Data as $data) {
                $err = [];
                $requiredFields = [];
                $invalidErr = [];
                $inactiveErr = [];
                $deletedErr = [];
                $upload = true;
                $data = (object)$data;
                $brand = Brand::where('BrandName', isset($data->Brand) && $data->Brand ? $data->Brand : null)
                    // ->whereIn('ClientId', [$clientId, UserRole::ADMIN])
                    ->first();
                $data->Validation = "";

                if (!isset($data->Brand) || (isset($data->Brand) && !$data->Brand)) {
                    array_push($requiredFields, 'Brand');
                    $upload = false;
                } elseif (!$brand) {
                    array_push($invalidErr, 'Brand');
                    $upload = false;
                } elseif ($brand->BrandStatus == 'Inactive') {
                    array_push($inactiveErr, 'Brand');
                    $upload = false;
                } elseif ($brand->BrandStatus == 'Deleted') {
                    array_push($deletedErr, 'Brand');
                    $upload = false;
                }

                $product = BrandProductMaster::join('TechGroup as tg', 'tg.TechGroupId', '=', 'BrandProductMaster.TechGroupId')
                                            ->where('tg.TechGroupStatus', ItemTech::ACTIVE)
                                            ->where(['BrandId' => $brand ? $brand->BrandId : null, 'ProductId' => isset($data->Product) && $data->Product ? $data->Product : null])
                    // ->whereIn('ClientId', [$clientId, UserRole::ADMIN])
                    ->first();

                $data->ProductDesc = $product ? $product->ProductDescription : NULL;

                if (!isset($data->Product) || (isset($data->Product) && !$data->Product)) {
                    array_push($requiredFields, 'Product');
                    $upload = false;
                } elseif (!$product) {
                    array_push($invalidErr, 'Product');
                    $upload = false;
                } elseif ($product->ProductStatus == 'Inactive') {
                    array_push($inactiveErr, 'Product');
                    $upload = false;
                } elseif ($product->ProductStatus == 'Deleted') {
                    array_push($deletedErr, 'Product');
                    $upload = false;
                }

                if (property_exists($data, Company::Supplier) && $data->Supplier) {
                    $compId = Company::where('CompanyName', $data->Supplier)->first();
                    if (!$compId) {
                        array_push($invalidErr, 'Supplier');
                        $upload = false;
                    } else {
                        $supplier = PartnerDetails::where(['CompanyId' => $compId->CompanyId, 'ClientId' => $clientId, 'RoleId' => 3])->first();
                        if (!$supplier) {
                            array_push($invalidErr, 'Supplier');
                            $upload = false;
                        } elseif ($supplier->Status == PartnerDetails::INACTIVE) {
                            array_push($inactiveErr, 'Supplier');
                            $upload = false;
                        } elseif ($supplier->Status == PartnerDetails::DELETED) {
                            array_push($deletedErr, 'Supplier');
                            $upload = false;
                        }
                    }
                }

                if (property_exists($data, Company::Support_partner) && $data->SupportPartner) {
                    $compId = Company::where('CompanyName', $data->SupportPartner)->first();
                    if (!$compId) {
                        array_push($invalidErr, 'Support Partner');
                        $upload = false;
                    } else {
                        $support = PartnerDetails::where(['CompanyId' => $compId->CompanyId, 'ClientId' => $clientId, 'RoleId' => 4])->first();
                        if (!$support) {
                            array_push($invalidErr, 'Support Partner');
                            $upload = false;
                        } elseif ($support->Status == PartnerDetails::INACTIVE) {
                            array_push($inactiveErr, 'Support Partner');
                            $upload = false;
                        } elseif ($support->Status == PartnerDetails::DELETED) {
                            array_push($deletedErr, 'Support Partner');
                            $upload = false;
                        }
                    }
                }

                if (!isset($data->ItemTechCount) || (isset($data->ItemTechCount) && !$data->ItemTechCount)) {
                    array_push($requiredFields, 'Item count to import');
                    $upload = false;
                } elseif (!is_numeric($data->ItemTechCount)) {
                    array_push($err, __('message.is_numeric', ['name' => 'Item count to import']));
                    $upload = false;
                }

                if (count($requiredFields)) {
                        array_push($err, __('message.combined_required_field_validation', ['name' => implode(', ', $requiredFields)]));
                }
                if (count($invalidErr)) {
                    array_push($err, __('message.is_invalid', ['name' => implode(', ', $invalidErr)]));
                }
                if (count($inactiveErr)) {
                    array_push($err, __('message.is_inactive', ['name' => implode(', ', $inactiveErr)]));
                }
                if (count($deletedErr)) {
                    array_push($err, __('message.is_deleted', ['name' => implode(', ', $deletedErr)]));
                }

                if ($request->Upload && $upload) {
                    !count($err) ? array_push($res, $data) : "";
                    $data->Upload = __('message.upload_prepared');
                    $data->Validation = "";
                    $data->BrandProductId = !count($err) ? $product->BrandProductId : "";
                } else {
                    $data->Validation = count($err) ? implode(', ', $err) : "";
                    array_push($res, $data);
                }
            }
            return ['data' => $res, 'Upload' => $upload];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * create data wizard template
     */
    public static function createTemplate($request)
    {
        try {
            $groupType = BrandProductMasterView::whereIn('BrandProductId', array_map(fn ($el) => $el['BrandProductId'], $request->Data))
                ->whereNotIn('BrandProductId', $request->Exclude)->select('GroupName', 'TechType')->groupByRaw('1,2')->get();

            $products = BrandProductMasterView::whereIn('BrandProductId', array_map(fn ($el) => $el['BrandProductId'], $request->Data))
                ->whereNotIn('BrandProductId', $request->Exclude)
                ->where(['GroupName' => count($groupType) ? $groupType->first()->GroupName : "", 'TechType' => count($groupType) ? $groupType->first()->TechType : ""])
                ->pluck('BrandProductId')->toArray();
            $res = [];

            foreach ($request->Data as $data) {
                $data = (object)$data;
                if (in_array($data->BrandProductId, $products)) {
                    $brandProductMaster = BrandProductMasterView::where('BrandProductId', $data->BrandProductId)->get()->first();
                    $statusList = self::getLifeCycleListStatus($brandProductMaster->TechTypesId);
                    for ($i = 0; $i < $data->ItemTechCount; $i++) {
                        $data->TechGroup = $groupType->first()->GroupName;
                        $data->TechType = $groupType->first()->TechType;
                        $dynaAttributes = self::getProductAttributes($groupType->first());
                        $wiz = new stdClass;
                        $wiz->Wizard = true;
                        $dynaCostAttributes = self::getTechCostAttributes($wiz);

                        $attr = [];
                        foreach ($dynaAttributes as $attribute) {
                            $obj = new stdClass;
                            $obj->headerName = $attribute->Name;
                            $obj->field = $attribute->TechAttributeId;
                            $obj->type = $attribute->Type;
                            $obj->IsMandatory = $attribute->Mandatory;
                            $obj->accepted = self::getAttributeAcceptedValues($attribute->TechAttributeId, $attribute->Type, $attribute->Name);
                            array_push($attr, $obj);
                        }

                        $costAttr = [];
                        foreach ($dynaCostAttributes as $attribute) {
                            $obj = new stdClass;
                            $obj->headerName = $attribute->CostTypeAttributeName;
                            $obj->field = $attribute->CostTypeAttributeId;
                            $obj->type = $attribute->DataType;
                            $obj->IsMandatory = $attribute->IsMandatory;
                            $obj->accepted = self::getAttributeAcceptedValues(
                                            $attribute->CostTypeAttributeId,
                                            $attribute->DataType,
                                            $attribute->CostTypeAttributeName,
                                            $attribute->ValueList
                                        );
                            array_push($costAttr, $obj);
                        }

                        $assetConfig = auth('api')->user()->userClientLink->userClient->AssetIdConfig;
                        if ($assetConfig != Client::COMPLETE) {
                            $obj = new stdClass;
                            $obj->headerName = 'AssetId';
                            $obj->field = 'AssetId';
                            $obj->type = 'Varchar';
                            $obj->IsMandatory = 1;
                            $obj->accepted = self::getAttributeAcceptedValues('AssetId', 'Varchar');
                            array_push($attr, $obj);
                        }

                        $obj = new stdClass;
                        $obj->headerName = 'Status';
                        $obj->field = 'Status';
                        $obj->type = 'Varchar';
                        $obj->IsMandatory = 1;
                        $obj->accepted = $statusList;
                        array_push($attr, $obj);

                        $data->Attributes = $attr;
                        $data->CostAttributes = $costAttr;
                        array_push($res, $data);
                    }
                }
            }
            return $res;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * validate component data
     */
    public static function validateComponent($req)
    {
        $parents = [];
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            $res = [];
            $upload = true;
            foreach ($req->Data as $data) {
                $validationError = [];
                $validationWarning = [];
                $requiredWarnings = [];
                if (!isset($data['ParentId'])) {
                    array_push($requiredWarnings, 'ParentId');
                } else {
                    $parent = array_filter(explode(';', $data['ParentId']), fn ($el) => ($el != "" || $el != null));
                    $parents = str_replace(" ", "", $parent);
                }
                $parentPresent = ItemTech::whereIn('AssetId', $parents)->where(['ClientId' => $clientId])
                    ->pluck('AssetId')->toArray();
                if ($parents) {
                    if (!count($parentPresent)) {
                        array_push($validationError, __("message.asset_not_found", ['name' => implode(', ', $parents)]));
                        $upload = false;
                    } else {
                        $parentNotPresent = array_diff(array_unique($parents), $parentPresent);
                        if (count($parentNotPresent)) {
                            array_push($validationError, __("message.asset_not_found", ['name' => implode(', ', $parentNotPresent)]));
                            $upload = false;
                        }
                    }

                    $parentsDup = array_count_values($parents);
                    $dups = array_filter($parentsDup, fn ($el) => $el > 1);
                    if (count($dups)) {
                        array_push($validationWarning, __("message.no_dups", ['name' => implode(', ', array_keys($dups))]));
                    }

                    $notActiveParents = ItemTech::whereIn('AssetId', $parents)->where([
                        // 'BrandProductId' => $data['BrandProductId'],
                        'ClientId' => $clientId
                    ])->whereNotIn('LifeCycleStatusId', [1, 8, 12, 14])->pluck('AssetId')->toArray();

                    if (count($notActiveParents)) {
                        array_push($validationWarning, __('message.not_active_asset', ['name' => implode(', ', $notActiveParents)]));
                    }

                    if (in_array($data['AssetId'], $parents)) {
                        array_push($validationError, __('message.same_assetId_parentId', ['name' => $data['AssetId']]));
                        $upload = false;
                    }
                }

                $data['ValidationError'] = implode(', ', $validationError);
                if (count($requiredWarnings)) {
                    array_push($validationWarning, __('message.combined_required_field_validation', ['name' => implode(', ', $requiredWarnings)]));
                }
                $data['ValidationWarning'] = implode(', ', $validationWarning);
                $data['ParentId'] = implode(';', $parents);
                array_push($res, $data);
            }
            return ['data' => $res, 'Upload' => $upload];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * create bulk assets data
     */
    public static function createAssets($req)
    {
        try {
            $user = $req->has('UI') ? User::find($req->UserId) : auth('api')->user();
            $clientId = $req->has('UI') ? $req->ClientId :$user->userClientLink->ClientId;
            $userId = $req->has('UI') ? $req->UserId : $user->UserId;
            $locationId = $user->LocationTypeId;
            $deptLink = ClientDeptLink::where('ClientDeptLinkId', $user->ClientDeptLinkId)->first();
            $res = [];
            $uiRes =[];
            $technology = new Technology();
            /**
             * Log file request all data
             */
            Log::channel('bulk-upload-tech')->info('Bulk Upload Request', [
                'Request' => $req->all(),
                'Timestamp' => now('UTC')
            ]);
            foreach ($req->Data as $data) {
                if ($req->has('UI')) {
                    $nonUIData = [];
                    $nonUIData['ClientId'] = $clientId;
                    $nonUIData['UserId'] = $userId;
                    $nonUIData['UI'] = 'false';
                    $nonUIData['Data'] = [$data];
                    $nonUIDataRequest = new Request();
                    $nonUIDataRequest->replace($nonUIData);
                    $nonUIDataRes = (array)$technology->validateAssets($nonUIDataRequest)['response'][0];
                    $data = array_merge($data,$nonUIDataRes);
                }
                if (!array_key_exists('ValidationError', $data) || (array_key_exists('ValidationError', $data) && !$data['ValidationError'])) {
                    $supplier = array_key_exists('Supplier', $data) ? Company::where('CompanyName', $data['Supplier'])->first() : null;
                    $supportPartner = array_key_exists('SupportPartner', $data) ? Company::where('CompanyName', $data['SupportPartner'])->first() : null;
                    $paymentPartner = array_key_exists('PaymentPartner', $data) ? Company::where('CompanyName', $data['PaymentPartner'])->first() : null;
                    $brandProductMaster = array_key_exists('BrandProductId', $data) ? BrandProductMaster::where('BrandProductId', $data['BrandProductId'])->first() : null;
                    $status = $brandProductMaster && array_key_exists('Status', $data) && $data['Status'] ? DB::table('LifeCycleStatus')->where(['TechTypesId' => $brandProductMaster->TechTypesId, 'LifeCycleStatusName' => $data['Status']])->first()->LifeCycleStatusId : null;
                    $data['LifeCycleStatusId'] = $status;
                    if (array_key_exists('CostCenter', $data)) {
                        $data['CostCenter'] = $data['CostCenter'];
                    }
                    if (!array_key_exists('AssignTo', $data)) {
                        $data['UserId'] = $userId;
                    } else {
                        $userIds = UserClientLink::where('ClientId', $clientId)->pluck('UserId')->toArray();
                        $users = User::selectRaw('FirstName, LastName, UserId')
                            ->whereRaw('concat(FirstName, " ", LastName) = ?', [$data['AssignTo']])
                            ->whereIn('UserId', $userIds)->get();

                        if (!$users->count()) {
                            $assignedName = explode(" ", $data['AssignTo'], 2);
                            $data['ItemAssignedId'] = ItemAssigned::firstOrCreate(['FirstName' => $assignedName[0], 'LastName' => count($assignedName) > 1 ? $assignedName[1] : null, 'ClientId' => $clientId])->ItemAssignedId;
                        } else {
                            $data['UserId'] = $users->first()->UserId;
                        }
                    }
                    if (!array_key_exists('LocationName', $data)) {
                        $data['AddressBookId'] = AddressBookModel::where('LocationTypeId', $locationId)->first()->AddressBookId;
                    } else {
                        $locationId = CompanyAddress::join(ADDRESSBOOK_ALIAS, 'ab.AddressBookId', '=', 'CompanyAddress.AddressBookId')
                            ->join('LocationType as lt', 'lt.LocationTypeId', '=', 'ab.LocationTypeId')
                            ->whereIn('UserId', $userIds)
                            ->where('ClientIdAddedBy', $clientId)
                            ->whereNull('ab.DeletedAt')
                            ->where('lt.LocationTypeName', $data['LocationName'])
                            ->first();
                        $data['AddressBookId'] = AddressBookModel::where('LocationTypeId', $locationId->LocationTypeId)->first()->AddressBookId;
                    }
                    if (!array_key_exists('DepartmentName', $data)) {
                        $data['DepartmentId'] = $deptLink->DepartmentId;
                    } else {
                        $department = ClientDeptLink::join('Department as d',
                        'd.DepartmentId', '=', 'ClientDeptLink.DepartmentId'
                        )->where('ClientDeptLink.ClientId', $clientId)
                        ->whereNull('ClientDeptLink.DeletedAt')
                        ->where('d.DepartmentName', $data['DepartmentName'])
                        ->first()->DepartmentId;
                        $data['DepartmentId'] = $department;
                    }
                    $data['SupplierId'] = $supplier ? $supplier->CompanyId : null;
                    $data['SupportPartnerId'] = $supportPartner ? $supportPartner->CompanyId : null;
                    $data['TechGroupId'] = $brandProductMaster ? $brandProductMaster->TechGroupId : null;
                    $data['TechTypesId'] = $brandProductMaster ? $brandProductMaster->TechTypesId : null;
                    $data['BrandId'] = $brandProductMaster ? $brandProductMaster->BrandId : null;
                    if (array_key_exists('BudgetCurrency', $data)) {
                        $data['BudgetCurrencyID'] = Currency::where('CurrencyCode', $data['BudgetCurrency'] ? $data['BudgetCurrency'] : 'USD')
                            ->first()->CurrencyId;
                    } else {
                        $data['BudgetCurrencyID'] = 1;
                    }

                    if (array_key_exists('ActualPaymentCurrency', $data)) {
                        $data['ActualPaymentCurrencyID'] = Currency::where('CurrencyCode', $data['ActualPaymentCurrency'] ? $data['ActualPaymentCurrency'] : 'USD')
                            ->first()->CurrencyId;
                    } else {
                        $data['ActualPaymentCurrencyID'] = 1;
                    }

                    if (array_key_exists('CostType', $data) && $data['CostType']) {
                        $data['CostTypeId'] = CostType::where('CostTypeName', $data['CostType'])->first()->CostTypeId;
                    }

                    if (array_key_exists('PaymentType', $data) && $data['PaymentType']) {
                        $data['PaymentTypeId'] = PaymentType::where('PaymentTypeName', $data['PaymentType'])->first()->PaymentTypeId;
                    }

                    if (array_key_exists('PaymentPeriod', $data) && $data['PaymentPeriod']) {
                        $data['PaymentPeriodId'] = PaymentPeriod::where('PaymentPeriodName', $data['PaymentPeriod'])->first()->PaymentPeriodId;
                    }

                    $data['PaymentPartnerId'] = $paymentPartner ? $paymentPartner->CompanyId : null;
                    $data['ClientId'] = $clientId;
                    $data['Type'] = 'Save';
                    $data['ItemTechDocLink'] = [];
                    $data['BulkImport'] = true;
                    if (!array_key_exists('UserId', $data)) {
                        $data['UserId'] = $userId;
                    }
                    if ($req->has('UI')){
                        $data['UI'] = false;
                    }
                    $req->replace($data);
                    /**
                     * Log request replace
                     */
                    Log::channel('bulk-upload-tech')->info('Each array element of bulk request', [
                        'Object' => $req->all(),
                        'Timestamp' => now('UTC')
                    ]);
                    try{
                        $asset = self::createItemTech($req);
                        if (array_key_exists('ItemTechId', $asset)) {
                            $data['ItemTechId'] = $asset['ItemTechId'];
                            $data['UploadMessage'] = __('message.upload_success');
                            if ($req->has('UI')) {
                                $uiRes['ItemTechId'] = $asset['ItemTechId'];
                                $uiRes['Success'] = 'true';
                                $uiRes['Reason'] = __('message.upload_success');
                            }
                        }
                    }
                    catch (\Exception $e) {
                        $data['UploadMessage'] = __('message.upload_failed');
                        if ($req->has('UI')) {
                            $uiRes['ItemTechId'] = '';
                            $uiRes['Success'] = 'false';
                            $uiRes['Reason'] = $e->getMessage();
                        }
                        Log::channel('bulk-upload-tech')->info($e->getMessage());
                    }
                } else {
                    $data['UploadMessage'] = __('message.upload_failed');
                    if ($req->has('UI')) {
                        $uiRes['ItemTechId'] = '';
                        $uiRes['Success'] = 'false';
                        $uiRes['Reason'] = $data['ValidationError'];
                    }
                }
                $req->has('UI')?
                array_push($res,$uiRes):
                array_push($res, $data);
            }
            return $res;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage(), (int)$e->getCode());
        }
    }
    public function validateAssets($request)
    {
        try {
            $user = $request->has('UI') ? User::find($request->UserId) : auth('api')->user();
            $clientId = $request->has('UI') ? $request->ClientId :$user->userClientLink->ClientId;
            $res = [];
            $asset_array = [];
            $macAddressArray = [];
            foreach ($request->Data as $data) {
                $err = [];
                $validationError = [];
                $requiredFields = [];
                $requiredWarnings = [];
                $validationWarning = [];
                $invalidErr = [];
                $invalidlengthErr=[];
                $inactiveErr = [];
                $deletedErr = [];
                $data = (object)$data;
                $dateFormat = DateFormat::find($user->DateFormatId);

                $brandId = DB::table('Brand')
                    ->where('BrandName', isset($data->Brand) ? $data->Brand : null)
                    ->value("BrandId");
                $data->Validation = "";
                if (!$brandId) {
                    array_push($requiredFields, 'Brand');
                }

                $product = BrandProductMaster::where(
                    [
                        'BrandId' => $brandId ?? null,
                        'ProductId' => isset($data->Product) ? $data->Product : null
                    ]
                )
                ->select('BrandProductId','TechTypesId')
                ->first();


                if (!$product) {
                    array_push($requiredFields, 'Product');
                }

                if (!isset($data->Supplier)) {
                    array_push($requiredWarnings, 'Supplier');
                } else {
                    $compId = Company::where('CompanyName', $data->Supplier)->value('CompanyId');
                    if (!$compId) {
                        array_push($invalidErr, 'Supplier');
                    } else {
                        $supplier = PartnerDetails::where(
                                        [
                                            'CompanyId' => $compId,
                                            'ClientId' => $clientId,
                                            'RoleId' => 3
                                        ]
                                    )->first();
                        if (!$supplier) {
                            array_push($invalidErr, 'Supplier');
                        } elseif ($supplier->Status == PartnerDetails::INACTIVE) {
                            array_push($inactiveErr, 'Supplier');
                        } elseif ($supplier->Status == PartnerDetails::DELETED) {
                            array_push($deletedErr, 'Supplier');
                        }
                    }
                }

                if (!isset($data->SupportPartner)) {
                    array_push($requiredWarnings, 'Support Partner');
                }
                if (isset($data->SupportPartner) && $data->SupportPartner) {
                    $compId = Company::where('CompanyName', $data->SupportPartner)->value('CompanyId');
                    if (!$compId) {
                        array_push($invalidErr, 'Support Partner');
                    } else {
                        $support = PartnerDetails::where(
                                    ['CompanyId' => $compId,
                                    'ClientId' => $clientId,
                                    'RoleId' => 4
                                    ]
                                )->first();
                        if (!$support) {
                            array_push($invalidErr, 'Support Partner');
                        } elseif ($support->Status == PartnerDetails::INACTIVE) {
                            array_push($inactiveErr, 'Support Partner');
                        } elseif ($support->Status == PartnerDetails::DELETED) {
                            array_push($deletedErr, 'Support Partner');
                        }
                    }
                }

                if (isset($data->ProductDesc) && $data->ProductDesc) {
                    $desc = BrandProductMaster::where('BrandProductId', $product ? $product->BrandProductId : null)
                        ->where('ProductDescription', $data->ProductDesc)->exists();

                    if (!$desc) {
                        array_push($requiredWarnings, 'Product Description');
                    }
                }

                if (property_exists($data, 'AssetId') && $data->AssetId) {
                    $assetsExist = DB::table('ItemTech')
                        ->where(['ClientId' => $clientId, 'AssetId' => $data->AssetId])
                        ->exists();

                    if (in_array($data->AssetId, $asset_array) || $assetsExist) {
                        array_push($validationError, __('message.already_exists', ['name' => 'Asset Id']));
                    }
                    array_push($asset_array, $data->AssetId);
                } elseif (!property_exists($data, 'AssetId') || property_exists($data, 'AssetId') && !$data->AssetId) {
                    $assetConfig = $user->userClientLink->userClient->AssetIdConfig;
                    if ($assetConfig != Client::COMPLETE) {
                        array_push($requiredFields, 'Asset Id');
                    }
                }
                if (isset($data->Status) && $data->Status) {
                    if ($product) {
                        $status_array = $this->lifeCycleStatusCheck($product->TechTypesId)->toArray();
                        if (!in_array($data->Status, $status_array)) {
                            array_push($invalidErr, 'Status');
                        }
                    } else {
                        array_push($requiredFields, 'Status');
                    }
                } else {
                    array_push($requiredFields, 'Status');
                }
                // Validation for Contract End Data if Cancellation Notice Period has some value
                if ((property_exists($data, 'TECHDYNA_12') && $data->TECHDYNA_12 != null ) && $data->TECHDYNA_11 == null)
                {
                    array_push($requiredFields, 'Contract End Date');
                }

                if (isset($data->BudgetPaymentValue) && $data->BudgetPaymentValue) {
                    if (!is_numeric($data->BudgetPaymentValue)) {
                        array_push($invalidErr, 'Budget payment value');
                    }
                }
                if (isset($data->LastActualPaymentValue) && $data->LastActualPaymentValue) {
                    if (!is_numeric($data->LastActualPaymentValue)) {
                        array_push($invalidErr, 'Actual payment value');
                    }
                }

                if (isset($data->BudgetCurrency) && $data->BudgetCurrency) {
                    //get currency list
                    $currencyCode = Currency::where('CurrencyCode', $data->BudgetCurrency)
                        ->count();
                    if (!$currencyCode) {
                        array_push($invalidErr, 'Budget currency format');
                    }
                } else {
                    array_push($validationWarning, __('message.is_missing', ['name' => 'Budget currency format']));
                }

                if (isset($data->ActualPaymentCurrency) && $data->ActualPaymentCurrency) {
                    $currencyCode = Currency::where('CurrencyCode', $data->ActualPaymentCurrency)
                        ->count();
                    if (!$currencyCode) {
                        array_push($invalidErr, 'Actual currency format');
                    }
                } else {
                    array_push($validationWarning, __('message.is_missing', ['name' => 'Actual currency format']));
                }

                //Cost center validation warning
                if (!isset($data->CostCenter) || (isset($data->CostCenter) && !$data->CostCenter)) {
                    array_push($requiredWarnings, 'Cost Center');
                }

                if (isset($data->LocationName) && $data->LocationName) {
                    $location =  new Location();
                    $params = 'location-wizards';
                    $alllocation = $location->getLocation((object)$request->all(), $params);
                    if ($this->getLocationData($alllocation, $data->LocationName) < 1) {
                        array_push($invalidErr, 'Location');
                    }
                } else {
                    array_push($requiredFields, 'Location');
                }
                if (isset($data->DepartmentName) && $data->DepartmentName) {
                    $clientDepts = ClientDeptLink::join('Department as d',
                            'd.DepartmentId', '=', 'ClientDeptLink.DepartmentId'
                        )->where('ClientDeptLink.ClientId', $clientId)
                        ->whereNull('ClientDeptLink.DeletedAt')
                        ->where('d.DepartmentName', $data->DepartmentName)
                        ->count();

                    if ($clientDepts < 1) {
                        array_push($invalidErr, 'Department');
                    }
                } else {
                    array_push($requiredFields, 'Department');
                }
                if (!isset($data->AssignTo) || (isset($data->AssignTo) && !$data->AssignTo)) {
                    array_push($requiredFields, 'Assign To');
                }
                if ($product) {
                    if ($product->TechTypesId == 1 || $product->TechTypesId == 2) {
                        if (!isset($data->Brand) && in_array("Brand", $data->mandatoryFields)) {
                            array_push($requiredFields,  'Brand');
                        } elseif (!isset($data->Product) && in_array("Product", $data->mandatoryFields)) {
                            array_push($requiredFields, 'Product');
                        } elseif (!isset($data->Status) && in_array("Status", $data->mandatoryFields)) {
                            array_push($requiredFields, 'Status');
                        }
                    } elseif ($product->TechTypesId == 3 || $product->TechTypesId == 4) {
                        if (!isset($data->Brand) && in_array("Brand", $data->mandatoryFields)) {
                            array_push($requiredFields, 'Brand');
                        } elseif (!isset($data->Product) && in_array("Product", $data->mandatoryFields)) {
                            array_push($requiredFields, 'Product');
                        } elseif (!isset($data->Status) && in_array("Status", $data->mandatoryFields)) {
                            array_push($requiredFields, 'Status');
                        } elseif (!isset($data->Location) && in_array("Location", $data->mandatoryFields)) {
                            array_push($requiredFields, 'Location');
                        } elseif (!isset($data->Department) && in_array("Department", $data->mandatoryFields)) {
                            array_push($requiredFields, 'Department');
                        }
                    }
                }

                $except = preg_grep('/^DYNA_/', array_keys((array)$data));
                foreach ($except as  $ex) {
                    if (array_key_exists($ex, (array)$data)) {
                        $array = explode('_', $ex);
                        $techAttribute = TechAttributes::find($array[1]);

                        if (empty($data->{$ex}) && $techAttribute->IsMandatory) {
                            array_push($requiredFields, $techAttribute->AttributeName);
                        }

                        if ($techAttribute->DataType == 'Decimal') {
                            $float_value = (float) $data->{$ex};
                            $is_string_float = (strval($float_value) == $data->{$ex});
                            if (!empty($data->{$ex}) && !$is_string_float && !$techAttribute->IsMandatory) {
                                array_push($validationWarning, $techAttribute->AttributeName . ' accept interger only');
                            } elseif (!empty($data->{$ex}) && !$is_string_float && $techAttribute->IsMandatory) {
                                array_push($validationError, $techAttribute->AttributeName . ' accept interger only');
                            }
                        } elseif ($techAttribute->DataType == 'DateTime') {
                            $format = validateDate($data->{$ex}, $dateFormat->Format);
                            if (!empty($data->{$ex}) && !$format) {
                                array_push($validationError, $techAttribute->AttributeName);
                            }
                        } elseif ($techAttribute->DataType == 'Numeric') {
                            $int_value = (int) $data->{$ex};
                            $is_string_int = (strval($int_value) == $data->{$ex});
                            if (!empty($data->{$ex}) && !$is_string_int) {
                                array_push($invalidErr, $techAttribute->AttributeName . ' format');
                            }
                        }

                        if ($brandId &&
                            $product &&
                            $techAttribute->AttributeName == 'Serial Number' ||
                            $techAttribute->AttributeName == TechAttributes::SERIAL_NO
                            ) {
                            $itemTech = ItemTech::where([
                                'ClientId' => $clientId,
                                'BrandId' => $brandId,
                                'BrandProductId' => $product->BrandProductId,
                            ])->pluck('ItemTechId')->toArray();
                            $serialNoValues = ItemTechAttributes::whereIn('ItemTechId', $itemTech)
                                ->where('AttributeId', $array[1]) // check only serial no/number
                                ->where('TechAttributeValue', '<>', null) // don't check against null values
                                ->where('TechAttributeValue', '<>', '')
                                ->pluck('TechAttributeValue')->toArray();
                            if (in_array($data->{$ex}, $serialNoValues)) {
                                array_push($validationError,
                                            __('message.already_exists',
                                            ['name' => $techAttribute->AttributeName])
                                        );
                            }
                        }

                        // Checking if mac address already exists or not
                        if ($techAttribute->AttributeName == MAC_ADDRESS) {
                            $itemTech = ItemTech::where([
                                'ClientId' => $clientId,
                            ])->pluck('ItemTechId')->toArray();
                            $isMacAddressExists = ItemTechAttributes::whereIn('ItemTechId', $itemTech)
                                ->where('AttributeId', $array[1])
                                ->where('TechAttributeValue', $data->{$ex})
                                ->exists();
                            if (in_array($data->{$ex}, $macAddressArray) || $isMacAddressExists) {
                                array_push($validationError,
                                            __('message.already_exists',
                                            ['name' => $techAttribute->AttributeName])
                                        );
                            }
                            if ($data->{$ex} != null) {
                                array_push($macAddressArray, $data->{$ex});
                            }
                        }
                    }
                }
                // Validation for Techdyna attributes
                $exceptCost = preg_grep('/^TECHDYNA_/', array_keys((array)$data));
                foreach ($exceptCost as  $ex) {
                    if (!empty($data->{$ex})) {
                        if (array_key_exists($ex, (array)$data)) {
                            $array = explode('_', $ex);
                            $costTypeAttribute = CostTypeAttribute::find($array[1]);
                            // DropDown Validation
                            if ($costTypeAttribute->DataType == 'DropDown')
                            {
                                $acceptedValuesRecord = DB::table('CostTypeAttributeLink')
                                ->where('CostTypeAttributeId', $costTypeAttribute->CostTypeAttributeId)
                                ->where('Status', 'Active')
                                ->distinct()
                                ->first('ValueList');
                                $acceptedValues = array_map('trim', explode('|', $acceptedValuesRecord->ValueList));
                                if (!in_array($data->{$ex}, $acceptedValues)) {
                                    array_push($invalidErr, $costTypeAttribute->CostTypeAttributeName);
                                }
                            }
                            // Decimal Validation
                            if ($costTypeAttribute->DataType == 'Decimal') {
                                $float_value = (float) $data->{$ex};
                                $is_string_float = (strval($float_value) == $data->{$ex});
                                if (!empty($data->{$ex}) && !$is_string_float) {
                                    array_push($invalidErr, $costTypeAttribute->CostTypeAttributeName . ' format');
                                }
                            }
                            // Numeric Validation
                            if ($costTypeAttribute->DataType == 'Numeric') {
                                $int_value = (int) $data->{$ex};
                                $is_string_int = (strval($int_value) == $data->{$ex});
                                if (!empty($data->{$ex}) && !$is_string_int) {
                                    array_push($invalidErr, $costTypeAttribute->CostTypeAttributeName . ' format');
                                }
                            }
                            // Varchar Validation
                            if ($costTypeAttribute->DataType == 'Varchar') {
                                $maxLength =  $costTypeAttribute->max_length;
                                if (!is_string($data->{$ex}) || empty(trim($data->{$ex}))) {
                                    array_push($invalidErr, $costTypeAttribute->CostTypeAttributeName . ' format');
                                } elseif (strlen($data->{$ex}) > $maxLength) {
                                    array_push($invalidlengthErr, __('message.length_should_not_be_more_then', [
                                        'name' => $costTypeAttribute->CostTypeAttributeName,
                                        'value' => $maxLength
                                    ]));
                                }
                            }
                            // DateTime Validation
                            if ($costTypeAttribute->DataType == 'DateTime') {
                                $formatDyna = validateDate($data->{$ex}, $dateFormat->Format);
                                if (!empty($data->{$ex}) && !$formatDyna) {
                                    array_push($invalidErr, $costTypeAttribute->CostTypeAttributeName.' format');
                                }
                            }
                        }
                    }
                }
                if (isset($data->WarrantyEndDt) && $data->WarrantyEndDt) {
                    $format = validateDate($data->WarrantyEndDt, $dateFormat->Format);
                    if (!empty($data->WarrantyEndDt) && !$format) {
                        array_push($invalidErr, 'Warranty end date format');
                    }
                }
                if (isset($data->PurchaseDt) && $data->PurchaseDt) {
                    $format = validateDate($data->PurchaseDt, $dateFormat->Format);
                    if (!empty($data->PurchaseDt) && !$format) {
                        array_push($invalidErr, 'Purchase date format');
                    }
                }
                if (isset($data->RenewalDate) && $data->RenewalDate) {
                    $format = validateDate($data->RenewalDate, $dateFormat->Format);
                    if (!empty($data->RenewalDate) && !$format) {
                        array_push($invalidErr, 'Renewal date format');
                    }
                }
                if (isset($data->FirstPaymentDate) && $data->FirstPaymentDate) {
                    $format = validateDate($data->FirstPaymentDate, $dateFormat->Format);
                    if (!empty($data->FirstPaymentDate) && !$format) {
                        array_push($invalidErr, 'First Payment date format');
                    }
                }
                if (isset($data->LastPaymentDate) && $data->LastPaymentDate) {
                    $format = validateDate($data->LastPaymentDate, $dateFormat->Format);
                    if (!empty($data->LastPaymentDate) && !$format) {
                        array_push($invalidErr, 'Last Payment date format');
                    }
                }

                /**
                 * add validation warning on renewal date, first payment date and last payment date
                 */
                if (!isset($data->RenewalDate) || (isset($data->RenewalDate) && !$data->RenewalDate)) {
                    array_push($requiredWarnings, 'Renewal date');
                }
                if (!isset($data->FirstPaymentDate) || (isset($data->FirstPaymentDate) && !$data->FirstPaymentDate)) {
                    array_push($requiredWarnings, 'First Payment date');
                }
                if (
                    (isset($data->CostType) && $data->CostType) &&
                    (!isset($data->LastPaymentDate) ||
                    (isset($data->LastPaymentDate) && !$data->LastPaymentDate))
                ) {
                    array_push($requiredWarnings, 'Last Payment date');
                }

                if (!isset($data->CostType) || (isset($data->CostType) && !$data->CostType)) {
                    array_push($requiredWarnings, 'Cost type');
                } else {
                    $costtype = CostTypeView::where('TechTypesId', $product->TechTypesId)
                                        ->pluck('CostTypeId', 'CostTypeName')->toArray();
                    if (!in_array($data->CostType, array_keys($costtype))) {
                        array_push($invalidErr, 'Cost type');
                    }
                }

                if (!isset($data->PaymentType) || (isset($data->PaymentType) && !$data->PaymentType)) {
                    array_push($requiredWarnings, 'Payment type');
                } else {
                    $paymentTypes = fetchPaymentTypeAccCostType(
                                $product->TechTypesId,
                                isset($costtype) &&
                                array_key_exists($data->CostType, $costtype) ?
                                $costtype[$data->CostType] : null
                            );
                    if (!in_array($data->PaymentType, array_keys($paymentTypes))) {
                        array_push($invalidErr, 'Payment type');
                    }
                }

                if (!isset($data->PaymentPeriod) || (isset($data->PaymentPeriod) && !$data->PaymentPeriod)) {
                    array_push($requiredWarnings, 'Payment period');
                } else {
                    $paymentPeriods = fetchPaymentPeriodAccCostTypePaymentType(
                                            $product->TechTypesId,
                                            isset($costtype) &&
                                            array_key_exists($data->CostType, $costtype) ?
                                            $costtype[$data->CostType] : null,
                                            isset($paymentTypes) &&
                                            array_key_exists($data->PaymentType, $paymentTypes) ?
                                            $paymentTypes[$data->PaymentType] : null
                                        );
                    if (!in_array($data->PaymentPeriod, $paymentPeriods)) {
                        array_push($invalidErr, 'Payment period');
                    }
                }

                // validation for costcenter
                if (isset($data->CostCenter) && strlen($data->CostCenter) > 50)
                {
                    array_push($invalidlengthErr,
                                __('message.length_should_not_be_more_then',
                                    ['name' => 'Cost Center','value'=>'50'])
                            );
                }
                //validation for Contract Start Date should not be greater than Contract End Date
                if (isset($data->TECHDYNA_10) && isset($data->TECHDYNA_11)) {
                    $contractDateValidation = validateContractDate(
                                                $data->TECHDYNA_10,
                                                $data->TECHDYNA_11,
                                                $dateFormat->Format
                                            );
                    if ($contractDateValidation !== null) {
                        array_push($validationError, $contractDateValidation);
                    }
                }
                if ($request->Upload) {
                    !count($err) ? array_push($res, $data) : "";
                    $data->Upload = __('message.upload_prepared');
                    $data->Validation = "";
                    $data->BrandProductId = !count($err) ? $product->BrandProductId : "";
                } else {
                    array_push($res, $data);
                    if (count($requiredFields)) {
                        array_push($validationError, __('message.combined_required_field_validation', ['name' => implode(', ', $requiredFields)]));
                    }
                    if (count($invalidErr)) {
                        array_push($validationError, __('message.is_invalid', ['name' => implode(', ', $invalidErr)]));
                    }
                    if (count($inactiveErr)) {
                        array_push($validationError, __('message.is_inactive', ['name' => implode(', ', $inactiveErr)]));
                    }
                    if (count($deletedErr)) {
                        array_push($validationError, __('message.is_deleted', ['name' => implode(', ', $deletedErr)]));
                    }
                    if (count($requiredWarnings)) {
                        array_push($validationWarning, __('message.warnings_field_validation', ['name' => implode(', ', $requiredWarnings)]));
                    }
                    if (count($invalidlengthErr))
                    {
                        array_push($validationError, implode(', ', $invalidlengthErr));
                    }
                    $data->ValidationError = implode(', ', $validationError);
                    $data->ValidationWarning = implode(', ', $validationWarning);
                }
            }

            return [
                    'response' => $res,
                    'upload' => (empty($data->Validation) &&
                                empty($data->ValidationError) &&
                                empty($data->ValidationWarning) ?
                                true :
                                false
                            )
                    ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    private function lifeCycleStatusCheck($techTypeId)
    {
        try {
            return  \DB::table('LifeCycleStatus')->where('TechTypesId', $techTypeId)->get()->pluck('LifeCycleStatusName');
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }
    private function getTeamMember($teammemberName)
    {
        $userId = auth('api')->user()->UserId;
        $company = auth('api')->user()->userClientLink;
        $userIds = [];
        if ($company->CompanyId) {
            $userIds = UserClientLinkModel::where("CompanyId", $company->CompanyId)->distinct()->pluck('UserId')->toArray();
            array_push($userIds, $userId);
        }

        return User::selectRaw('FirstName, LastName, EmployeeId')
            ->whereRaw('concat(FirstName, " ", LastName) like ? or where EmployeeId = ?', ["%{$teammemberName}%", $teammemberName])
            ->whereIn('UserId', $userIds)
            ->where('UserStatus',  'Active')
            ->get()->count();
    }

    private function getLocationData($locationIds, $locationName)
    {
        try {
            return LocationModel::where('LocationTypeName', '=', $locationName)
                ->whereIn('LocationTypeId', $locationIds)->get()->count();
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * create add components template
     */
    public static function createComponentsTemplate($request)
    {
        try {
            $res = [];
            foreach ($request->Data as $data) {
                $data = (object)$data;
                $productInfo = BrandProductMasterView::where('BrandProductId', $data->BrandProductId)->first();
                $attr = [];
                $data->TechGroup = $productInfo->GroupName;
                $data->TechType = $productInfo->TechType;
                $data->Brand = $productInfo->BrandName;
                $data->Product = $productInfo->ProductId;
                $supplierId = ItemTech::find($data->ItemTechId)->SupplierId;
                $data->Supplier = $supplierId ? Company::find($supplierId)->CompanyName : null;

                $data->AssetId = ItemTech::find($data->ItemTechId)->AssetId;
                $serialNum = DB::table('v_ItemTechAttributes')->where('ItemTechId', $data->ItemTechId)
                    ->where('AttributeName', 'Serial Number')->first();

                $data->{$serialNum ? $serialNum->AttributeName : 'Serial Number'} = $serialNum ? $serialNum->TechAttributeValue : '';

                $data->Attributes = $attr;
                array_push($res, $data);
            }
            return $res;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * upload asset component data
     */
    public static function associateComponentsWithAssets($request)
    {
        try {
            $res = [];
            foreach ($request->Data as $data) {
                $data = (object)$data;
                $parents = explode(';', $data->ParentId);
                $clientId = auth('api')->user()->userClientLink->ClientId;
                $itemTech = ItemTech::where(['BrandProductId' => $data->BrandProductId, 'ClientId' => $clientId, 'AssetId' => $data->AssetId])->first()->ItemTechId;
                $parentItemTech = ItemTech::where('ClientId', $clientId)->whereIn('AssetId', $parents)->pluck('ItemTechId')->toArray();
                $parentChildLink = [];
                if ((property_exists($data, 'ValidationError') && $data->ValidationError)) {
                    $data->UploadMessage = __('message.upload_failed');
                } else {
                    foreach ($parentItemTech as $parentId) {
                        $arr = [];
                        $arr['ItemTechParentId'] = $parentId;
                        $arr['ItemTechChildId'] = $itemTech;
                        $arr['ClientId'] = $clientId;
                        array_push($parentChildLink, $arr);
                    }
                    if (isset($data->ParentId)) {
                        $data->UploadMessage = __('message.upload_success');
                    }
                }
                array_push($res, $data);
                DB::table('ItemTechHierarchy')->insert($parentChildLink);
            }
            return $res;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * export technology data
     */
    public static function exportData($request)
    {
        try {
            broadcast(new ExportFiles(TECHNOLOGY, (object)$request->all(), auth('api')->user()));
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * export technology detail data
     */
    public static function exportDetailData($request)
    {
        try {
            broadcast(new ExportFiles(TECHNOLOGY_DETAILS, (object)$request->all(), auth('api')->user()));
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * export technology partner data
     */
    public static function exportPartnerData($request)
    {
        try {
            broadcast(new ExportFiles(TECHNOLOGY_PARTNER, (object)$request->all(), auth('api')->user()));
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * export techonology location data
     */
    public static function exportLocationData($request)
    {
        try {
            broadcast(new ExportFiles(TECHNOLOGY_LOCATION, (object)$request->all(), auth('api')->user()));
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * export techonology parent data
     */
    public static function exportParentData($request)
    {
        try {
            broadcast(new ExportFiles(TECHNOLOGY_PARENT, (object)$request->all(), auth('api')->user()));
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * export techonology component data
     */
    public static function exportComponentData($request)
    {
        try {
            broadcast(new ExportFiles(TECHNOLOGY_COMPONENT, (object)$request->all(), auth('api')->user()));
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     *  This used to get shared assets by end user
     *
     * @param $request
     * @return void
     */
    public function sharedAssets($request)
    {
        try {
            $company = auth('api')->user()->userClientLink;
            return ($request->Partner)
                ? $this->partnerLandingPageQuery($request)
                : $this->sharedAssetsLandingPageQuery($company, $request);
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * This used to get shared technology by partner
     *
     * @param $company
     * @param $request
     * @return mixed
     */
    private function sharedAssetsLandingPageQuery($company, $request)
    {
        try {
            $assetOrder = isset($request->assetAsc) && $request->assetAsc == 'desc' ? 'DESC' : 'ASC';
            $contractOrder = isset($request->contractAsc) && $request->contractAsc == 'desc' ? 'DESC' : 'ASC';

            return Contract::join('Company as c', 'c.CompanyId', '=', 'Contract.CompanyIdFrom')
                ->join(COMPANYADDRESS_ALIAS, 'ca.CompanyId', '=', 'c.CompanyId')
                ->join(ADDRESSBOOK_ALIAS, 'ab.AddressBookId', '=', 'ca.AddressBookId')
                ->selectRaw('Contract.CompanyIdFrom, c.CompanyName,
                (select count(ContractId) from Contract as c where c.CompanyIdFrom = Contract.CompanyIdFrom
                and ContractStatusId in (?,?,?) and c.CompanyIdTo = ? and c.ClientIdTo = ?) as ContractCount,
                ab.Country, ab.State, ab.City,Contract.CompanyIdTo as CurrentUserCompany,
                Contract.CompanyIdFrom as PartnerUserCompany,Contract.ClientIdTo,Contract.ClientIdFrom,
                (select count(distinct ItemTechId) from ContractItemTech
                join Contract as c on c.ContractId = ContractItemTech.ContractId
                where c.CompanyIdFrom = Contract.CompanyIdFrom
                and c.CompanyIdTo = ? and c.ClientIdTo = ? and ContractItemTechStatus <> ?) as SharedAssetCount', [Contract::ACCEPTED, Contract::ACTIVE, Contract::CANCEL_REQUEST, $company->CompanyId, $this->client, $company->CompanyId, $this->client, ItemTech::DELETED])
                ->when($request->SearchInput, fn ($q) => $q->where('c.CompanyName', 'like', "{$request->SearchInput}%"))
                ->where('Contract.CompanyIdTo', $company->CompanyId)
                ->where('Contract.ClientIdTo', $this->client)
                ->where('ab.LocationReference', '*Main Office')
                ->whereRaw('ca.ClientIdAddedBy = Contract.ClientIdFrom')
                ->whereIn('Contract.ContractStatusId', [Contract::ACCEPTED, Contract::ACTIVE, Contract::CANCEL_REQUEST])
                ->groupByRaw('1,2,4,5,6,7,8,9,10,11')
                ->when($request->contractAsc, fn ($q) => $q->orderBy('ContractCount', $contractOrder))
                ->when($request->assetAsc, fn ($q) => $q->orderBy('SharedAssetCount', $assetOrder))
                //->orderBy('ContractCount', $contractOrder)
                //->orderBy('SharedAssetCount', $contractOrder)

                ->paginate($request->PerPage ? $request->PerPage : Contract::PAGE, ['*'], 'Page');
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * This used to get partner landing page record.
     *
     * @param $company
     * @param $request
     * @return LengthAwarePaginator
     */
    private function partnerLandingPageQuery($request)
    {
        try {

            $this->setFilters($request);
            return $this->queryExecute($request);
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    private function queryExecute($request)
    {
        try {
            return Company::leftJoin(COMPANYADDRESS_ALIAS, 'ca.CompanyId', '=', 'Company.CompanyId')
                ->join(ADDRESSBOOK_ALIAS, 'ca.AddressBookId', '=', 'ab.AddressBookId')
                ->leftJoin('Contract as c', 'Company.CompanyId', '=', 'c.CompanyIdFrom')
                ->join('CompanyClientLink as ccl', 'Company.CompanyId', '=', 'ccl.CompanyId')
                ->join('Client as cl', 'ccl.ClientId', '=', 'cl.ClientId')
                ->selectRaw('Company.CompanyId as CompanyIdFrom, c.ClientIdFrom, Company.CompanyName as CompanyName,
                (SELECT COUNT(distinct it.ItemTechId) FROM ItemTech it WHERE (it.ClientId = ccl.ClientId) and it.ItemTechStatus <> ?
            and (it.BrandId in (select BrandId from CompanyBrand where CompanyId = ' . $this->companyId . '))) AS TotalAssetCount,
            (SELECT COUNT(distinct cit.ItemTechId) FROM ContractItemTech cit join Contract on Contract.ContractId = cit.ContractId
            WHERE (Contract.CompanyIdFrom = Company.CompanyId and Contract.CompanyIdTo = ' . $this->companyId . '
            and cit.ContractItemTechStatus <> ? and Contract.ContractStatusId in (?,?,?) and Contract.ClientIdTo = ' . $this->client . ')) AS SharedAssetCount,
            ab.Country AS Country, ab.State AS State, ab.City AS City,ab.LocationReference AS LocationReference,
            (select count(ContractId) from Contract where CompanyIdFrom =  c.CompanyIdFrom
            and Contract.ContractStatusId in (?,?,?) and Contract.ClientIdTo = ' . $this->client . ') AS ContractCount', [ItemTech::DELETED, ItemTech::DELETED, Contract::ACCEPTED, Contract::ACTIVE, Contract::CANCEL_REQUEST, Contract::ACCEPTED, Contract::ACTIVE, Contract::CANCEL_REQUEST])
                // filters added.

                ->when(sizeof($this->filters) > 0  && $this->filters['Status'], fn ($q) => $q->join('ItemTech', 'cl.ClientId', '=', 'ItemTech.ClientId')
                    ->join('LifeCycleStatus', 'ItemTech.LifeCycleStatusId', '=', 'LifeCycleStatus.LifeCycleStatusId')
                    ->whereIn('LifeCycleStatusName', $this->filters['Status']))
                ->when(sizeof($this->filters) > 0  &&  $this->filters['TechType'], fn ($q) => $q->join('ItemTech', 'cl.ClientId', '=', 'ItemTech.ClientId')
                    ->join('TechTypes', 'ItemTech.TechTypesId', '=', 'TechTypes.TechTypesId')
                    ->whereIn('TechType', $this->filters['TechType']))
                ->when(sizeof($this->filters) > 0  &&  $this->filters['Brand'], fn ($q) => $q->join('CompanyBrand', 'Company.CompanyId', '=', 'CompanyBrand.CompanyId')
                    ->join('Brand', 'Brand.BrandId', '=', 'CompanyBrand.BrandId')
                    ->whereIn('BrandName', $this->filters['Brand']))
                ->when(isset($request->GroupName), fn ($q) =>  $q->join('ItemTech', 'cl.ClientId', '=', 'ItemTech.ClientId')
                    ->join('TechGroup', 'TechGroup.TechGroupId', '=', 'ItemTech.TechGroupId')
                    ->where('GroupName', $request->GroupName))
                // end filter
                ->where('ab.LocationReference', "*Main Office")
                ->where('cl.RoleId', ClientRole::ENDUSER)
                ->where('Company.CompanyName', 'like', '%' . $request->SearchInput . '%')
                ->where('ab.Country', 'like', '%' . $request->Country . '%')
                ->where('ab.State', 'like', '%' . $request->State . '%')
                ->where('ab.City', 'like', '%' . $request->City . '%')
                ->groupByRaw('Company.CompanyId, c.ClientIdFrom,TotalAssetCount , SharedAssetCount,
            ab.Country , ab.State, ab.City, ab.LocationReference')
                ->havingRaw('(TotalAssetCount > 0 OR ContractCount > 0)')
                ->when($request->assetAsc, fn ($q) => $q->orderBy('TotalAssetCount', $request->assetAsc))
                ->when($request->contractAsc, fn ($q) => $q->orderBy('ContractCount', $request->contractAsc))
                ->paginate($request->PerPage, ['*'], 'Page');
        } catch (\Exception $e) {
            throw new Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * get all shared assets data and use this to filter data
     * according to search or pass parameters to change data
     * according to different screens
     */
    private function sharedAssetsQuery($company, $request, $type)
    {
        try {
            // filter setup for query.
            $this->setFilters($request);
            $input = $request->SearchInput;
            $brands = CompanyBrand::where('CompanyId', $this->companyId)->pluck('BrandId')->toArray();
            return Contract::join('Company', 'Contract.CompanyIdFrom', '=', 'Company.CompanyId')
                ->when(
                    $type == 'sharedAssets',
                    fn ($q) => $q->join('CompanyAddress', 'CompanyAddress.CompanyId', '=', 'Company.CompanyId')
                        ->join('AddressBook', 'AddressBook.AddressBookId', '=', 'CompanyAddress.AddressBookId')
                )->join('ContractItemTech', 'Contract.ContractId', '=', 'ContractItemTech.ContractId')
                ->join('ItemTech as it', 'it.ItemTechId', '=', 'ContractItemTech.ItemTechId')
                ->when(
                    $type == 'filterCityStateCountry',
                    fn ($q) => $q->join('AddressBook', 'AddressBook.AddressBookId', '=', 'it.AddressBookId')
                )
                ->join('TechTypes as tt', 'it.TechTypesId', '=', 'tt.TechTypesId')
                ->leftjoin(ITEMTECHATTRIBUTES_ALIAS, 'it.ItemTechId', '=', 'ita.ItemTechId')
                ->join('TechCostItemTechLink as tcit', 'tcit.ItemTechId', '=', 'it.ItemTechId')
                ->join('TechCost as tc', 'tc.TechCostId', '=', 'tcit.TechCostId')
                ->join(LIFECYCLESTATUS_ALIAS, 'lcs.LifeCycleStatusId', '=', 'it.LifeCycleStatusId')
                ->join(BRAND_PRODUCT_MASTER_ALIAS, 'bpm.BrandProductId', '=', 'it.BrandProductId')
                ->join('Brand as b', 'b.BrandId', '=', 'bpm.BrandId')
                ->where('Contract.CompanyIdTo', $company->CompanyId)
                ->where('Contract.ClientIdTo', $company->ClientId)
                ->whereIn('Contract.ContractStatusId', [Contract::ACCEPTED, CONTRACT::ACTIVE, CONTRACT::CANCEL_REQUEST])
                ->whereIn('it.BrandId', $brands)
                ->where('ContractItemTech.ContractItemTechStatus', '<>', ItemTech::DELETED)
                ->when($type == 'sharedAssets', fn ($q) => $q->where([
                    'CompanyIdFrom' => $request->CompanyIdFrom,
                    'ClientIdFrom' => $request->ClientIdFrom
                ])->whereColumn('AddressBook.AddressBookId', '=', 'it.AddressBookId'))
                ->when(
                    $type == 'productLocation',
                    fn ($q) => $q->join('AddressBook', 'AddressBook.AddressBookId', '=', 'it.AddressBookId')
                        ->when($request->Country && !$request->has('State') && !$request->has('City'), fn ($q) => $q->where('AddressBook.Country', 'like', "%{$request->Country}%"))
                        ->when($request->has('State') && $request->State && !$request->has('City'), fn ($q) => $q->where('AddressBook.Country', 'like', "%{$request->Country}%")->where('AddressBook.State', 'like', "%{$request->State}%"))
                        ->when($request->has('State') && !$request->State && !$request->has('City'), fn ($q) => $q->where('AddressBook.Country', 'like', "%{$request->Country}%")->whereNull('AddressBook.State'))
                        ->when($request->has('City') && $request->City, fn ($q) => $q->where('AddressBook.Country', 'like', "%{$request->Country}%")->where('AddressBook.State', $request->State)->where('AddressBook.City', 'like', "%{$request->City}%"))
                        ->when($request->has('City') && !$request->City, fn ($q) => $q->where('AddressBook.Country', 'like', "%{$request->Country}%")->where('AddressBook.State', $request->State)->whereNull('AddressBook.City'))
                )->where(
                    fn ($q) => $q->where('it.AssetId', 'like', "%{$input}%")
                        ->OrWhere('b.BrandName', 'like', "%{$input}%")
                        ->OrWhere('bpm.ProductId', 'like', "%{$input}%")
                        ->OrWhere('ita.TechAttributeValue', 'like', "%{$input}%")
                )
                ->when(
                    $type == 'techGroup',
                    fn ($q) => $q->join('TechGroup as tg', 'tg.TechGroupId', '=', 'it.TechGroupId')
                        ->join('AddressBook', 'AddressBook.AddressBookId', '=', 'it.AddressBookId')
                        ->when(count($request->TechGroups), fn ($q) => $q->whereIn('tg.GroupName', $request->TechGroups))
                        ->when($request->ProductId, fn ($q) => $q->where('bpm.ProductId', $request->ProductId))
                    // ->where(['AddressBook.LocationReference' => '*Main Office'])
                )
                ->when($request->CompanyId, fn ($q) => $q->where('CompanyIdFrom', $request->CompanyId))
                ->when($request->Country, fn ($q) => $q->where('AddressBook.Country', $request->Country))
                ->when($request->State, fn ($q) => $q->where(['AddressBook.Country' => $request->Country, 'AddressBook.State' => $request->State]))
                ->when($request->City, fn ($q) => $q->where(['AddressBook.Country' => $request->Country, 'AddressBook.State' => $request->State, 'AddressBook.City' => $request->City]))
                ->when($this->filters['Status'], fn ($q) => $q->whereIn('lcs.LifeCycleStatusName', $this->filters['Status']))
                ->when($this->filters['Brand'], fn ($q) => $q->whereIn('b.BrandName', $this->filters['Brand']))
                ->when($this->filters['TechType'], fn ($q) => $q->whereIn('tt.TechType', $this->filters['TechType']))
                ->selectRaw('Company.CompanyId, Contract.CompanyIdFrom, Company.CompanyName,
                    Contract.CompanyIdTo, Contract.ClientIdTo, Contract.ClientIdFrom,
                    it.ItemTechId, it.BrandProductId, it.BrandId, it.TechTypesId,
                    bpm.ProductId, bpm.EndOfLife as EndOfLife, it.AssetId,
                    lcs.LifeCycleStatusName as AssetStatus, b.BrandName,
                    AddressBook.LocationReference as Location, tc.RenewalDate');
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
    /**
     * This function used to get business assets listing.
     *
     * @param $request
     * @return void
     */
    private function businessSharedAssets($request)
    {
        try {
            $company = auth('api')->user()->userClientLink;

            return $this->sharedAssetsQuery($company, $request, 'sharedAssets')
                ->groupByRaw('1,2,3,4,5,6,7,8,9,10,11,12,13,14,15,16,17')
                ->paginate($request->PerPage ? $request->PerPage : Contract::PAGE, ['*'], 'Page');
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * filter asset list according to asset location country, state, city, addressline2
     */
    private function filterAssetsListByTechGroup($request)
    {
        try {
            return $this->sharedAssetsQuery($this->userClientLink, $request, 'techGroup')
                ->groupByRaw('1,2,3,4,5,6,7,8,9,10,11,12,13,14,15,16,17')
                ->paginate($request->PerPage ? $request->PerPage : Contract::PAGE, ['*'], 'Page');
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * get asset location data by country
     */
    public function assetLocationData($request)
    {
        try {
            $userClientLink = auth('api')->user()->userClientLink;
            $companyId = $userClientLink->CompanyId;
            $clientId = $userClientLink->ClientId;
            if (!$request->ProductLocation) {
                return Contract::join('ContractItemTech as cit', 'cit.ContractId', '=', 'Contract.ContractId')
                    ->join('ItemTech as it', 'it.ItemTechId', '=', 'cit.ItemTechId')
                    ->join('LifeCycleStatus as ls', 'ls.LifeCycleStatusId', '=', 'it.LifeCycleStatusId')
                    ->join(ADDRESSBOOK_ALIAS, 'ab.AddressBookId', '=', 'it.AddressBookId')
                    ->join('TechTypes as tt', 'tt.TechTypesId', '=', 'it.TechTypesId')
                    ->join(BRAND_PRODUCT_MASTER_ALIAS, 'bpm.BrandProductId', '=', 'it.BrandProductId')
                    ->join('Brand as b', 'b.BrandId', '=', 'bpm.BrandId')
                    ->when(!$request->Country, fn ($q) => $q->selectRaw('ab.Country, count(distinct it.ItemTechId) SharedAssetId'))
                    ->when(count($request->Filter['Country']), fn ($q) => $q->whereIn('ab.Country', $request->Filter['Country']))
                    ->when(count($request->Filter['State']), fn ($q) => $q->where(fn ($q) => $q->whereIn('ab.Country', $request->Filter['Country'])->orWhere('ab.Country', $request->Country))
                        ->when(count($request->Filter['State']) == 1 && in_array(null, $request->Filter['State']), fn ($q) => $q->whereNull('ab.State'))
                        ->when(count($request->Filter['State']) > 1 && in_array(null, $request->Filter['State']), fn ($q) => $q->where(fn ($q) => $q->whereNull('ab.State')->whereIn('ab.State', array_filter($request->Filter['State'], fn ($e) => $e != null), 'or')))
                        ->when(count($request->Filter['State']) >= 1 && !in_array(null, $request->Filter['State']), fn ($q) => $q->whereIn('ab.State', $request->Filter['State'])))
                    ->when(count($request->Filter['City']), fn ($q) => $q->where(fn ($q) => $q->where(fn ($q) => $q->whereIn('ab.Country', $request->Filter['Country'])->orWhere('ab.Country', $request->Country))->where(fn ($q) => $q->whereIn('ab.State', $request->Filter['State'])->orWhere('ab.State', $request->State)))
                        ->when(count($request->Filter['City']) == 1 && in_array(null, $request->Filter['City']), fn ($q) => $q->whereNull('ab.City')))
                    ->when(count($request->Filter['City']) > 1 && in_array(null, $request->Filter['City']), fn ($q) => $q->where(fn ($q) => $q->whereNull('ab.City')->whereIn('ab.City', array_filter($request->Filter['City'], fn ($e) => $e != null), 'or')))
                    ->when(count($request->Filter['City']) >= 1 && !in_array(null, $request->Filter['City']), fn ($q) => $q->whereIn('ab.City', $request->Filter['City']))
                    ->where(['Contract.ContractStatusId' => 8, 'Contract.ClientIdTo' => $clientId, 'Contract.CompanyIdTo' => $companyId])
                    ->when($request->has('Brand') && count($request->Brand), fn ($q) => $q->whereIn('b.BrandName', $request->Brand))
                    ->when($request->has('Status') && count($request->Status), fn ($q) => $q->whereIn('ls.LifeCycleStatusName', $request->Status))
                    ->when($request->has('TechType') && count($request->TechType), fn ($q) => $q->whereIn('tt.TechType', $request->TechType))
                    ->when(($request->Country || ($request->Country && $request->Filter['State'])) && !$request->has('State') && !$request->has('City'), fn ($q) => $q->selectRaw('ab.State, count(distinct it.ItemTechId) SharedAssetId')->where('ab.Country', $request->Country))
                    ->when($request->Country && ($request->has('State') && !$request->State || ($request->has('State') && !$request->State && $request->Filter['City'])) && !$request->has('City'), fn ($q) => $q->selectRaw('ab.City, count(distinct it.ItemTechId) SharedAssetId')->whereNull('ab.State')->where('ab.Country', $request->Country))
                    ->when($request->Country && ($request->State || ($request->State && $request->Filter['City'])) && !$request->has('City'), fn ($q) => $q->selectRaw('ab.City, count(distinct it.ItemTechId) SharedAssetId')->where('ab.State', $request->State)->where('ab.Country', $request->Country))
                    ->when($request->Country && $request->State && $request->has('City') && !$request->City, fn ($q) => $q->selectRaw('ab.StreetAddress2, count(distinct it.ItemTechId) SharedAssetId')->where('ab.State', $request->State)->whereNull('ab.City')->where('ab.Country', $request->Country))
                    ->when($request->Country && $request->State && $request->has('City') && $request->City, fn ($q) => $q->selectRaw('ab.StreetAddress2, count(distinct it.ItemTechId) SharedAssetId')->where('ab.State', $request->State)->where('ab.City', $request->City)->where('ab.Country', $request->Country))
                    ->when($request->Country && $request->has('State') && !$request->State && $request->City, fn ($q) => $q->selectRaw('ab.StreetAddress2, count(distinct it.ItemTechId) SharedAssetId')->whereNull('ab.State')->where('ab.City', $request->City)->where('ab.Country', $request->Country))
                    ->when($request->Country && $request->has('State') && !$request->State && $request->has('City') && !$request->City, fn ($q) => $q->selectRaw('ab.StreetAddress2, count(distinct it.ItemTechId) SharedAssetId')->whereNull('ab.State')->whereNull('ab.City')->where('ab.Country', $request->Country))
                    ->groupByRaw('1')->get();
            } else {
                $brands = CompanyBrand::where('CompanyId', $this->companyId)->pluck('BrandId')->toArray();
                return ItemTech::join('LifeCycleStatus as ls', 'ls.LifeCycleStatusId', '=', 'ItemTech.LifeCycleStatusId')
                    ->join(ADDRESSBOOK_ALIAS, 'ab.AddressBookId', '=', 'ItemTech.AddressBookId')
                    ->join('TechTypes as tt', 'tt.TechTypesId', '=', 'ItemTech.TechTypesId')
                    ->join(BRAND_PRODUCT_MASTER_ALIAS, 'bpm.BrandProductId', '=', 'ItemTech.BrandProductId')
                    ->join('Brand as b', 'b.BrandId', '=', 'bpm.BrandId')
                    ->whereIn('ItemTech.BrandId', $brands)
                    ->when(!$request->Country, fn ($q) => $q->selectRaw('ab.Country, count(distinct ItemTech.ItemTechId) TotalAssetId,
                                                                            (select count(distinct cit.ItemTechId) from ContractItemTech
                                                                            cit join Contract c on c.ContractId = cit.ContractId join
                                                                            ItemTech ite on ite.ItemTechId = cit.ItemTechId join AddressBook as abo
                                                                            on abo.AddressBookId=ite.AddressBookId where abo.Country=ab.Country
                                                                            and c.ContractStatusId in (?,?,?) and ite.ItemTechStatus <> ?
                                                                            and c.CompanyIdTo = ? and ite.BrandId in
                                                                            (select BrandId from CompanyBrand where CompanyId = ?)) as SharedAssetId', [Contract::ACCEPTED, Contract::ACTIVE, Contract::CANCEL_REQUEST, ItemTech::DELETED, $this->companyId, $this->companyId]))
                    ->when(count($request->Filter['Country']), fn ($q) => $q->whereIn('ab.Country', $request->Filter['Country']))
                    ->when(count($request->Filter['State']), fn ($q) => $q->where(fn ($q) => $q->whereIn('ab.Country', $request->Filter['Country'])->orWhere('ab.Country', $request->Country))
                        ->when(count($request->Filter['State']) == 1 && in_array(null, $request->Filter['State']), fn ($q) => $q->whereNull('ab.State'))
                        ->when(count($request->Filter['State']) > 1 && in_array(null, $request->Filter['State']), fn ($q) => $q->where(fn ($q) => $q->whereNull('ab.State')->whereIn('ab.State', array_filter($request->Filter['State'], fn ($e) => $e != null), 'or')))
                        ->when(count($request->Filter['State']) >= 1 && !in_array(null, $request->Filter['State']), fn ($q) => $q->whereIn('ab.State', $request->Filter['State'])))
                    ->when(count($request->Filter['City']), fn ($q) => $q->where(fn ($q) => $q->where(fn ($q) => $q->whereIn('ab.Country', $request->Filter['Country'])->orWhere('ab.Country', $request->Country))->where(fn ($q) => $q->whereIn('ab.State', $request->Filter['State'])->orWhere('ab.State', $request->State)))
                        ->when(count($request->Filter['City']) == 1 && in_array(null, $request->Filter['City']), fn ($q) => $q->whereNull('ab.City')))
                    ->when(count($request->Filter['City']) > 1 && in_array(null, $request->Filter['City']), fn ($q) => $q->where(fn ($q) => $q->whereNull('ab.City')->whereIn('ab.City', array_filter($request->Filter['City'], fn ($e) => $e != null), 'or')))
                    ->when(count($request->Filter['City']) >= 1 && !in_array(null, $request->Filter['City']), fn ($q) => $q->whereIn('ab.City', $request->Filter['City']))
                    // ->where(['Contract.ContractStatusId' => 8, 'Contract.ClientIdTo' => $clientId, 'Contract.CompanyIdTo' => $companyId])
                    ->when($request->has('Brand') && count($request->Brand), fn ($q) => $q->whereIn('b.BrandName', $request->Brand))
                    ->when($request->has('Status') && count($request->Status), fn ($q) => $q->whereIn('ls.LifeCycleStatusName', $request->Status))
                    ->when($request->has('TechType') && count($request->TechType), fn ($q) => $q->whereIn('tt.TechType', $request->TechType))
                    ->when(($request->Country || ($request->Country && $request->Filter['State'])) && !$request->has('State') && !$request->has('City'), fn ($q) => $q->selectRaw('ab.State, count(distinct ItemTech.ItemTechId) TotalAssetId, (select count(distinct cit.ItemTechId) from ContractItemTech
                                                                            cit join Contract c on c.ContractId = cit.ContractId join
                                                                            ItemTech ite on ite.ItemTechId = cit.ItemTechId join AddressBook as abo
                                                                            on abo.AddressBookId=ite.AddressBookId where abo.State=ab.State and abo.Country = ? and
                                                                            ite.ItemTechStatus <> ? and c.ContractStatusId in (?,?,?) and c.CompanyIdTo = ? and ite.BrandId in
                                                                            (select BrandId from CompanyBrand where CompanyId = ?)) as SharedAssetId', [$request->Country, ItemTech::DELETED, Contract::ACCEPTED, Contract::ACTIVE, Contract::CANCEL_REQUEST, $this->companyId, $this->companyId])->where('ab.Country', $request->Country))
                    ->when($request->Country && ($request->has('State') && !$request->State || ($request->has('State') && !$request->State && $request->Filter['City'])) && !$request->has('City'), fn ($q) => $q->selectRaw('ab.City, count(distinct ItemTech.ItemTechId) TotalAssetId, (select count(distinct cit.ItemTechId) from ContractItemTech
                                                                            cit join Contract c on c.ContractId = cit.ContractId join
                                                                            ItemTech ite on ite.ItemTechId = cit.ItemTechId join AddressBook as abo
                                                                            on abo.AddressBookId=ite.AddressBookId where abo.State is null and ite.ItemTechStatus <> ?
                                                                            and abo.Country = ? and c.ContractStatusId in (?,?,?) and c.CompanyIdTo = ? and ite.BrandId in
                                                                            (select BrandId from CompanyBrand where CompanyId = ?)) as SharedAssetId', [ItemTech::DELETED, $request->Country, Contract::ACCEPTED, Contract::ACTIVE, Contract::CANCEL_REQUEST, $this->companyId, $this->companyId])->whereNull('ab.State')->where('ab.Country', $request->Country))
                    ->when($request->Country && ($request->State || ($request->State && $request->Filter['City'])) && !$request->has('City'), fn ($q) => $q->selectRaw('ab.City, count(distinct ItemTech.ItemTechId) TotalAssetId, (select count(distinct cit.ItemTechId) from ContractItemTech
                                                                            cit join Contract c on c.ContractId = cit.ContractId join
                                                                            ItemTech ite on ite.ItemTechId = cit.ItemTechId join AddressBook as abo
                                                                            on abo.AddressBookId=ite.AddressBookId where abo.City=ab.City and abo.State = ? and abo.Country = ?
                                                                            and c.ContractStatusId in (?,?,?) and ite.ItemTechStatus <> ? and c.CompanyIdTo = ? and ite.BrandId in
                                                                            (select BrandId from CompanyBrand where CompanyId = ?)) as SharedAssetId', [$request->State, $request->Country, Contract::ACCEPTED, Contract::ACTIVE, Contract::CANCEL_REQUEST, ItemTech::DELETED, $this->companyId, $this->companyId])->where('ab.State', $request->State)->where('ab.Country', $request->Country))
                    ->when($request->Country && $request->State && $request->has('City') && !$request->City, fn ($q) => $q->selectRaw('ab.StreetAddress2, count(distinct ItemTech.ItemTechId) TotalAssetId, (select count(distinct cit.ItemTechId) from ContractItemTech
                                                                            cit join Contract c on c.ContractId = cit.ContractId join
                                                                            ItemTech ite on ite.ItemTechId = cit.ItemTechId join AddressBook as abo
                                                                            on abo.AddressBookId=ite.AddressBookId where abo.Country=? and abo.State = ? and abo.City is null
                                                                            and c.ContractStatusId in (?,?,?) and ite.ItemTechStatus <> ? and c.CompanyIdTo = ? and ite.BrandId in
                                                                            (select BrandId from CompanyBrand where CompanyId = ?)) as SharedAssetId', [$request->Country, $request->State, Contract::ACCEPTED, Contract::ACTIVE, Contract::CANCEL_REQUEST, ItemTech::DELETED, $this->companyId, $this->companyId])->where('ab.State', $request->State)->whereNull('ab.City')->where('ab.Country', $request->Country))
                    ->when($request->Country && $request->State && $request->has('City') && $request->City, fn ($q) => $q->selectRaw('ab.StreetAddress2, count(distinct ItemTech.ItemTechId) TotalAssetId, (select count(distinct cit.ItemTechId) from ContractItemTech
                                                                            cit join Contract c on c.ContractId = cit.ContractId join
                                                                            ItemTech ite on ite.ItemTechId = cit.ItemTechId join AddressBook as abo
                                                                            on abo.AddressBookId=ite.AddressBookId where abo.Country=? and abo.State = ? and abo.City = ?
                                                                            and c.ContractStatusId in (?,?,?) and ite.ItemTechStatus <> ? and c.CompanyIdTo = ? and ite.BrandId in
                                                                            (select BrandId from CompanyBrand where CompanyId = ?)) as SharedAssetId', [$request->Country, $request->State, $request->City, Contract::ACCEPTED, Contract::ACTIVE, Contract::CANCEL_REQUEST, ItemTech::DELETED, $this->companyId, $this->companyId])->where('ab.State', $request->State)->where('ab.City', $request->City)->where('ab.Country', $request->Country))
                    ->when($request->Country && $request->has('State') && !$request->State && $request->City, fn ($q) => $q->selectRaw('ab.StreetAddress2, count(distinct ItemTech.ItemTechId) TotalAssetId, (select count(distinct cit.ItemTechId) from ContractItemTech
                                                                            cit join Contract c on c.ContractId = cit.ContractId join
                                                                            ItemTech ite on ite.ItemTechId = cit.ItemTechId join AddressBook as abo
                                                                            on abo.AddressBookId=ite.AddressBookId where abo.Country=ab.Country
                                                                            and c.ContractStatusId in (?,?,?) and ite.ItemTechStatus <> ? and c.CompanyIdTo = ? and ite.BrandId in
                                                                            (select BrandId from CompanyBrand where CompanyId = ?)) as SharedAssetId', [Contract::ACCEPTED, Contract::ACTIVE, Contract::CANCEL_REQUEST, ItemTech::DELETED, $this->companyId, $this->companyId])->whereNull('ab.State')->where('ab.City', $request->City)->where('ab.Country', $request->Country))
                    ->when($request->Country && $request->has('State') && !$request->State && $request->has('City') && !$request->City, fn ($q) => $q->selectRaw('ab.StreetAddress2, count(distinct ItemTech.ItemTechId) TotalAssetId, (select count(distinct cit.ItemTechId) from ContractItemTech
                                                                            cit join Contract c on c.ContractId = cit.ContractId join
                                                                            ItemTech ite on ite.ItemTechId = cit.ItemTechId join AddressBook as abo
                                                                            on abo.AddressBookId=ite.AddressBookId where abo.Country=ab.Country
                                                                            and c.ContractStatusId in (?,?,?) and ite.ItemTechStatus <> ? and c.CompanyIdTo = ? and ite.BrandId in
                                                                            (select BrandId from CompanyBrand where CompanyId = ?)) as SharedAssetId', [Contract::ACCEPTED, Contract::ACTIVE, Contract::CANCEL_REQUEST, ItemTech::DELETED, $this->companyId, $this->companyId])->whereNull('ab.State')->whereNull('ab.City')->where('ab.Country', $request->Country))
                    ->groupByRaw('1,3')->get();
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * get shared assets list filtered by state, city, country
     */
    private function getAssetsFilterByStateCityCountry($request)
    {
        try {
            return $this->sharedAssetsQuery($this->userClientLink, $request, 'filterCityStateCountry')
                ->when($request->Country, fn ($q) => $q->where('AddressBook.Country', $request->Country))
                ->when($request->has('State') && $request->State, fn ($q) => $q->where(['AddressBook.Country' => $request->Country, 'AddressBook.State' => $request->State]))
                ->when($request->has('State') && !$request->State, fn ($q) => $q->where('AddressBook.Country', $request->Country)->whereNull('AddressBook.State'))
                ->when($request->has('City') && !$request->City, fn ($q) => $q->where(['AddressBook.Country' => $request->Country, 'AddressBook.State' => $request->State])->whereNull('AddressBook.City'))
                ->when($request->has('City') && $request->City, fn ($q) => $q->where(['AddressBook.Country' => $request->Country, 'AddressBook.State' => $request->State, 'AddressBook.City' => $request->City]))
                ->when($request->has('AddressLine2') && !$request->AddressLine2, fn ($q) => $q->where(['AddressBook.Country' => $request->Country, 'AddressBook.State' => $request->State, 'AddressBook.City' => $request->City])->whereNull('AddressBook.StreetAddress2'))
                ->when($request->has('AddressLine2') && $request->AddressLine2, fn ($q) => $q->where(['AddressBook.Country' => $request->Country, 'AddressBook.State' => $request->State, 'AddressBook.City' => $request->City, 'AddressBook.StreetAddress2' => $request->AddressLine2]))
                ->groupByRaw('1,2,3,4,5,6,7,8,9,10,11,12,13,14,15,16,17')
                ->paginate($request->PerPage ? $request->PerPage : ItemTech::PAGE_COUNT_10, ['*'], 'Page');
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
    /**
     * get assets data according to group
     * segregate according to group name and product name
     */
    public function assetDataByGroup($request)
    {
        try {

            $clientIds = CompanyClientLink::when($request->CompanyId, fn ($q) => $q->where('CompanyId', $request->CompanyId))
                ->get()->pluck('ClientId')->toArray();

            $brands = CompanyBrand::where('CompanyId', $this->companyId)->pluck('BrandId')->toArray();
            if (!isset($request->CompanyId) && $request->Product) {
                return $this->getFilterByProduct($request);
            }

            $techGroupsWithParents = DB::table('v_TechGroupHierarchy')
                ->select('GroupName', 'ParentName')
                ->get();

            $allAssets = ItemTech::join(
                                        BRAND_PRODUCT_MASTER_ALIAS,
                                        'bpm.BrandProductId',
                                        '=',
                                        'ItemTech.BrandProductId'
                                    )
                ->when($request->Country &&
                        !$request->has('State'),
                        fn ($q) => $q->join(
                                        'AddressBook',
                                        'ItemTech.AddressBookId',
                                        '=',
                                        'AddressBook.AddressBookId'
                                    )->where('AddressBook.Country', $request->Country))
                ->when($request->Country &&
                        $request->State &&
                        !$request->has('City'),
                        fn ($q) => $q->join(
                            'AddressBook',
                            'ItemTech.AddressBookId',
                            '=',
                            'AddressBook.AddressBookId'
                        )
                        ->where(['AddressBook.Country' => $request->Country, 'AddressBook.State' => $request->State]))
                ->when($request->Country &&
                        $request->State &&
                        $request->City,
                        fn ($q) => $q->join(
                            'AddressBook',
                            'ItemTech.AddressBookId',
                            '=',
                            'AddressBook.AddressBookId'
                        )
                        ->where(
                                [
                                    'AddressBook.Country' => $request->Country,
                                    'AddressBook.State' => $request->State,
                                    'AddressBook.City' => $request->City
                                ]))
                ->join('TechGroup as tg', 'tg.TechGroupId', '=', 'bpm.TechGroupId')
                ->when(count($request->filter['Brand']),
                        fn ($q) => $q->join('Brand as b', 'b.BrandId', '=', 'ItemTech.BrandId')
                        ->whereIn('b.BrandName', $request->filter['Brand']))
                ->when(count($request->filter['TechType']),
                        fn ($q) => $q->join('TechTypes as tt', 'tt.TechTypesId', '=', 'ItemTech.TechTypesId')
                        ->whereIn('tt.TechType', $request->filter['TechType']))
                ->when(count($request->filter['Status']),
                        fn ($q) => $q->join(
                                            LIFECYCLESTATUS_ALIAS,
                                            'lcs.LifeCycleStatusId',
                                            '=',
                                            'ItemTech.LifeCycleStatusId'
                                            )->whereIn('lcs.LifeCycleStatusName', $request->filter['Status']))
                ->when($request->CompanyId, fn ($q) => $q->whereIn('ItemTech.ClientId', $clientIds))
                ->whereIn('ItemTech.BrandId', $brands)
                ->whereNotIn('ItemTech.LifeCycleStatusId', [ItemTech::DISPOSED, ItemTech::NOTREQUIRED])
                ->where('ItemTechStatus', '<>', 'Deleted')
                ->select('ItemTech.ItemTechId', 'ItemTech.ClientId', 'tg.GroupName')
                ->distinct()
                ->get()->groupBy('GroupName')->toArray();
            $sharedAssets = Contract::join('ContractItemTech as cit', 'cit.ContractId', '=', 'Contract.ContractId')
                ->join('ItemTech', 'ItemTech.ItemTechId', '=', 'cit.ItemTechId')
                ->when($request->Country &&
                        !$request->has('State'),
                        fn ($q) => $q->join('AddressBook', 'ItemTech.AddressBookId', '=', 'AddressBook.AddressBookId')
                        ->where('AddressBook.Country', $request->Country))
                ->when($request->Country &&
                        $request->State &&
                        !$request->has('City'),
                        fn ($q) => $q->join('AddressBook', 'ItemTech.AddressBookId', '=', 'AddressBook.AddressBookId')
                        ->where(['AddressBook.Country' => $request->Country, 'AddressBook.State' => $request->State]))
                ->when($request->Country
                        && $request->State
                        && $request->City,
                        fn ($q) => $q->join('AddressBook', 'ItemTech.AddressBookId', '=', 'AddressBook.AddressBookId')
                        ->where(
                                [
                                    'AddressBook.Country' => $request->Country,
                                    'AddressBook.State' => $request->State,
                                    'AddressBook.City' => $request->City
                                ]))
                ->join(BRAND_PRODUCT_MASTER_ALIAS, 'bpm.BrandProductId', '=', 'ItemTech.BrandProductId')
                ->join('TechGroup as tg', 'tg.TechGroupId', '=', 'bpm.TechGroupId')
                ->when(count($request->filter['Brand']),
                        fn ($q) => $q->join('Brand as b', 'b.BrandId', '=', 'ItemTech.BrandId')
                        ->whereIn('b.BrandName', $request->filter['Brand']))
                ->when(count($request->filter['TechType']),
                        fn ($q) => $q->join('TechTypes as tt', 'tt.TechTypesId', '=', 'ItemTech.TechTypesId')
                        ->whereIn('tt.TechType', $request->filter['TechType']))
                ->when(count($request->filter['Status']),
                        fn ($q) => $q->join(
                                            LIFECYCLESTATUS_ALIAS,
                                            'lcs.LifeCycleStatusId',
                                            '=', 'ItemTech.LifeCycleStatusId'
                                            )->whereIn('lcs.LifeCycleStatusName', $request->filter['Status']))
                ->when($request->CompanyId, fn ($q) => $q->whereIn('ItemTech.ClientId', $clientIds))
                ->whereIn('ItemTech.BrandId', $brands)
                ->whereNotIn('ItemTech.LifeCycleStatusId', [ItemTech::DISPOSED, ItemTech::NOTREQUIRED])
                ->where('ItemTechStatus', '<>', 'Deleted')
                ->select('ItemTech.ItemTechId', 'tg.GroupName')
                ->distinct()
                ->get()->groupBy('GroupName')->toArray();

            $assetsList = [];
            foreach ($allAssets as $groupName => $assets) {
                $assetsList[$groupName]['AllAssets'] = $assets;
                if (array_key_exists($groupName, $sharedAssets)) {
                    $assetsList[$groupName]['SharedAssets'] = $sharedAssets[$groupName];
                } else {
                    $assetsList[$groupName]['SharedAssets'] = [];
                }
            }

            $techGroupsWithoutParents = DB::table('v_TechGroupHierarchy')
                ->whereNull('ParentName')
                ->pluck('GroupName')->toArray();

            if (!$request->TechGroupName) {
                $res = [];
                foreach ($techGroupsWithoutParents as $group) {
                    $data = $this->addAssetsByGroup(
                                    $group,
                                    $assetsList,
                                    $techGroupsWithParents->pluck('GroupName')->toArray(),
                                    $techGroupsWithParents->groupBy('ParentName')->toArray());
                    $groupTotalCount = 0;
                    $groupSharedCount = 0;

                    if (array_key_exists($group, $assetsList)) {
                        $groupSharedCount = count($assetsList[$group]['SharedAssets']);
                        $groupTotalCount = count($assetsList[$group]['AllAssets']);
                    }
                    if ($data['AllAssets'] > 0)
                        array_push($res, [
                            'GroupName' => $group,
                            'TotalSharedQT' => $data['SharedAssets'],
                            'QT' => $groupTotalCount,
                            'SharedQT' => $groupSharedCount,
                            'TotalQT' => $data['AllAssets'],
                            'Products' => ($groupTotalCount == $data['AllAssets']),
                            'ChildGroups' => $data['Children']
                        ]);
                }
                return $res;
            }

            if ($request->TechGroupName && $request->Type == 'Search') {
                $breadcrumb = $this->createBreadcrumb($request->TechGroupName, $techGroupsWithParents);
                $data = $this->addAssetsByGroup(
                                    $request->TechGroupName,
                                    $assetsList,
                                    $techGroupsWithParents->pluck('GroupName')->toArray(),
                                    $techGroupsWithParents->groupBy('ParentName')->toArray()
                                );
                $groupTotalCount = 0;
                $groupSharedCount = 0;
                if (array_key_exists($request->TechGroupName, $assetsList)) {
                    $groupSharedCount = count($assetsList[$request->TechGroupName]['SharedAssets']);
                    $groupTotalCount = count($assetsList[$request->TechGroupName]['AllAssets']);
                }
                return [
                    'Breadcrumb' => $breadcrumb,
                    'TotalSharedQT' => $data['SharedAssets'],
                    'QT' => $groupTotalCount,
                    'SharedQT' => $groupSharedCount,
                    'TotalQT' => $data['AllAssets'],
                    'Products' => $groupTotalCount == $data['AllAssets'],
                    'ChildGroups' => $data['Children']
                ];
            }

            if ($request->TechGroupName && $request->Type == 'Click') {
                $breadcrumb = $this->createBreadcrumb($request->TechGroupName, $techGroupsWithParents);
                $techGroups = $techGroupsWithParents->groupBy('ParentName')->toArray();
                $children = [];
                foreach ($techGroups[$request->TechGroupName] as $child) {
                    if (array_key_exists($child->GroupName, $assetsList)) {
                        $res = $this->addAssetsByGroup(
                                        $child->GroupName,
                                        $assetsList,
                                        $techGroupsWithParents->pluck('GroupName')->toArray(),
                                        $techGroups
                                    );
                        $groupSharedCount = count($assetsList[$child->GroupName]['SharedAssets']);
                        $groupTotalCount = count($assetsList[$child->GroupName]['AllAssets']);
                        $data['GroupName'] = $child->GroupName;
                        $data['TotalSharedQT'] = $res['SharedAssets']; // own + child shared assest contract
                        $data['QT'] = $groupTotalCount; // own assets
                        $data['SharedQT'] = $groupSharedCount;  // contract own shared assets
                        $data['TotalQT'] = $res['AllAssets']; // own + child assets
                        $data['Products'] = $groupTotalCount == $res['AllAssets'];
                        $data['ChildGroups'] = $res['Children']; // own child + child
                        array_push($children, $data);
                    } elseif (array_key_exists($child->GroupName, $techGroups)) {
                        $res = $this->addAssetsByGroup(
                                            $child->GroupName,
                                            $assetsList,
                                            $techGroupsWithParents->pluck('GroupName')->toArray(),
                                            $techGroups
                                        );
                        $groupTotalCount = 0;
                        $groupSharedCount = 0;
                        $data['GroupName'] = $child->GroupName;
                        $data['TotalSharedQT'] = $res['SharedAssets'];
                        $data['QT'] = $groupTotalCount; // own assets
                        $data['SharedQT'] = $groupSharedCount;  // contract own shared assets
                        $data['TotalQT'] = $res['AllAssets']; // own + child assets
                        $data['Products'] = $groupTotalCount == $res['AllAssets'];
                        $data['ChildGroups'] = $res['Children']; // own child + child
                        array_push($children, $data);
                    }
                }
                return [
                    'Breadcrumb' => $breadcrumb,
                    'Children' => $children
                ];
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    private function getFilterByProduct($request)
    {
        try {
            return $this->getAllGroups($request);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    private  function getAllGroups($request)
    {
        try {
            \DB::enableQueryLog(); // Enable query log
            $resultid = null;


            // conditional operators added.
            if ($request->TechGroupName) {
                $techGroupsName = TechGroupHierarchy::where('TechGroupStatus', 'Active')
                    ->where('GroupName', $request->TechGroupName)->first();
                $resultid = $techGroupsName->TechGroupChildId;
                $techGroupsWithParents = DB::table('v_TechGroupHierarchy')
                    ->select('GroupName', 'ParentName')
                    ->get();
                $breadcrumb = $this->createBreadcrumb($request->TechGroupName, $techGroupsWithParents);
            }
            // group check api
            $techGroups = TechGroupHierarchy::where('TechGroupStatus', 'Active')
                ->when(
                    !$request->TechGroupName && !isset($request->Type),
                    fn ($q) => $q->where('TechGroupParentId', '=', null)
                )->when(isset($request->Type) &&
                        $request->Type == 'Click' &&
                        $request->TechGroupName, function ($query) use ($resultid) {
                    $query->where('TechGroupParentId', $resultid);
                })->when(isset($request->Type) &&
                    $request->Type == 'Search' &&
                    $request->TechGroupName,
                    function ($query) use ($resultid) {
                    $query->where('TechGroupChildId', $resultid);
                })
                ->get()
                ->toArray();

            if ($request->Type) {
                return ['Children' => $techGroups, 'Breadcrumb' => $breadcrumb];
            }

            return $techGroups;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * add assets data to its parent to show all data
     */
    public function addAssetsByGroup($groupName, $assetsList, $techGroupsWithoutGrouping, $techGroups)
    {
        try {
            if (!in_array($groupName, $techGroupsWithoutGrouping)) {
                $assets['SharedAssets'] = 0;
                $assets['AllAssets'] = 0;
                $assets['Children'] = [];
            }

            $res['SharedAssets'] = 0;
            $res['AllAssets'] = 0;
            $res['Children'] = [];
            if (array_key_exists($groupName, $assetsList)) {
                $res['SharedAssets'] = count($assetsList[$groupName]['SharedAssets']);
                $res['AllAssets'] = count($assetsList[$groupName]['AllAssets']);
                $res['Children'] = array($groupName);
            }

            foreach ($techGroups as $parent => $groups) {
                if ($parent == $groupName) {
                    foreach ($groups as $group) {
                        if ($group->GroupName != $groupName) {
                            $data = $this->addAssetsByGroup(
                                    $group->GroupName,
                                    $assetsList,
                                    $techGroupsWithoutGrouping,
                                    $techGroups
                                );
                            $res['SharedAssets'] += $data['SharedAssets'];
                            $res['AllAssets'] += $data['AllAssets'];
                            array_push($res['Children'], ...$data['Children']);
                        }
                    }
                }
            }
            return $res;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * create breadcrumb (find parent of child)
     */
    public function createBreadcrumb($groupName, $parents)
    {
        try {
            $data = "";
            foreach ($parents as $parent) {
                if ($parent->GroupName == $groupName) {
                    $data = $this->createBreadcrumb($parent->ParentName, $parents);
                    return $data ? $data . " > " . $parent->GroupName : $parent->GroupName;
                }
            }
            if ($parent->ParentName == null) {
                return $parent->GroupName;
            }
            return $data;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * This used to return Partner shared brand listing.
     *
     * @param $request
     * @return mixed
     */
    private function getPratnerBrandsList($request)
    {
        try {
            $company = auth('api')->user()->userClientLink;
            $request->Product = isset($request->Product) && ($request->Product == 'true') ? true : false;
            if ($request->Product) {
                return $this->productParentBrandsForCurrentCompany($company);
            }
            return Contract::join('Company', 'Contract.CompanyIdFrom', '=', 'Company.CompanyId')
                ->join('ContractItemTech', 'Contract.ContractId', '=', 'ContractItemTech.ContractId')
                ->join('ItemTech', 'ContractItemTech.ItemTechId', '=', 'ItemTech.ItemTechId')
                ->join('BrandProductMaster', 'ItemTech.BrandProductId', '=', 'BrandProductMaster.BrandProductId')
                ->join('Brand', 'BrandProductMaster.BrandId', '=', 'Brand.BrandId')
                ->where('Contract.CompanyIdTo', $company->CompanyId)
                ->where('Contract.ClientIdTo', $company->ClientId)
                ->when(
                    $request->has('CompanyIdFrom') && $request->CompanyIdFrom,
                    fn ($q) => $q->where('Contract.CompanyIdFrom', $request->CompanyIdFrom)
                )
                ->when(
                    $request->has('ClientIdFrom') && $request->ClientIdFrom,
                    fn ($q) => $q->where('Contract.ClientIdFrom', $request->ClientIdFrom)
                )
                ->distinct()
                ->pluck('Brand.BrandName')->toArray();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * @param $company
     * @return mixed
     */
    private function productParentBrandsForCurrentCompany($company)
    {
        try {
            return Company::join('CompanyBrand', 'CompanyBrand.CompanyId', '=', 'Company.CompanyId')
                ->join('Brand', 'CompanyBrand.BrandId', '=', 'Brand.BrandId')
                ->where('Company.CompanyId', $company->CompanyId)
                ->distinct()
                ->pluck('Brand.BrandName')->toArray();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * @param $request
     * @return void
     */
    private function setFilters($request)
    {
        try {
            $this->filters = isset($request->filter) ? $request->filter : $this->filters;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * search products for manufacturers
     */
    private function searchProductsSharedWithManufacturers($request)
    {
        try {
            $input = $request->SearchInput;
            if ($request->CompanyId) {
                $clientId = CompanyClientLink::join(CLIENT_ALIAS, 'c.ClientId', '=', 'CompanyClientLink.ClientId')
                    ->where(['CompanyClientLink.CompanyId' => $request->CompanyId, 'c.RoleId' => ClientRole::ENDUSER])
                    ->first()->ClientId;
            }
            $brandIds = CompanyBrand::where('CompanyId', $this->companyId)->pluck('BrandId');
            return ItemTech::join(BRAND_PRODUCT_MASTER_ALIAS, 'bpm.BrandProductId', '=', 'ItemTech.BrandProductId')
                ->whereIn('bpm.BrandId', $brandIds)
                ->where('bpm.ProductId', 'like', "%{$input}%")
                ->when($request->CompanyId, fn ($q) => $q->where('ItemTech.ClientId', $clientId))
                ->when($request->Country &&
                        !$request->has('State'),
                        fn ($q) => $q->join('AddressBook', 'ItemTech.AddressBookId', '=', 'AddressBook.AddressBookId')
                        ->where('AddressBook.Country', $request->Country))
                ->when($request->Country &&
                        $request->State &&
                        !$request->has('City'),
                        fn ($q) => $q->join('AddressBook', 'ItemTech.AddressBookId', '=', 'AddressBook.AddressBookId')
                        ->where(['AddressBook.Country' => $request->Country, 'AddressBook.State' => $request->State]))
                ->when($request->Country &&
                        $request->State &&
                        $request->City,
                        fn ($q) => $q->join('AddressBook', 'ItemTech.AddressBookId', '=', 'AddressBook.AddressBookId')
                        ->where(
                                [
                                    'AddressBook.Country' => $request->Country,
                                    'AddressBook.State' => $request->State,
                                    'AddressBook.City' => $request->City
                                ]))
                ->when(count($request->filter['Brand']),
                        fn ($q) => $q->join('Brand as b', 'b.BrandId', '=', 'ItemTech.BrandId')
                        ->whereIn('b.BrandName', $request->filter['Brand']))
                ->when(count($request->filter['TechType']),
                        fn ($q) => $q->join('TechTypes as tt', 'tt.TechTypesId', '=', 'ItemTech.TechTypesId')
                        ->whereIn('tt.TechType', $request->filter['TechType']))
                ->when(count($request->filter['Status']),
                        fn ($q) => $q->join(
                                            LIFECYCLESTATUS_ALIAS,
                                            'lcs.LifeCycleStatusId',
                                            '=',
                                            'ItemTech.LifeCycleStatusId')
                        ->whereIn('lcs.LifeCycleStatusName', $request->filter['Status']))
                ->where('ItemTech.ItemTechStatus', '<>', ItemTech::DELETED)
                ->select('bpm.ProductId', 'bpm.BrandProductId')
                ->groupByRaw('1,2')
                ->get();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * search tech group shared with manufacturers
     * we have only fetched which are shared with manu
     * but there can be groups which are parents of shared groups
     * so need to fetch them too
     */
    private function searchTechGroupsSharedWithManufacturers($request)
    {
        try {
            $techGroupData = $this->searchTechGroupsSharedHierarchy($request);
            $techHierarchy = DB::table('v_TechGroupHierarchy')
                            ->select(
                                        'TechGroupChildId',
                                        'GroupName',
                                        'TechGroupParentId',
                                        'ParentName'
                                    )->get();
            $res = [];
            foreach ($techGroupData as $group) {
                $data['TechGroupId'] = $group->TechGroupChildId;
                $data['GroupName'] = $techHierarchy->where('TechGroupChildId', $group->TechGroupChildId)
                                    ->first()->GroupName;
                array_push($res, $data);
                $res = array_merge($res, $this->fetchParentGroups($techHierarchy, $group));
            }
            $res = array_unique($res, SORT_REGULAR);
            $page = $request->PerPage ? $request->PerPage : Contract::PAGE;
            $currentPage = $request->page;
            return new LengthAwarePaginator(
                array_slice($res, $page * ($currentPage - 1), $page),
                count($res),
                $page,
                $currentPage
            );
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * recursively fetch groups to find parents
     *
     * @return array
     */
    private function fetchParentGroups($hierarchy, $group)
    {
        try {
            if (!$group->TechGroupParentId) {
                $data['TechGroupId'] = $group->TechGroupChildId;
                $data['GroupName'] = $hierarchy->where('TechGroupChildId', $group->TechGroupChildId)
                                ->first()->GroupName;
                return array($data);
            }

            $groups = $this->fetchParentGroups(
                            $hierarchy,
                            $hierarchy->where('TechGroupChildId', $group->TechGroupParentId
                            )->first());
            $data['TechGroupId'] = $group->TechGroupChildId;
            $data['GroupName'] = $hierarchy->where('TechGroupChildId', $group->TechGroupChildId)
                                ->first()->GroupName;
            array_push($groups, $data);
            return $groups;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * get shared assets groups list for dropdown in manufacturer
     */
    private function searchTechGroupsSharedHierarchy($request)
    {
        try {
            $input = $request->SearchInput;
            if ($request->CompanyId) {
                $clientId = CompanyClientLink::join(CLIENT_ALIAS, 'c.ClientId', '=', 'CompanyClientLink.ClientId')
                    ->where(['CompanyClientLink.CompanyId' => $request->CompanyId, 'c.RoleId' => ClientRole::ENDUSER])
                    ->first()->ClientId;
            }
            $brandIds = CompanyBrand::where('CompanyId', $this->companyId)->pluck('BrandId')->toArray();
            return ItemTech::join('TechGroup as tg', 'tg.TechGroupId', '=', 'ItemTech.TechGroupId')
                ->whereIn('ItemTech.BrandId', $brandIds)
                ->join('TechGroupHierarchy as tgh', 'tgh.TechGroupChildId', '=', 'ItemTech.TechGroupId')
                ->where('tg.GroupName', 'like', "%{$input}%")
                ->when($request->CompanyId, fn ($q) => $q->where('ItemTech.ClientId', $clientId))
                ->when($request->Country &&
                    !$request->has('State'),
                    fn ($q) => $q->join('AddressBook', 'ItemTech.AddressBookId', '=', 'AddressBook.AddressBookId')
                    ->where('AddressBook.Country', $request->Country))
                ->when($request->Country &&
                        $request->State &&
                        !$request->has('City'),
                        fn ($q) => $q->join('AddressBook', 'ItemTech.AddressBookId', '=', 'AddressBook.AddressBookId')
                        ->where(['AddressBook.Country' => $request->Country, 'AddressBook.State' => $request->State]))
                ->when($request->Country &&
                        $request->State &&
                        $request->City,
                        fn ($q) => $q->join('AddressBook', 'ItemTech.AddressBookId', '=', 'AddressBook.AddressBookId')
                        ->where(
                                [
                                    'AddressBook.Country' => $request->Country,
                                    'AddressBook.State' => $request->State,
                                    'AddressBook.City' => $request->City
                                ]))
                ->when(count($request->filter['Brand']),
                            fn ($q) => $q->join('Brand as b', 'b.BrandId', '=', 'ItemTech.BrandId')
                            ->whereIn('b.BrandName', $request->filter['Brand']))
                ->when(count($request->filter['TechType']),
                            fn ($q) => $q->join('TechTypes as tt', 'tt.TechTypesId', '=', 'ItemTech.TechTypesId')
                            ->whereIn('tt.TechType', $request->filter['TechType']))
                ->when(count($request->filter['Status']),
                            fn ($q) => $q->join(
                                                LIFECYCLESTATUS_ALIAS,
                                                'lcs.LifeCycleStatusId',
                                                '=',
                                                'ItemTech.LifeCycleStatusId'
                                            )->whereIn('lcs.LifeCycleStatusName', $request->filter['Status']))
                ->where('ItemTech.ItemTechStatus', '<>', 'Deleted')
                ->select('tgh.TechGroupChildId', 'tgh.TechGroupParentId')
                ->groupBy('tgh.TechGroupChildId', 'tgh.TechGroupParentId')
                ->get();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * get products list data
     */
    private function getSharedProductsList($request)
    {
        try {

            $techGroupsWithParents = DB::table('v_TechGroupHierarchy')
                ->select('GroupName', 'ParentName')
                ->get();
            $breadcrumb = $this->createBreadcrumb($request->TechGroupName, $techGroupsWithParents);

            if ($request->CompanyId) {
                $clientId = CompanyClientLink::join('Client', 'Client.ClientId', '=', 'CompanyClientLink.ClientId')
                    ->where('CompanyClientLink.CompanyId', $request->CompanyId)
                    ->where('Client.RoleId', ClientRole::ENDUSER)
                    ->select('Client.ClientId')
                    ->first()->ClientId;
            }

            $contracts = ItemTech::join(
                                        BRAND_PRODUCT_MASTER_ALIAS,
                                        'bpm.BrandProductId',
                                        '=',
                                        'ItemTech.BrandProductId'
                            )
                ->join('TechGroup as tg', 'tg.TechGroupId', '=', 'bpm.TechGroupId')
                ->when($request->TechGroupName, fn ($q) => $q->where('tg.GroupName', $request->TechGroupName))
                ->when($request->ProductId, fn ($q) => $q->where('bpm.ProductId', $request->ProductId))
                ->when($request->CompanyId, fn ($q) => $q->selectRaw('bpm.ProductId,
                            (select count(distinct it.ItemTechId)
                            from ItemTech it join ContractItemTech cit
                            on cit.ItemTechId = it.ItemTechId
                            join Contract c on c.ContractId = cit.ContractId
                            where c.CompanyIdFrom = ?
                            and c.CompanyIdTo = ?
                            and c.ClientIdTo = ?
                            and it.ItemTechStatus <> ?
                            and it.BrandProductId = ItemTech.BrandProductId) as SharedAssetCount,
                            (select count(distinct ItemTechId)
                            from ItemTech it where it.ClientId = ?
                            and it.BrandProductId = ItemTech.BrandProductId) as AssetCount
                ', [$request->CompanyId, $this->companyId, $this->client, ItemTech::DELETED, $clientId]))
                ->when($request->Country, fn ($q) => $q->selectRaw('bpm.ProductId,
                            (select count(distinct it.ItemTechId)
                            from ItemTech it join ContractItemTech cit
                            on cit.ItemTechId = it.ItemTechId
                            join Contract c on c.ContractId = cit.ContractId
                            join AddressBook abi on abi.AddressBookId = it.AddressBookId
                            where abi.Country = ?
                            and c.CompanyIdTo = ?
                            and c.ClientIdTo = ?
                            and it.ItemTechStatus <> ?
                            and it.BrandProductId = ItemTech.BrandProductId) as SharedAssetCount,
                            (select count(distinct ItemTechId)
                            from ItemTech it join AddressBook abi on abi.AddressBookId = it.AddressBookId
                            where abi.Country = ?
                            and it.BrandId in (select BrandId from CompanyBrand where CompanyId = ?)
                            and it.BrandProductId = ItemTech.BrandProductId) as AssetCount
                ', [
                        $request->Country,
                        $this->companyId,
                        $this->client,
                        ItemTech::DELETED,
                        $request->Country,
                        $this->companyId
                    ]))
                ->when(!$request->Country && !$request->CompanyId, fn ($q) => $q->selectRaw('bpm.ProductId,
                            (select count(distinct it.ItemTechId)
                            from ItemTech it join ContractItemTech cit
                            on cit.ItemTechId = it.ItemTechId
                            join Contract c on c.ContractId = cit.ContractId
                            and c.CompanyIdTo = ?
                            and c.ClientIdTo = ?
                            and it.ItemTechStatus <> ?
                            and it.BrandProductId = ItemTech.BrandProductId) as SharedAssetCount,
                            (select count(distinct ItemTechId)
                            from ItemTech it where it.BrandId in (select BrandId from CompanyBrand where CompanyId = ?)
                            and it.BrandProductId = ItemTech.BrandProductId) as AssetCount
                ', [$this->companyId, $this->client, ItemTech::DELETED, $this->companyId]))
                ->whereRaw('bpm.BrandId in (select BrandId from CompanyBrand where CompanyId = ?)', [$this->companyId])
                ->groupByRaw('1,2,3');
            $contracts = DB::table(DB::raw('(' . $contracts->toSql() . ') as agg_table'))
                ->addBinding($contracts->getBindings())
                ->where('agg_table.AssetCount', '>', 0)
                ->paginate(ItemTech::PAGE_COUNT_10);
            return ['Breadcrumb' => $breadcrumb, 'response' => $contracts];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * partner location api data for all countries
     */
    private function partnerLocationData($request)
    {
        try {
            $brands = CompanyBrand::where('CompanyId', $this->companyId)->pluck('BrandId')->toArray();
            $locationData = DB::table(ADDRESSBOOK_ALIAS)
                ->join(COMPANYADDRESS_ALIAS, 'ca.AddressBookId', '=', 'ab.AddressBookId')
                ->join('CompanyClientLink as ccl', 'ccl.CompanyId', '=', 'ca.CompanyId')
                ->join('Client as cl', 'cl.ClientId', '=', 'ccl.ClientId')
                ->join('ItemTech as its', 'its.ClientId', '=', 'cl.ClientId')
                ->whereIn('its.BrandId', $brands)
                ->where('cl.RoleId', ClientRole::ENDUSER)
                ->whereNotNull('ca.CompanyId')
                ->when(count($request->Filter['Country']), fn ($q) => $q->whereIn('ab.Country', $request->Filter['Country']))
                ->when(count($request->Filter['State']), fn ($q) => $q->whereIn('ab.Country', $request->Filter['Country'])->whereIn('ab.State', $request->Filter['State']))
                ->when(count($request->Filter['City']), fn ($q) => $q->whereIn('ab.Country', $request->Filter['Country'])->whereIn('ab.State', $request->Filter['State'])->whereIn('ab.City', $request->Filter['City']))
                ->when(!$request->has('Country') && !count($request->Filter['State']), fn ($q) => $q->selectRaw('ab.Country as CountryName, (select count(distinct CompanyAddress.CompanyId) from CompanyAddress join AddressBook on
                                                            AddressBook.AddressBookId = CompanyAddress.AddressBookId join ItemTech on
                                                            ItemTech.AddressBookId = CompanyAddress.AddressBookId
                                                            where ab.Country = AddressBook.Country and AddressBook.LocationReference = "*Main Office"
                                                            and ItemTech.BrandId in (' . join(',', $brands) . ')) as Partners,
                                                            (select count(distinct ItemTechId) from ItemTech it join
                                                            AddressBook as abo on abo.AddressBookId = it.AddressBookId
                                                            where abo.Country = ab.Country and it.ItemTechStatus <> ? and it.BrandId in (' . join(',', $brands) . ')) as Products', [ItemTech::DELETED])->groupByRaw('1'))
                ->when($request->Country && (!$request->State || ($request->State && $request->City)) && !count($request->Filter['City']), fn ($q) => $q->selectRaw('ab.State, (select count(distinct CompanyAddress.CompanyId) from CompanyAddress join AddressBook on
                                                            AddressBook.AddressBookId = CompanyAddress.AddressBookId join ItemTech on
                                                            ItemTech.AddressBookId = CompanyAddress.AddressBookId
                                                            where ab.Country = AddressBook.Country and (case when ab.State is not null then ab.State = AddressBook.State else AddressBook.State is null end) and AddressBook.LocationReference = "*Main Office"
                                                            and ItemTech.BrandId in (' . join(',', $brands) . ')) as Partners, (select count(distinct ItemTechId) from ItemTech it join
                                                            AddressBook as abo on abo.AddressBookId = it.AddressBookId
                                                            where abo.Country = ab.Country and it.ItemTechStatus <> ? and (case when ab.State is not null then ab.State = abo.State else abo.State is null end) and it.BrandId in (' . join(',', $brands) . ')) as Products', [ItemTech::DELETED])->where('ab.Country', $request->Country)->groupBy('ab.State', 'Partners', 'Products'))
                ->when($request->Country && ($request->State || count($request->Filter['City'])), fn ($q) => $q->selectRaw(
                    'ab.City, (select count(distinct CompanyAddress.CompanyId) from CompanyAddress join AddressBook on
                                                            AddressBook.AddressBookId = CompanyAddress.AddressBookId join ItemTech on
                                                            ItemTech.AddressBookId = CompanyAddress.AddressBookId
                                                            where ab.Country = AddressBook.Country and ab.State = AddressBook.State and (case when ab.City is not null then ab.City = AddressBook.City else AddressBook.City is null end) and AddressBook.LocationReference = "*Main Office"
                                                            and ItemTech.BrandId in (' . join(',', $brands) . ')) as Partners, (select count(distinct ItemTechId) from ItemTech it join
                                                            AddressBook as abo on abo.AddressBookId = it.AddressBookId
                                                            where abo.Country = ab.Country and it.ItemTechStatus <> ? and ab.State = abo.State and (case when ab.City is not null then ab.City = abo.City else abo.City is null end) and it.BrandId in (' . join(',', $brands) . ')) as Products',
                    [ItemTech::DELETED]
                )->where(['ab.Country' => $request->Country, 'ab.State' => $request->State])->groupBy('ab.City', 'Partners', 'Products'));
            return DB::table(DB::raw('(' . $locationData->toSql() . ') as agg'))
                ->addBinding($locationData->getBindings())
                ->where('Products', '>', 0)
                ->get();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * This function used to get shared assets from product location.
     *
     * @param $request
     * @return void
     */
    private function productLocation($request)
    {
        try {
            $company = auth('api')->user()->userClientLink;
            return $this->sharedAssetsQuery($company, $request, 'productLocation')
                ->groupByRaw('1,2,3,4,5,6,7,8,9,10,11,12,13,14,15,16,17')
                ->paginate($request->PerPage ? $request->PerPage : Contract::PAGE, ['*'], 'Page');
        } catch (\Exception) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * link tech child/parent
     */
    public function linkTech($request)
    {
        try {
            $request = (object)$request->all();
            $itemsToBeLinked = property_exists($request, 'ChildId') ? $request->ChildId : $request->ParentId;
            $items = ItemTech::whereIn('ItemTechId', $itemsToBeLinked)->get();
            $itemsData = [];
            if (property_exists($request, 'OCS')) {
                DB::table(config('database.connections.mysql_ocs.database').'.matched_assets')->insert([
                    'ENTITYID' => $request->ID,
                    'ENTITY' => $request->Entity,
                    'ITEMTECHID' => $request->ChildId[0],
                    'DEVICENAME' => '',
                    'HARDWARE_ID' => $request->HARDWARE_ID,
                    'UUID' => isset($request->UUID) ? $request->UUID : null,
                    'MACADDR' => isset($request->MACADDR) ? $request->MACADDR : null
                ]);
            }
            foreach ($itemsToBeLinked as $item) {
                $data = [];
                $data[property_exists($request, 'ChildId') ?  'ItemTechChildId' : 'ItemTechParentId'] = $item;
                $data[property_exists($request, 'ChildId') ?  'ItemTechParentId' : 'ItemTechChildId'] = $request->ItemTechId;
                if (property_exists($request, 'AssetDiscoverySoftwareFromCommand')) {
                    $data['ClientId'] = $request->ClientId;
                } else {
                    $data['ClientId'] = $this->client;
                }
                $data['CreatedAt'] = now('UTC');
                $data['UpdatedAt'] = now('UTC');
                array_push($itemsData, $data);
            }

            $res = DB::table('ItemTechHierarchy')->insert($itemsData);
            $propertyToCheck = property_exists($request, 'ChildId') ? 'ChildId' : 'ParentId';
            // Check if the relevant property exists in the request object or not
            if ($res && property_exists($request, $propertyToCheck)) {
                    // Define the field to update based on the checked property
                    $updateField = $propertyToCheck == 'ChildId' ? 'ItemTechChildId' : 'ItemTechParentId';
                    $parentField = $request->ItemTechId;
                    $itemTechParent = DB::table('ItemTech')->where('ItemTechId', $parentField)->first();
                    foreach ($itemsData as $dataItem) {
                        $itemTechCreated = $items->where('ItemTechId', $dataItem[$updateField])->first();
                        // Check if the request originated from Asset Discovery Software
                        if (property_exists($request, 'AssetDiscoverySoftwareFromCommand')) {
                             // Update the comment and updated by fields for the item
                            $comment = __('message.asset_from_aad', ['name' => 'linked']);
                            $updatedBy = $request->aadUserId;
                            $commentP = __('message.asset_from_aad', ['name' => 'linked']);
                            $updatedByP = $request->aadUserId;
                        } else {
                            $comment = $itemTechCreated->Comment;
                            $updatedBy = $itemTechCreated->UpdatedBy;
                            $commentP = $itemTechParent->Comment;
                            $updatedByP = $itemTechParent->UpdatedBy;
                        }
                        if (property_exists($request, 'ChildId')) {
                            static::insertInLog(
                                $itemTechCreated->ItemTechId,
                                'New Parent',
                                $itemTechCreated->LifeCycleStatusId,
                                $comment,
                                $updatedBy,
                                $itemTechCreated->UpdatedAt,
                                '',
                                ItemTechLog::setValue('Components', $itemTechParent->BrandProductId),
                                null,
                                null,
                                1
                            );
                            static::insertInLog(
                                $itemTechParent->ItemTechId,
                                'New Component',
                                $itemTechParent->LifeCycleStatusId,
                                $commentP,
                                $updatedByP,
                                $itemTechParent->UpdatedAt,
                                '',
                                ItemTechLog::setValue('Components', $itemTechCreated->BrandProductId),
                                null,
                                null,
                                1
                            );
                        } else {
                            static::insertInLog(
                                $itemTechCreated->ItemTechId,
                                'New Component',
                                $itemTechCreated->LifeCycleStatusId,
                                $comment,
                                $updatedBy,
                                $itemTechCreated->UpdatedAt,
                                '',
                                ItemTechLog::setValue('Components', $itemTechParent->BrandProductId),
                                null,
                                null,
                                1
                            );
                            static::insertInLog(
                                $itemTechParent->ItemTechId,
                                'New Parent',
                                $itemTechParent->LifeCycleStatusId,
                                $commentP,
                                $updatedByP,
                                $itemTechParent->UpdatedAt,
                                '',
                                ItemTechLog::setValue('Components', $itemTechCreated->BrandProductId),
                                null,
                                null,
                                1
                            );
                        }
                    }
            }
            // Socket Events
            $getContractId  = getContractIds($request->ItemTechId);
            foreach ($getContractId as $contractId) {
                $contract = Contract::find($contractId);
                if ($contract->IsDynamic) {
                    // Emit socket event for all partner with active contract
                    GetMemberAndPartnerForSharedAssets::dispatch(
                                auth('api')->user()->UserId,
                                $contract->ClientIdTo,
                                $request->ItemTechId
                            );
                }
            }
            // Emit socket for all team members:-
            GetMemberAndPartnerForSharedAssets::dispatch(
                !property_exists($request,'AssetDiscoverySoftwareFromCommand')
                                ? auth('api')->user()->UserId
                                : $request->UserId,
                !property_exists($request,'AssetDiscoverySoftwareFromCommand')
                                ? auth('api')->user()->userClientLink->ClientId
                                : $request->UserId,
                $request->ItemTechId
            );
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * This used to dlink Technology
     *
     * @param $request
     * @return void
     */
    public function delinkTech($request)
    {
        try {
            $request = (object)$request->all();
            if (property_exists($request, 'AssetDiscoverySoftwareFromCommand')) {
                $this->client = $request->ClientId;
            }
            $itemsToBedLinked = property_exists($request, 'ChildId') ? $request->ChildId : $request->ParentId;
            return  property_exists($request, 'ChildId')
                ? $this->updateLinks(
                        $itemsToBedLinked,
                        $request->ItemTechId,
                        'child',
                        property_exists($request, 'AssetDiscoverySoftwareFromCommand')
                    )
                : $this->updateLinks(
                        $itemsToBedLinked,
                        $request->ItemTechId,
                        'parent',
                        property_exists($request, 'AssetDiscoverySoftwareFromCommand')
                    );
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * This used to dlink the asset from the main asset.
     *
     * @param $dlinkId
     * @param $iteamTech
     * @param $operation
     * @return mixed
     */
    private function updateLinks($dlinkId, $iteamTech, $operation, $AAD)
    {
        try {
            $linkedCollection = ($operation == 'child')
                ? ItemTechHierarchy::where('ItemTechParentId', $iteamTech)
                    ->where('ItemTechChildId', $dlinkId)
                    ->where('ClientId', $this->client)
                    ->where('ItemTechHierarchyStatus', ItemTech::ACTIVE)
                    ->first()
                : ItemTechHierarchy::where('ItemTechChildId', $iteamTech)
                    ->where('ItemTechParentId', $dlinkId)
                    ->where('ClientId', $this->client)
                    ->where('ItemTechHierarchyStatus', ItemTech::ACTIVE)
                    ->first();
            $tech = DB::table('ItemTech')
                        ->where('ItemTechId', $iteamTech)->first();
            $dlinkData = DB::table('ItemTech')
                        ->where('ItemTechId', $dlinkId)->first();
            if (!$AAD) {
                if ($operation == 'child') {
                    static::insertInLog(
                        $tech->ItemTechId,
                        'Component Removed',
                        $tech->LifeCycleStatusId,
                        $tech->Comment,
                        $tech->UpdatedBy,
                        $tech->UpdatedAt,
                        '',
                        ItemTechLog::setValue('Components', $dlinkData->BrandProductId),
                        null,
                        null,
                        1
                    );
                    static::insertInLog(
                        $dlinkData->ItemTechId,
                        'Parent Removed',
                        $dlinkData->LifeCycleStatusId,
                        $dlinkData->Comment,
                        $dlinkData->UpdatedBy,
                        $dlinkData->UpdatedAt,
                        '',
                        ItemTechLog::setValue('Components', $tech->BrandProductId),
                        null,
                        null,
                        1
                    );
                } else {
                    static::insertInLog(
                        $dlinkData->ItemTechId,
                        'Component Removed',
                        $dlinkData->LifeCycleStatusId,
                        $dlinkData->Comment,
                        $dlinkData->UpdatedBy,
                        $dlinkData->UpdatedAt,
                        '',
                        ItemTechLog::setValue('Components', $tech->BrandProductId),
                        null,
                        null,
                        1
                    );
                    static::insertInLog(
                        $tech->ItemTechId,
                        'Parent Removed',
                        $tech->LifeCycleStatusId,
                        $tech->Comment,
                        $tech->UpdatedBy,
                        $tech->UpdatedAt,
                        '',
                        ItemTechLog::setValue('Components', $dlinkData->BrandProductId),
                        null,
                        null,
                        1
                    );
                }
            }
            $dlink = ItemTechHierarchy::find($linkedCollection->ItemTechHierarchyId);
            $dlink->ItemTechHierarchyStatus = 'Deleted';
            $dlink->save();

            return [
                    'dlinkasset' => $dlink,
                    'linkedAssetStatus'  =>  self::checkforLinkAssets($iteamTech)
                    ? true
                    : false
                ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * @param $request
     * @return void
     */
    public function generateQr($request)
    {
        try {
            return $this->Qr->init($request->itemTechId, $request->format);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * @param $request
     * @return mixed
     */
    public function getAssetQr($request)
    {
        try {
            $item = ItemTechQr::where('ItemTechId', $request->ItemTechId)
                ->where('FileFormat', $request->Format)
                ->select(
                        'ItemTechId',
                        'QRCodeUrl as Url',
                        'DownloadCnt as DownloadCount',
                        'PrintCnt as PrintCount',
                        'FileFormat as Format')
                ->first();
            $headers = [
                'Content-Type'        => 'application/png',
                'Content-Disposition' => 'attachment; filename="' . $item->ItemTechId . '_qr.png' . '"',
            ];
            Storage::disk('s3')->get($item->Url);
            return \Response::make(Storage::disk('s3')->get($item->Url), 200, $headers);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    public static function getAssetQrNew($request)
    {
        try {
            $item = ItemTechQr::where('ItemTechId', $request->ItemTechId)
                ->where('FileFormat', $request->Format)
                ->select(
                        'ItemTechId',
                        'QRCodeUrl as Url',
                        'DownloadCnt as DownloadCount',
                        'PrintCnt as PrintCount',
                        'FileFormat as Format'
                    )
                ->first();
            if ($item) {
                return Storage::download(
                                    config('aithentic.utility.storage.technology') .
                                    '-scan-qr-images/' . Uuid::unique(md5($item->ItemTechId)) .
                                    '_qr.' . $item->Format, Uuid::unique(md5($item->ItemTechId)) .
                                    '_qr.' . $item->Format);
            } else {
                return false;
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
    /**
     * This used to provide deeplink object
     *
     * @param $request
     * @return void
     */
    private function scanQr($request)
    {
        try {
            $key = 'NTUtx';

            $qr = ItemTechQr::where('QrCode', $request->QrCode)->first();
            if ($qr) {
                $url = ($this->shorten->finder($key) != null) ? $this->shorten->finder($key) : $this->shorten->short($key);
                return (object) ['success' => true, 'code' => 'Valid', 'redirect_url' => $url];
            }

            return (object) ['success' => false, 'code' => 'Invalid', 'redirect_url' => ''];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    public function getItemTechId($request)
    {
        try {
            $ItemTechId = ItemTechQr::join('short_urls', 'ItemTechQRCode.QRCode', 'short_urls.default_short_url')
                ->where('short_urls.url_key', $request->string)
                ->first()->ItemTechId;
            return (object) ['success' => true, 'ItemTechId' => $ItemTechId];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * @param $request
     * @return object
     */
    public function getAssetValidate($request)
    {
        try {
            $itemTechCount = ItemTech::where('ItemTechId', $request->ItemTechId)
                            ->where('ClientId', $this->client)
                            ->get()
                            ->count();
            $contractItemTech = Contract::join('ContractItemTech', 'Contract.ContractId', '=', 'ContractItemTech.ContractId')
                ->where('ContractItemTech.ItemTechId', $request->ItemTechId)
                ->where('Contract.ClientIdTo', $this->client)
                ->where('ContractStatusId', '!=', Contract::INACTIVE)->get()->count();

            if ($itemTechCount > 0) {
                return (object) [
                    'success' => true,
                    'message' => 'Navigate to ItemTech',
                    'code' => 200,
                    'ItemTechId' => $request->ItemTechId
                ];
            } elseif ($contractItemTech > 0) {
                return (object) [
                    'success' => true,
                    'message' => 'Navigate to ItemTech',
                    'code' => 200,
                    'ItemTechId' => $request->ItemTechId
                ];
            }

            return (object) [
                'success' => false,
                'message' => 'Un authorized access for this asset',
                'code' => 404,
                'ItemTechId' => $request->ItemTechId
            ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * message to get list of assets being updated
     */
    public function getItemTechUpdateMessage($request)
    {
        try {
            $getItemTechId = DB::table('v_ItemTech')
                ->where(['ClientId' => $this->client, 'BrandProductId' => $request->BrandProductId])
                ->select('AssetId', 'TechType', 'GroupName', 'LifeCycleStatusName')->paginate(ItemTech::PAGE_COUNT_10);

            return (object) [
                'message' => 'Updating this product will affect following technologies',
                'data' => $getItemTechId,
            ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * Show Listing Of Tech Group
     */
    public static function getTechGroupList($request)
    {
        try {
            $dropdown = json_decode($request->dropdown);
            if ($dropdown) {
                $techGroupList = DB::table('TechGroup')
                    ->select('GroupName', 'TechGroupId')
                    ->where('TechGroupStatus', ItemTech::ACTIVE)
                    ->orderBy('GroupName', 'ASC')
                    ->get()->toArray();
            } else {
                $techGroupList = DB::table('query_1_20230430')
                ->when($request->TechTypesId, fn ($q) => $q->where('TechTypesId', $request->TechTypesId))
                ->when($request->BrandId, fn ($q) => $q->where('BrandId', $request->BrandId))
                ->when($request->SearchInput, fn ($q) => $q->where('GroupName', 'like', "%{$request->SearchInput}%"))
                ->when($request->LastGroupId, fn ($q) => $q->where('TechGroupId', '>', $request->LastGroupId))
                ->select('GroupName', 'TechGroupId')
                ->distinct()->limit(BrandProductMasterView::PAGE_COUNT)
                ->orderBy('TechGroupId', 'asc')
                ->get()->toArray();
            }
            return $techGroupList;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * validate product information
     */
    public static function validateBulkProducts($request)
    {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            $res = [];
            $upload = true;
            $brandProductsErr = [];
            foreach ($request->Products as $data) {
                $err = [];
                $requiredFields = [];
                $invalidErr = [];
                $inactiveErr = [];
                $deletedErr = [];
                $duplicateErr = [];
                $validationWarning = [];
                $requiredWarnings = [];
                $data = (object)$data;
                $productExistInGrid = false;
                if (array_key_exists($data->Brand, $brandProductsErr) && $brandProductsErr[$data->Brand] == $data->ProductName) {
                    $productExistInGrid = true;
                } else {
                    $brandProductsErr[$data->Brand] = $data->ProductName;
                }
                $data->Validation = "";
                // Check if array keys exist or not.
                $data->Brand ??= null;
                $data->ProductDescription ??= null;
                $data->ProductFeatures ??= null;
                $data->ProductName ??= null;
                $data->ProductStatus ??= null;
                $data->TechGroup ??= null;
                $data->TechType ??= null;
                $brand = Brand::where('BrandName', $data->Brand)->first();

                if (!$data->Brand) {
                    array_push($requiredFields, 'Brand');
                    $upload = false;
                } elseif (!$brand) {
                    array_push($invalidErr, 'Brand');
                    $upload = false;
                } elseif ($brand->BrandStatus == Brand::INACTIVE) {
                    array_push($inactiveErr, 'Brand');
                    $upload = false;
                } elseif ($brand->BrandStatus == Brand::DELETED) {
                    array_push($deletedErr, 'Brand');
                    $upload = false;
                }

                if (isset($data->BrandProductId)) {
                    $clients = ItemTech::where('BrandProductId', $data->BrandProductId)->where('ClientId', '!=', $clientId)->where('ItemTechStatus', '<>', ItemTech::DELETED)->select('ClientId')->get();
                    if (count($clients)) {
                        array_push($err, __('message.cannot_edit', ['name' => $data->ProductName]));
                    }
                }

                $product = BrandProductMaster::where(['ProductId' => $data->ProductName, 'BrandId' => $brand ? $brand->BrandId : null, 'ProductStatus' => BrandProductMaster::ACTIVE])
                ->when(isset($data->BrandProductId), fn($q) => $q->where('BrandProductId', '<>', $data->BrandProductId))->first();
                if (!$data->ProductName) {
                    array_push($requiredFields, 'Product Name');
                    $upload = false;
                }
                if ($product || $productExistInGrid) {
                    array_push($duplicateErr, 'Product '.$data->ProductName);
                    $upload = false;
                }

                if (!$data->ProductStatus) {
                    array_push($requiredFields, 'Status');
                    $upload = false;
                } elseif (!in_array($data->ProductStatus, [BrandProductMaster::ACTIVE, BrandProductMaster::INACTIVE])) {
                    array_push($invalidErr, 'Status');
                    $upload = false;
                }

                if (!$data->ProductDescription) {
                    array_push($requiredWarnings, 'Description');
                }

                if (!$data->ProductFeatures) {
                    array_push($requiredWarnings, 'Features');
                }

                $techType = DB::table('TechTypes')->where('TechType', $data->TechType)->first();
                if (!$data->TechType) {
                    array_push($requiredFields, 'Technology Type');
                    $upload = false;
                } elseif (!$techType) {
                    array_push($invalidErr, 'Technology Type');
                    $upload = false;
                }

                $techGroup = DB::table('TechGroup')->where('GroupName', $data->TechGroup)->first();
                if (!$data->TechGroup) {
                    array_push($requiredFields, 'Technology Group');
                    $upload = false;
                } elseif (!$techGroup) {
                    array_push($invalidErr, 'Technology Group');
                    $upload = false;
                }

                if (count($requiredFields)) {
                    array_push($err, __('message.combined_required_field_validation', ['name' => implode(', ', $requiredFields)]));
                }
                if (count($duplicateErr)) {
                    array_push($err, __('message.already_exists', ['name' => implode(', ', $duplicateErr)]));
                }
                if (count($invalidErr)) {
                    array_push($err, __('message.is_invalid', ['name' => implode(', ', $invalidErr)]));
                }
                if (count($inactiveErr)) {
                    array_push($err, __('message.is_inactive', ['name' => implode(', ', $inactiveErr)]));
                }
                if (count($deletedErr)) {
                    array_push($err, __('message.is_deleted', ['name' => implode(', ', $deletedErr)]));
                }
                if (count($requiredWarnings)) {
                    array_push($validationWarning,
                                __('message.warnings_field_validation',
                                ['name' => implode(', ', $requiredWarnings)]));
                }

                if ($request->Upload && !count($err)) {
                    array_push($res, $data);
                    $data->Upload = __('message.upload_prepared');
                    $data->ValidationErrors = "";
                } else {
                    $data->ValidationErrors = count($err) ? implode(', ', $err) : "";
                    $data->ValidationWarnings = implode(', ', $validationWarning);
                    $data->Upload = !count($err) ? __('message.upload_prepared') : "";
                    array_push($res, $data);
                }
            }
            return ['data' => $res, 'Upload' => $upload];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * insert product bulk import data
     */
    public static function insertBulkProducts($request)
    {
        try {
            $res = [];
            $isBulkEdit = false;
            foreach($request->Products['data'] as $product) {
                $isBulkEdit = isset($product['BrandProductId']) ? true : false;
                if (!$product['ValidationErrors']) {
                    $brand = Brand::where('BrandName', $product['Brand'])->first();
                    $techGroup = DB::table('TechGroup')->where('GroupName', $product['TechGroup'])->first();
                    $techType = DB::table('TechTypes')->where('TechType', $product['TechType'])->first();
                    $product['BrandId'] = $brand ? $brand->BrandId : null;
                    $product['TechTypesId'] = $techType ? $techType->TechTypesId : null;
                    $product['TechGroupId'] = $techGroup ? $techGroup->TechGroupId : null;
                    $req = new Request;
                    $req->merge($product);
                    self::addUpdateProduct($req);
                    $product = (object)$product;
                    $product->Upload = __('message.upload_success');
                } else {
                    $product = (object)$product;
                    $product->Upload = __('message.upload_failed');
                }
                array_push($res, $product);
            }
            $users = findTeamMembers(auth('api')->user()->userClientLink->ClientId);
            foreach ($users as $user) {
                ExportFiles::dispatch(PRODUCT_LISTING, [], auth('api')->user(), BULK, $user);
            }
            return ['response' => $res, 'isBulkEdit' => $isBulkEdit];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * load assets with attributes for bulk edit
     * @param ItemTechId
     * @return array
     */
    public function bulkAssets($request) {
        try {
            $response = [];
            foreach($request->ItemTechId as $itemTechId) {
                $itemTechRequest = new stdClass;
                $itemTechRequest->ItemTechId = $itemTechId;
                $itemTechRequest->BulkEdit =  true;
                array_push($response, $this->getItemTech($itemTechRequest));
            }
            return $response;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * sort assets for bulk edit
     * we cannot fetch all data then sort, so we will get ItemTechids from front end and sort it
     */
    public function sortAssetsToBulkEdit($request)
    {
        try {
            return ItemTech::join(BRAND_PRODUCT_MASTER_ALIAS, 'bpm.BrandProductId', 'ItemTech.BrandProductId')
                    ->join('Brand as b', 'b.BrandId', 'bpm.BrandId')
                    ->join('TechTypes as tt', 'tt.TechTypesId', 'bpm.TechTypesId')
                    ->join('TechGroup as tg', 'tg.TechGroupId', 'bpm.TechGroupId')
                    ->whereIn('ItemTechId', $request->ItemTechId)
                    ->orderByRaw('TechType ASC, GroupName ASC, BrandName ASC, ProductId ASC')
                    ->pluck('ItemTechId')->toArray();

        } catch(\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * validate bulk edit assets
     */
    public function validateEditAssets($request)
    {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            $res = [];
            $asset_array = [];
            foreach ($request->Data as $data) {
                $err = [];
                $validationError = [];
                $requiredFields = [];
                $requiredWarnings = [];
                $validationWarning = [];
                $invalidErr = [];
                $inactiveErr = [];
                $invalidlengthErr=[];
                $deletedErr = [];
                $macAddressArray = [];
                $data = (object)$data;
                $user =  User::find(auth('api')->user()->UserId);
                $dateFormat = DateFormat::find($user->DateFormatId);
                $data->Validation = "";

                if (!property_exists($data, 'Brand') || (property_exists($data, 'Brand') && !$data->Brand)) {
                    array_push($requiredFields, 'Brand');
                } else {
                    $brand = Brand::where('BrandName', $data->Brand)->first();
                    if (!$brand) {
                        array_push($requiredFields, 'Brand');
                    }
                }

                if (!property_exists($data, 'TechnologyType') ||
                    (property_exists($data, 'TechnologyType') &&
                    !$data->TechnologyType)
                ) {
                    array_push($requiredFields, 'Tech Type');
                } else {
                    $techType = DB::table('TechTypes')->where('TechType', $data->TechnologyType)->first();
                    if (!$techType) {
                        array_push($invalidErr, 'Tech Type');
                    }
                }

                if (!property_exists($data, 'TechnologyGroup') ||
                    (property_exists($data, 'TechnologyGroup') &&
                    !$data->TechnologyGroup)
                ) {
                    array_push($requiredFields, 'Tech Group');
                } else {
                    $techGroup = DB::table('TechGroup')->where('GroupName', $data->TechnologyGroup)->first();
                    if (!$techGroup) {
                        array_push($invalidErr, 'Tech Group');
                    }
                }

                if (!property_exists($data, 'ModelProductName') ||
                    (property_exists($data, 'ModelProductName') &&
                    !$data->ModelProductName)
                ) {
                    array_push($requiredFields, 'Product');
                } else {
                    if (isset($techType) && isset($techGroup) && isset($brand)) {
                        $product = BrandProductMaster::where([
                            'BrandId' => $brand->BrandId,
                            'ProductId' => $data->ModelProductName,
                            'TechTypesId' => $techType->TechTypesId,
                            'TechGroupId' => $techGroup->TechGroupId
                        ])->first();
                        if (!$product) {
                            array_push($invalidErr, 'Product, brand, tech type, tech group combination');
                        }
                    } else {
                        array_push($invalidErr, 'Product');
                    }
                }

                if (!isset($data->SupplierName)) {
                    array_push($requiredWarnings, 'Supplier');
                } else {
                    $compId = Company::where('CompanyName', $data->SupplierName)->first();
                    if (!$compId) {
                        array_push($invalidErr, 'Supplier');
                    } else {
                        $supplier = PartnerDetails::where(['CompanyId' => $compId->CompanyId, 'ClientId' => $clientId, 'RoleId' => 3])->first();
                        if (!$supplier) {
                            array_push($invalidErr, 'Supplier');
                        } elseif ($supplier->Status == PartnerDetails::INACTIVE) {
                            array_push($inactiveErr, 'Supplier');
                        } elseif ($supplier->Status == PartnerDetails::DELETED) {
                            array_push($deletedErr, 'Supplier');
                        }
                    }
                }

                if (!isset($data->SupportPartnerName)) {
                    array_push($requiredWarnings, 'Support Partner');
                }
                if (isset($data->SupportPartnerName) && $data->SupportPartnerName) {
                    $compId = Company::where('CompanyName', $data->SupportPartnerName)->first();
                    if (!$compId) {
                        array_push($invalidErr, 'Support Partner');
                    } else {
                        $support = PartnerDetails::where(['CompanyId' => $compId->CompanyId, 'ClientId' => $clientId, 'RoleId' => 4])->first();
                        if (!$support) {
                            array_push($invalidErr, 'Support Partner');
                        } elseif ($support->Status == PartnerDetails::INACTIVE) {
                            array_push($inactiveErr, 'Support Partner');
                        } elseif ($support->Status == PartnerDetails::DELETED) {
                            array_push($deletedErr, 'Support Partner');
                        }
                    }
                }

                if (isset($data->ProductDesc) && $data->ProductDesc) {
                    if (isset($product)) {
                        $desc = BrandProductMaster::where('BrandProductId', $product ? $product->BrandProductId : null)
                            ->where('ProductDescription', $data->ProductDesc)->first();

                        if (!$desc) {
                            array_push($requiredWarnings, 'Product Description');
                        }
                    } else {
                        array_push($requiredWarnings, 'Product Description');
                    }
                }

                if (property_exists($data, 'AssetId') && $data->AssetId) {
                    $assets = ItemTech::where('ClientId', $clientId)
                            ->where('ItemTechId', '<>', $data->ItemTechId)->pluck('AssetId')->toArray();
                    if (in_array($data->AssetId, $asset_array) || in_array($data->AssetId, $assets)) {
                        array_push($validationError, __('message.already_exists', ['name' => 'Asset Id']));
                    }
                    array_push($asset_array, $data->AssetId);
                } elseif (!property_exists($data, 'AssetId') || property_exists($data, 'AssetId') && !$data->AssetId) {
                    $assetConfig = auth('api')->user()->userClientLink->userClient->AssetIdConfig;
                    if ($assetConfig != Client::COMPLETE) {
                        array_push($requiredFields, 'Asset Id');
                    }
                }
                if (isset($data->Status) && $data->Status) {
                    if (isset($product) && $product) {
                        $status_array = $this->lifeCycleStatusCheck($product->TechTypesId)->toArray();
                        if (!in_array($data->Status, $status_array)) {
                            array_push($invalidErr, 'Status');
                        }
                    }
                } else {
                    array_push($requiredFields, 'Status');
                }

                if (isset($data->BudgetPaymentValue) && $data->BudgetPaymentValue) {
                    if (!is_numeric($data->BudgetPaymentValue)) {
                        array_push($invalidErr, 'Budget payment value');
                    }
                }
                if (isset($data->LastActualPaymentValue) && $data->LastActualPaymentValue) {
                    if (!is_numeric($data->LastActualPaymentValue)) {
                        array_push($invalidErr, 'Actual payment value');
                    }
                }

                if (isset($data->BudgetPaymentCurrency) && $data->BudgetPaymentCurrency) {
                    //get currency list
                    $currencyCode = Currency::where('CurrencyCode', $data->BudgetPaymentCurrency)
                        ->count();
                    if (!$currencyCode) {
                        array_push($invalidErr, 'Budget currency format');
                    }
                } else {
                    array_push($requiredWarnings, 'Budget currency format');
                }

                if (isset($data->ActualPaymentCurrency) && $data->ActualPaymentCurrency) {
                    $currencyCode = Currency::where('CurrencyCode', $data->ActualPaymentCurrency)
                        ->count();
                    if (!$currencyCode) {
                        array_push($invalidErr, 'Actual currency format');
                    }
                } else {
                    array_push($requiredWarnings, 'Actual currency format');
                }
                //Cost center validation warning
                if (!isset($data->CostCenter) || (isset($data->CostCenter) && !$data->CostCenter)) {
                    array_push($requiredWarnings, 'Cost Center');
                }
                 //Cost center length validation error
                if (isset($data->CostCenter) && strlen($data->CostCenter) > 50)
                {
                    array_push($invalidlengthErr,
                                __('message.length_should_not_be_more_then',
                                ['name' => 'Cost Center','value'=>'50'])
                            );
                }

                if (isset($data->LocationTypeName) && $data->LocationTypeName) {
                    $location =  new Location();
                    $params = 'location-wizards';
                    $alllocation = $location->getLocation('', $params);
                    if ($this->getLocationData($alllocation, $data->LocationTypeName) < 1) {
                        array_push($invalidErr, 'Location');
                    }
                } else {
                    array_push($requiredFields, 'Location');
                }
                if (isset($data->DepartmentName) && $data->DepartmentName) {
                    $location =  new OrganizationService();
                    $params = 'department-wizards';
                    $clientDepts = ClientDeptLink::join('Department as d',
                            'd.DepartmentId', '=', 'ClientDeptLink.DepartmentId'
                        )->where('ClientDeptLink.ClientId', $clientId)
                        ->whereNull('ClientDeptLink.DeletedAt')
                        ->where('d.DepartmentName', $data->DepartmentName)
                        ->count();

                    if ($clientDepts < 1) {
                        array_push($invalidErr, 'Department');
                    }
                } else {
                    array_push($requiredFields, 'Department');
                }
                if (!isset($data->AssignedName) || (isset($data->AssignedName) && !$data->AssignedName)) {
                    array_push($requiredFields, 'Assign To');
                }
                $except = preg_grep('/^TechGroup_/', array_keys((array)$data));
                foreach ($except as  $ex) {
                    if (array_key_exists($ex, (array)$data)) {
                        $array = explode('_', $ex);
                        $techAttribute = TechAttributes::where('AttributeName', $array[1])->first();

                        if (empty($data->{$ex}) && $techAttribute->IsMandatory) {
                            array_push($requiredFields, $techAttribute->AttributeName);
                        }

                        if ($techAttribute->DataType == 'Decimal') {
                            $float_value = (float) $data->{$ex};
                            $is_string_float = (strval($float_value) == $data->{$ex});
                            if (!empty($data->{$ex}) && !$is_string_float && !$techAttribute->IsMandatory) {
                                array_push($validationWarning, $techAttribute->AttributeName . ' accept interger only');
                                //array_push($err, ['message'=> 'only accept Decimal values', "column" => ]);
                            } elseif (!empty($data->{$ex}) && !$is_string_float && $techAttribute->IsMandatory) {
                                array_push($validationError, $techAttribute->AttributeName . ' accept interger only');
                            }
                        } elseif ($techAttribute->DataType == 'DateTime') {
                            $format = validateDate($data->{$ex}, $dateFormat->Format);

                            if (!empty($data->{$ex}) && !$format) {
                                array_push($validationError, $techAttribute->AttributeName);
                            }
                        } elseif ($techAttribute->DataType == 'Numeric') {
                            $int_value = (int) $data->{$ex};
                            $is_string_int = (strval($int_value) == $data->{$ex});
                            if (!empty($data->{$ex}) && !$is_string_int) {
                                array_push($invalidErr, $techAttribute->AttributeName . ' format');
                            }
                        }

                        if (isset($product) && ($brand && $product && $techAttribute->AttributeName == 'Serial Number' || $techAttribute->AttributeName == TechAttributes::SERIAL_NO)) {
                            $itemTech = ItemTech::where([
                                'ClientId' => auth('api')->user()->userClientLink->ClientId,
                                'BrandId' => $brand->BrandId,
                                'BrandProductId' => $product->BrandProductId,
                            ])->pluck('ItemTechId')->toArray();
                            $serialNoValues = ItemTechAttributes::whereIn('ItemTechId', $itemTech)
                                ->where('AttributeId', $techAttribute->AttributeId) // check only serial no/number
                                ->where('TechAttributeValue', '<>', null) // don't check against null values
                                ->where('TechAttributeValue', '<>', '')
                                ->pluck('TechAttributeValue')->toArray();
                            if (in_array($data->{$ex}, $serialNoValues)) {
                                array_push($validationError,
                                            __('message.already_exists',
                                            ['name' => $techAttribute->AttributeName])
                                        );
                            }
                        }

                        // Checking if mac address already exists or not
                        if ($techAttribute->AttributeName == MAC_ADDRESS) {
                            $itemTech = ItemTech::where([
                                'ClientId' => $clientId,
                            ])->pluck('ItemTechId')->toArray();
                            $isMacAddressExists = ItemTechAttributes::whereIn('ItemTechId', $itemTech)
                                ->where('AttributeId', $techAttribute->TechAttributesId)
                                ->where('TechAttributeValue', $data->{$ex})
                                ->where('ItemTechId', '<>', $data->ItemTechId)
                                ->where('TechAttributeValue', '<>', null)
                                ->where('TechAttributeValue', '<>', '')
                                ->exists();
                            if (in_array($data->{$ex}, $macAddressArray) || $isMacAddressExists) {
                                array_push($validationError,
                                            __('message.already_exists',
                                            ['name' => $techAttribute->AttributeName])
                                        );
                            }
                            if ($data->{$ex} != null) {
                                array_push($macAddressArray, $data->{$ex});
                            }
                        }
                    }
                }
                $exceptCost = preg_grep('/^TechCost_/', array_keys((array)$data));
                foreach ($exceptCost as  $ex) {
                    if (!empty($data->{$ex})) {
                        if (array_key_exists($ex, (array)$data)) {
                            $array = explode('_', $ex);
                            $costTypeAttribute = CostTypeAttribute::where('CostTypeAttributeName', $array[1])->first();
                            // DropDown Validation
                            if ($costTypeAttribute->DataType == 'DropDown')
                            {
                                $acceptedValuesRecord = DB::table('CostTypeAttributeLink')
                                ->where('CostTypeAttributeId', $costTypeAttribute->CostTypeAttributeId)
                                ->where('Status', 'Active')
                                ->distinct()
                                ->first('ValueList');
                                $acceptedValues = array_map('trim', explode('|', $acceptedValuesRecord->ValueList));
                                if (!in_array($data->{$ex}, $acceptedValues)) {
                                    array_push($invalidErr, $costTypeAttribute->CostTypeAttributeName);
                                }
                            }
                            // Decimal Validation
                            if ($costTypeAttribute->DataType == 'Decimal') {
                                $float_value = (float) $data->{$ex};
                                $is_string_float = (strval($float_value) == $data->{$ex});
                                if (!empty($data->{$ex}) && !$is_string_float) {
                                    array_push($invalidErr, $costTypeAttribute->CostTypeAttributeName . ' format');
                                }
                            }
                            // Numeric Validation
                            if ($costTypeAttribute->DataType == 'Numeric') {
                                $int_value = (int) $data->{$ex};
                                $is_string_int = (strval($int_value) == $data->{$ex});
                                if (!empty($data->{$ex}) && !$is_string_int) {
                                    array_push($invalidErr, $costTypeAttribute->CostTypeAttributeName . ' format');
                                }
                            }
                            // Varchar Validation
                            if ($costTypeAttribute->DataType == 'Varchar') {
                                $maxLength =  $costTypeAttribute->max_length;
                                if (!is_string($data->{$ex}) || empty(trim($data->{$ex}))) {
                                    array_push($invalidErr, $costTypeAttribute->CostTypeAttributeName . ' format');
                                } elseif (strlen($data->{$ex}) > $maxLength) {
                                    array_push($invalidlengthErr, __('message.length_should_not_be_more_then', [
                                        'name' => $costTypeAttribute->CostTypeAttributeName,
                                        'value' => $maxLength
                                    ]));
                                }
                            }
                            // DateTime Validation
                            if ($costTypeAttribute->DataType == 'DateTime') {
                                $formatDyna = validateDate($data->{$ex}, $dateFormat->Format);
                                if (!empty($data->{$ex}) && !$formatDyna) {
                                    array_push($invalidErr, $costTypeAttribute->CostTypeAttributeName.' format');
                                }
                            }
                        }
                    }
                }
                if (isset($data->WarrantyEndDt) && $data->WarrantyEndDt) {
                    $format = validateDate($data->WarrantyEndDt, $dateFormat->Format);
                    if (!empty($data->WarrantyEndDt) && !$format) {
                        array_push($invalidErr, 'Warranty end date format');
                    }
                }
                if (isset($data->StatusChangeDt) && $data->StatusChangeDt) {
                    $format = validateDate($data->StatusChangeDt, $dateFormat->Format);
                    if (!empty($data->StatusChangeDt) && !$format) {
                        array_push($invalidErr, 'Status change date format');
                    }
                }
                if (isset($data->PurchaseDt) && $data->PurchaseDt) {
                    $format = validateDate($data->PurchaseDt, $dateFormat->Format);
                    if (!empty($data->PurchaseDt) && !$format) {
                        array_push($invalidErr, 'Purchase date format');
                    }
                }
                if (isset($data->RenewalDate) && $data->RenewalDate) {
                    $format = validateDate($data->RenewalDate, $dateFormat->Format);
                    if (!empty($data->RenewalDate) && !$format) {
                        array_push($invalidErr, 'Renewal date format');
                    }
                }
                if (isset($data->FirstPaymentDate) && $data->FirstPaymentDate) {
                    $format = validateDate($data->FirstPaymentDate, $dateFormat->Format);
                    if (!empty($data->FirstPaymentDate) && !$format) {
                        array_push($invalidErr, 'First Payment date format');
                    }
                }
                if (isset($data->LastPaymentDate) && $data->LastPaymentDate) {
                    $format = validateDate($data->LastPaymentDate, $dateFormat->Format);
                    if (!empty($data->LastPaymentDate) && !$format) {
                        array_push($invalidErr, 'Last Payment date format');
                    }
                }

                /**
                 * add validation warning on renewal date, first payment date and last payment date
                 */
                if (!isset($data->RenewalDate) || (isset($data->RenewalDate) && !$data->RenewalDate)) {
                    array_push($requiredWarnings, 'Renewal date');
                }
                if (!isset($data->WarrantyEndDt) || (isset($data->WarrantyEndDt) && !$data->WarrantyEndDt)) {
                    array_push($requiredWarnings, 'Warranty End date');
                }
                if (!isset($data->FirstPaymentDate) || (isset($data->FirstPaymentDate) && !$data->FirstPaymentDate)) {
                    array_push($requiredWarnings, 'First Payment date');
                }
                if (
                    (isset($data->CostTypeName) && $data->CostTypeName) &&
                    (!isset($data->LastPaymentDate) ||
                    (isset($data->LastPaymentDate) && !$data->LastPaymentDate))
                ) {
                    array_push($requiredWarnings, 'Last Payment date');
                }

                if (!isset($data->CostTypeName) || (isset($data->CostTypeName) && !$data->CostTypeName)) {
                    array_push($requiredWarnings, 'Cost type');
                } else {
                    if(isset($product) && $product) {
                        $costtype = CostTypeView::where('TechTypesId', $product->TechTypesId)->pluck('CostTypeId', 'CostTypeName')->toArray();
                        if (!in_array($data->CostTypeName, array_keys($costtype))) {
                            array_push($invalidErr, 'Cost type');
                        }
                    }
                }

                if (!isset($data->PaymentType) || (isset($data->PaymentType) && !$data->PaymentType)) {
                    array_push($requiredWarnings, 'Payment type');
                } else {
                    $paymentTypes = fetchPaymentTypeAccCostType(
                                        $product->TechTypesId,
                                        isset($costtype) &&
                                        array_key_exists($data->CostTypeName, $costtype) ?
                                        $costtype[$data->CostTypeName] : null
                                    );
                    if (!in_array($data->PaymentType, array_keys($paymentTypes))) {
                        array_push($invalidErr, 'Payment type');
                    }
                }

                if (!isset($data->PaymentPeriod) || (isset($data->PaymentPeriod) && !$data->PaymentPeriod)) {
                    array_push($requiredWarnings, 'Payment period');
                } else {
                    $payment_array = fetchPaymentPeriodAccCostTypePaymentType(
                                        $product->TechTypesId,
                                        isset($costtype) &&
                                        array_key_exists($data->CostTypeName, $costtype) ?
                                        $costtype[$data->CostTypeName] : null,
                                        isset($paymentTypes) &&
                                        array_key_exists($data->PaymentType, $paymentTypes) ?
                                        $paymentTypes[$data->PaymentType] : null
                                    );
                    if (!in_array($data->PaymentPeriod, $payment_array)) {
                        array_push($invalidErr, 'Payment period');
                    }
                }

                //validation for Contract Start Date should not be greater than Contract End Date
                if (isset($data->{'TechCost_Contract Start Date'}) && isset($data->{'TechCost_Contract End Date'})) {
                    $contractDateValidation = validateContractDate(
                                                $data->{'TechCost_Contract Start Date'},
                                                $data->{'TechCost_Contract End Date'},
                                                $dateFormat->Format
                                            );
                    if ($contractDateValidation !== null) {
                        array_push($validationError, $contractDateValidation);
                    }
                }
                if ($request->Upload) {
                    !count($err) ? array_push($res, $data) : "";
                    $data->Upload = __('message.upload_prepared');
                    $data->Validation = "";
                    $data->BrandProductId = !count($err) ? $product->BrandProductId : "";
                } else {
                    array_push($res, $data);
                    if (count($invalidErr)) {
                        array_push($validationError, __('message.is_invalid', ['name' => implode(', ', $invalidErr)]));
                    }
                    if (count($inactiveErr)) {
                        array_push($validationError, __('message.is_inactive', ['name' => implode(', ', $inactiveErr)]));
                    }
                    if (count($deletedErr)) {
                        array_push($validationError, __('message.is_deleted', ['name' => implode(', ', $deletedErr)]));
                    }
                    if (count($requiredWarnings)) {
                        array_push($validationWarning, __('message.warnings_field_validation', ['name' => implode(', ', $requiredWarnings)]));
                    }
                    if (count($requiredFields)) {
                        array_push($validationError, __('message.combined_required_field_validation', ['name' => implode(', ', $requiredFields)]));
                    }
                    if (count($invalidlengthErr))
                    {
                        array_push($validationError, implode(', ', $invalidlengthErr));
                    }
                    $data->ValidationError = implode(', ', $validationError);
                    $data->ValidationWarning = implode(', ', $validationWarning);
                }
            }

            return [
                    'response' => $res,
                    'upload' => (empty($data->Validation) &&
                                empty($data->ValidationError) &&
                                empty($data->ValidationWarning) ?
                                true :
                                false
                            )];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * This function is used to update bulk edited assets
     */
    public static function updateBulkEditedAssets($request)
    {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            $BrandId = Brand::where('BrandName', $request['Brand'])->value('BrandId');
            $DepartmentId = Department::where(
                                ['DepartmentName' => $request['DepartmentName'],
                                'ClientId' => $clientId
                                ]
                            )->value('DepartmentId');
            if (!$DepartmentId){
                $DepartmentId = Department::where('DepartmentName', $request['DepartmentName'])->value('DepartmentId');
            }
            $TechGroupId = DB::table('TechGroup')->where(
                            'GroupName', $request['TechnologyGroup']
                            )->value('TechGroupId');
            $TechTypesId = DB::table('TechTypes')->where(
                            'TechType', $request['TechnologyType']
                            )->value('TechTypesId');
            $AddressBookId = AddressBook::join(
                                'LocationType as lt',
                                'lt.LocationTypeId',
                                '=',
                                'AddressBook.LocationTypeId'
                            )->where('LocationTypeName', $request['LocationTypeName'])
                            ->value('AddressBookId');
            $ActualPaymentCurrencyID = Currency::where(
                                        'CurrencyCode', $request['ActualPaymentCurrency'] ?? 'USD'
                                        )->value('CurrencyId');
            $BudgetCurrencyID = Currency::where(
                                'CurrencyCode', $request['BudgetPaymentCurrency'] ?? 'USD'
                                )->value('CurrencyId');
            $SupplierId = Company::where('CompanyName', $request['SupplierName'])->value('CompanyId');
            $PaymentPartnerId = Company::where('CompanyName', $request['PaymentPartnerName'])->value('CompanyId');
            $SupportPartnerId = Company::where('CompanyName', $request['SupportPartnerName'])->value('CompanyId');
            $ItemAssignedId = ItemAssigned::whereRaw(ItemAssigned::FULL_NAME_CONCAT,
                                [$request['AssignedName']]
                                )->value('ItemAssignedId');
            if (!$ItemAssignedId) {
                $UserId = User::whereRaw(
                            ItemAssigned::FULL_NAME_CONCAT, [$request['AssignedName']])
                            ->value('UserId');
            }
            $EmployeeId = ItemAssigned::whereRaw(
                            ItemAssigned::FULL_NAME_CONCAT, [$request['AssignedName']])
                            ->value('AssignedEmployeeId');
            $LifeCycleStatusId = DB::table('LifeCycleStatus')
                                ->where(['TechTypesId' => $TechTypesId, 'LifeCycleStatusName' => $request['Status']])
                                ->value('LifeCycleStatusId');
            $BrandProductId = DB::table('BrandProductMaster')
                                ->where('ProductId', $request['ModelProductName'])
                                ->value('BrandProductId');
            $CostTypeId = DB::table('CostType')->where('CostTypeName', $request['CostTypeName'])->value('CostTypeId');
            $PaymentPeriodId =  DB::table('PaymentPeriod')
                                ->where('PaymentPeriodName', $request['PaymentPeriod'])
                                ->value('PaymentPeriodId');
            $PaymentTypeId = DB::table('PaymentType')
                            ->where('PaymentTypeName', $request['PaymentType'])
                            ->value('PaymentTypeId');
            foreach ($request as $key => $value) {
                if (strpos($key, 'TechGroup_') === 0) {
                    $filteredKey = str_replace('TechGroup_', '', $key);
                    $TechAttributesId = TechAttributes::where('AttributeName', $filteredKey)->value('TechAttributesId');
                    $dynamicVariableName = 'DYNA_' . $TechAttributesId;
                    $request["{$dynamicVariableName}"] = $value;
                    unset($request[$filteredKey]);
                    unset($request[$key]);
                }
            }
            foreach ($request as $key => $value) {
                if (strpos($key, 'TechCost_') === 0) {
                    $filteredKey = str_replace('TechCost_', '', $key);
                    $TechAttributesId = CostAttributes::where('CostTypeAttributeName', $filteredKey)
                                        ->value('CostTypeAttributeId');
                    $dynamicVariableName = 'TECHDYNA_' . $TechAttributesId;
                    $request["{$dynamicVariableName}"] = $value;
                    unset($request[$filteredKey]);
                    unset($request[$key]);
                }
            }

            // Add new elements to the object data
            $elementsToAdd = [
                'ClientId' => auth('api')->user()->userClientLink->ClientId,
                'BrandId' => $BrandId,
                'DepartmentId' => $DepartmentId,
                'TechGroupId' => $TechGroupId,
                'TechTypesId' => $TechTypesId,
                'AddressBookId' => $AddressBookId,
                'ActualPaymentCurrencyID' => $ActualPaymentCurrencyID,
                'BudgetCurrencyID' => $BudgetCurrencyID,
                'SupplierId' => $SupplierId,
                'PaymentPartnerId' => $PaymentPartnerId,
                'SupportPartnerId' => $SupportPartnerId,
                'ItemAssignedId' => $ItemAssignedId,
                'UserId' => $UserId ?? null,
                'EmployeeId' => $EmployeeId,
                'LifeCycleStatusId' => $LifeCycleStatusId,
                'BrandProductId' => $BrandProductId,
                'OldBrandId' => $BrandId,
                'OldBrandProductId' => $BrandProductId,
                'CostTypeId' => $CostTypeId,
                'PaymentPeriodId' => $PaymentPeriodId,
                'PaymentTypeId' => $PaymentTypeId,
                'ItemTechDeleteDoc' => [],
                'ItemTechDocLink' => [],
                'OldCostTypeId' => $CostTypeId,
                'Type' => 'Update'
            ];

            $request = array_merge($request, $elementsToAdd);

            // Remove unused elements from the object data
            $elementsToRemove = [
                'Brand', 'PaymentPeriod', 'DepartmentName', 'TechnologyGroup',
                'TechnologyType', 'LocationTypeName', 'ActualPaymentCurrency',
                'BudgetPaymentCurrency', 'SupplierName', 'PaymentPartnerName',
                'SupportPartnerName', 'AssignedName', 'Status', 'ModelProductName',
                'Validation', 'ValidationError', 'ValidationWarning', 'isEdit',
                'CostTypeName', 'PaymentType', 'sharedWithSupplier', 'sharedWithSupport'
            ];
            $request = array_diff_key($request, array_flip($elementsToRemove));
            if (array_key_exists('Upload', $request)) {
                unset($request['Upload']);
            }
            $data = new Request($request);
            $response = self::createItemTech($data, $isBulkEdit = true);
            if ($response) {
                return $response;
            } else {
                return ['error' => 'Upload Failed'];
            }
        } catch (\Exception $e) {
            return ['error' => $e->getMessage()];
        }
    }
    public function getProgressBar($request)
    {
        try{
            $groupType = BrandProductMasterView::whereIn(
                            'BrandProductId', array_map(fn ($el) => $el['BrandProductId'], $request->Data)
                            )->select('GroupName', 'TechType')
                            ->groupByRaw('1,2')
                            ->get();
            return $groupType;
        }catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
}
