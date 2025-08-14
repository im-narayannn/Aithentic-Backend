<?php

namespace App\Services\v7;

use App\Events\v7\ExportFilesV7 as ExportFiles;
use App\Events\v7\ProductDataQueuedEventV7 as ProductDataQueuedEvent;
use App\Jobs\v7\AssetTriggerJobV7 as AssetTriggerJob;
use App\Jobs\v7\RemoveTechFilesV7 as RemoveTechFiles;
use App\Jobs\v7\TechAlertV7 as TechAlert;
use App\Jobs\v7\GetMemberAndPartnerForSharedAssetsV7 as GetMemberAndPartnerForSharedAssets;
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
use App\Models\Permission\ClientUserModulePermission;
use App\Models\User\UserRoleLink;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;
use App\Services\Traits\v7\ProductTrait;
use App\Services\Traits\v7\TechnologyTrait;
use App\Services\Traits\v8\CreateAssetTraits\CreateAssetTrait;

/**
 * @SuppressWarnings("php:S134","php:S112","php:S1448")
 */
class Technology
{

    use ProductTrait,TechnologyTrait, CreateAssetTrait;
    /**
     * @var object
     */
    public static $query;

    public static $query2;
    /**
     * @var object|null
     */
    protected $user;
    protected $role;
    protected $response;
    protected const UPDATE_TECH_CHART = 'updateTechChart: ';

    /**
     * @var
     */
    protected $execute;
    protected $companyAddressId;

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
	 * @var int
	 */
	protected static $bulkUlpoadAssetLimit = 1000;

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
        $this->Qr = new Qr;
    }

    // Get brands for dropdown golbal and user added
    public static function getBrands($request)
    {
        try {
            if ($request->All) {
                return DB::table('Brand')->select('BrandName', 'BrandId')
                    ->where('BrandStatus', ACTIVE)
                    ->when($request->LastBrandName, fn($q) => $q->where('BrandName', '>', $request->LastBrandName), fn($q) => $q->where('BrandId', '>', 0))
                    ->when($request->SearchInput, fn($q) => $q->where('BrandName', 'like', "%{$request->SearchInput}%"))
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
                        array_push(
                            $searchQueryArray,
                            [
                                "match_phrase_prefix" => [
                                    "BrandName" => $keyword
                                ]
                            ]
                        );
                    }
                } elseif ($request->SearchInput) {
                    array_push(
                        $searchQueryArray,
                        [
                            "match_phrase_prefix" => [
                                "BrandName" => $request->SearchInput
                            ]
                        ]
                    );
                }

                if ($request->filled('BrandId')) {
                    array_push(
                        $filterArray,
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
                    array_push(
                        $filterArray,
                        [
                            "term" =>  [
                                "TechGroupId" => $request->TechGroupId
                            ]
                        ]
                    );
                }

                if ($request->filled('TechTypesId')) {
                    array_push(
                        $filterArray,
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
            throw new \Exception($e);
        }
    }

    public static function viewBrands($request)
    {
        $userData = auth('api')->user();
        $userId = $userData->UserId;
        $userClient = UserClientLink::where('UserId', $userId)->get();
        $clientId = $userClient[0]->ClientId; //clientId

        $sort = getSorting($request->Sort, 'BrandId', 'desc');

        $brand_result = BrandView::when($request->filled('searchTerm'), function ($query) use ($request) {
            $query->where('BrandName', 'LIKE', "%{$request->searchTerm}%");
        })
            ->when(count($request->status) > 0, function ($q) use ($request) {
                $q->whereIn('BrandStatus', $request->status);
            })
            ->when(!$request->listAllBrands, function ($q) use ($clientId) {
                $q->where('ClientId', $clientId);
            })
            ->orderBy($sort['Column'], $sort['Value']);
        $perPageCount = $request->PerPage ? $request->PerPage : User::PAGE_COUNT_10;
        return $request->PerPage
            ? $brand_result->Paginate($perPageCount)
            : $brand_result->get();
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
            throw new \Exception($e->getMessage());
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
            throw new \Exception($e->getMessage());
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
            throw new \Exception($e->getMessage());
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
                ->when($req->filled('SearchInput'), fn($q) => $q->where('ab.Country', $req->SearchInput))
                ->where('BrandId', $req->BrandId)
                ->where('ClientBrandAddress.Status', '<>', 'Deleted')
                ->paginate(ClientBrandAddress::PAGE_COUNT)->toArray();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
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
            )['Address'];
            DB::commit();
            return $this->response;
        } catch (\Exception $e) {
            DB::rollBack();
            throw new \Exception($e->getMessage());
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
            throw new \Exception($e->getMessage());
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
                    throw new \Exception(__('message.cannot_edit_address'));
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
            throw new \Exception($e->getMessage());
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
            throw new \Exception($e->getMessage());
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
            if (!$exist->success) {
                return $exist;
            }
            // check for is companyname and domain exist.
            $company = $this->isCompanyExist($request);
            return ($company['domain'] > 0) ? $this->linkCompany($request) : $this->addNewBrandCompany($request);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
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
                'success' => false,
                'message' => 'Invalid BrandId parsed.',
                'response' => ['brandId' => $request->BrandId]
            ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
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
            throw new \Exception($e->getMessage());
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
                    $this->addCompanyNewDomain($domain, $brand, $company->CompanyId);
                }
            }
            return (object) [
                'success' => true,
                'message' => 'Brand Updated Successfully.',
                'response' => ['brandId' => $request->BrandId, 'companyId' => $company->CompanyId]
            ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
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
            throw new \Exception($e->getMessage());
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
                    'success' => true,
                    'message' => 'Brand created successfully.',
                    'response' => ['companyId' => $company->CompanyId, 'brandId' => $brand->BrandId]
                ];
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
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
            throw new \Exception($e->getMessage());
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
                'success' => true,
                'message' => $message,
                'response' =>  ['companyId' => $company[0]->CompanyId, 'brandId' => $brand->BrandId]
            ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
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
                ],
                [
                    'CompanyBrandStatus' => 'Active'
                ]
            );
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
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
            throw new \Exception($e->getMessage());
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
            throw new \Exception($e->getMessage());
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
                    ClientBrandDomain::updateOrCreate(
                        [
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
            throw new \Exception($e->getMessage());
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
            ], [
                'ClientId' => $this->client,
                'BrandStatus' => 'Active'
            ]);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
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
            throw new \Exception($e->getMessage());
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
            throw new \Exception($e->getMessage());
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
            throw new \Exception($e->getMessage());
        }
    }

    // fuzzy search for brand global list
    public static function searchingBrand($request)
    {
        try {
            $searchTerm = $request->get('searchTerm');
            return BrandView::where('BrandName', 'LIKE', "%{$searchTerm}%")->orderBy('BrandName', 'ASC')
                ->limit(BrandProductMasterView::PAGE_COUNT)
                ->get();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    // fuzzy search by exact brand name
    public static function searchingBrandByName($request)
    {
        try {
            $searchTerm = $request->get('searchTerm');
            return BrandView::where('BrandName', 'LIKE', $searchTerm)->orderBy('BrandName', 'ASC')->get();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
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
            throw new \Exception($e->getMessage());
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
            throw new \Exception($e->getMessage());
        }
    }

    // Get brand by ID
    public static function getBrandByID($request)
    {
        try {
            return BrandView::where('BrandID', $request->brand_id)->get();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    // Get products for dropdown
    public static function getBrandProducts($request)
    {
        try {
            if ($request->Paginate == 'Paginate') {
                $brand_products = BrandProductMasterView::where('ProductStatus', BrandProductMasterView::ACTIVE)
                    ->where('TechGroupStatus', '<>', BrandProductMasterView::DELETED)
                    ->when(
                        $request->SearchInput,
                        fn($q) => $q->where('ProductId', 'like', "%{$request->SearchInput}%")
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
            throw new \Exception($e->getMessage());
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
            throw new \Exception($e);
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
                $brandProductData = DB::table(BRAND_PRODUCT_MASTER_ALIAS)
                    ->join(TECHGROUP_ALIAS, 'tg.TechGroupId', '=', 'bpm.TechGroupId')
                    ->join(TECHTYPE_ALIAS, 'tt.TechTypesId', '=', 'bpm.TechTypesId')
                    ->join(BRAND_ALIAS, 'b.BrandId', '=', 'bpm.BrandId')
                    ->select(
                        BRANDPRODUCTALAISID,
                        BPM_COLUMNS,
                        'tg.GroupName',
                        'tt.TechType',
                        'b.BrandName',
                        'b.BrandStatus',
                        'tg.TechGroupStatus'
                    )->where('bpm.BrandProductId', $request->BrandProductId)->first();
                $eventType = 'update';
                event(new ProductDataQueuedEvent((array) $brandProductData, $eventType));
            }
            return $response;
        } catch (\Exception $e) {
            throw new \Exception($e);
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
            throw new \Exception($e);
        }
    }

    // view products add by specific user
    public static function viewProducts($req) //NOSONAR
    {
        try {
            $sort = getSorting($req->Sort, 'ProductId', 'asc');

            $user = auth('api')->user();
            $clientId = $user->userClientLink->ClientId;

            $userIds = findTeamMembers($clientId);

            $client = app('opensearch');

            $indexName = config('scout.opensearch.index');

            $searchInput = $req->filled('searchTerm') ? $req->searchTerm : null;
            $searchQueryArray = [];
            $clientIdSearchArray = [
                [
                    "term" => [
                        "ClientId" => $clientId
                    ]
                ],
                [
                    "terms" => [
                        "CreatedBy" => $userIds
                    ]
                ]
            ];

            if ($searchInput) {
                array_push(
                    $searchQueryArray, //NOSONAR
                    [
                        "term" => [
                            "ProductId.keyword" => [
                                "value" => $searchInput,
                                "boost" => 10
                            ]
                        ]
                    ],
                    [
                        "match_phrase" => [
                            "ProductId" => [
                                "query" => $searchInput,
                                "boost" => 5
                            ]
                        ]
                    ],
                    [
                        "match_phrase_prefix" => [
                            "ProductId.ngram" => [
                                "query" => $searchInput,
                                "boost" => 4
                            ]
                        ]
                    ],
                    [
                        "multi_match" => [
                            "query" => $searchInput,
                            "fields" => [
                                "ProductId^2",        //NOSONAR // Boosting ProductId field with a higher priority
                                "ProductDescription"
                            ],
                            "type" => "cross_fields",
                            "operator" => "AND",
                            "boost" => 3
                        ]
                    ],
                    [
                        "multi_match" => [
                            "query" => $searchInput,
                            "fields" => [
                                "ProductId^2",        // Boosting ProductId field with a higher priority
                                "ProductDescription"
                            ],
                            "type" => "most_fields",
                            "operator" => "OR",
                            "boost" => 2,
                            "fuzziness" => "Auto"
                        ]
                    ]
                );
            }
            $filterArray = [];

            if (count($req->status)) {
                array_push(
                    $filterArray, //NOSONAR
                    [
                        "terms" =>  [
                            "ProductStatus.keyword" => $req->status
                        ]
                    ]
                );
            } else {
                array_push(
                    $filterArray, //NOSONAR
                    [
                        "terms" =>  [
                            "ProductStatus.keyword" => [BrandProductMaster::ACTIVE, BrandProductMaster::INACTIVE]
                        ]
                    ]
                );
            }

            if (count($req->brandId)) {
                array_push(
                    $filterArray, //NOSONAR
                    [
                        "terms" =>  [
                            "BrandId" => $req->brandId
                        ]
                    ]
                );
            }

            if (count($req->techGroupId)) {
                array_push(
                    $filterArray, //NOSONAR
                    [
                        "terms" =>  [
                            "TechGroupId" => $req->techGroupId
                        ]
                    ]
                );
            }

            $from = ($req->page - 1) * $req->PerPage;
            if (count($searchQueryArray)) {
                $queryBody = [
                    'from' => $from, // Starting position for the search results
                    'size' => $req->PerPage, // Number of records to return per page
                    "query" =>  [
                        "bool" =>  [
                            // Filtering documents based on certain criteria
                            "filter" => $filterArray,
                            // Main bool clause to combine multiple should clauses
                            "must" => [
                                [
                                    "bool" => [
                                        "should" => $clientIdSearchArray,
                                        "minimum_should_match" => 1
                                    ]
                                ],
                                [
                                    "bool" => [
                                        "should" => $searchQueryArray,
                                        "minimum_should_match" => 1
                                    ]
                                ]
                            ]
                        ]
                    ],
                    "sort" => [
                        [
                            "_score" => [
                                "order" => "desc"
                            ]
                        ],
                        [
                            $sort['Column'] . ".keyword" => [   //NOSONAR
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
                    'size' => $req->PerPage, // Number of records to return per page
                    "query" =>  [
                        "bool" =>  [
                            // Filtering documents based on certain criteria
                            "filter" => $filterArray,
                            "should" => $clientIdSearchArray,
                            "minimum_should_match" => 1
                        ]
                    ],
                    "sort" => [
                        [
                            "_score" => [
                                "order" => "desc"
                            ]
                        ],
                        [
                            $sort['Column'] . ".keyword" => [
                                // Sorting documents based on a specific column and value
                                "order" => $sort['Value']
                            ]
                        ]
                    ],
                ];
            }
            $response = $client->search([
                'index' => $indexName,
                'body' => $queryBody
            ]);

            $data = [];

            if (!empty($response['hits']['hits'])) {
                foreach ($response['hits']['hits'] as $product) {
                    $itemCount = DB::table('ItemTech')->where('ClientId', '<>', $clientId)
                        ->where('ItemTechStatus', '<>', ItemTech::DELETED)
                        ->where('BrandProductId', $product['_source']['BrandProductId'])
                        ->count();
                    $product['_source']['IsUsed'] = $itemCount ? 1 : 0;
                    array_push($data, $product['_source']);
                }
            }
            return $data;
        } catch (\Exception $e) {
            throw new \Exception($e);
        }
    }

    /**
     *
     */
    public static function countProducts($req) //NOSONAR
    {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            $client = app('opensearch');
            $userIds = findTeamMembers($clientId);

            $indexName = config('scout.opensearch.index');

            $searchInput = $req->filled('searchTerm') ? $req->searchTerm : null;
            $searchQueryArray = [];

            $clientIdSearchArray = [
                [
                    "term" => [
                        "ClientId" => $clientId
                    ]
                ],
                [
                    "terms" => [
                        "CreatedBy" => $userIds
                    ]
                ]
            ];

            if ($searchInput) {
                array_push(
                    $searchQueryArray, //NOSONAR
                    [
                        "term" => [
                            "ProductId.keyword" => [
                                "value" => $searchInput,
                                "boost" => 10
                            ]
                        ]
                    ],
                    [
                        "match_phrase" => [
                            "ProductId" => [
                                "query" => $searchInput,
                                "boost" => 5
                            ]
                        ]
                    ],
                    [
                        "match_phrase_prefix" => [
                            "ProductId.ngram" => [
                                "query" => $searchInput,
                                "boost" => 4
                            ]
                        ]
                    ],
                    [
                        "multi_match" => [
                            "query" => $searchInput,
                            "fields" => [
                                "ProductId^2",        //NOSONAR // Boosting ProductId field with a higher priority
                                "ProductDescription"
                            ],
                            "type" => "cross_fields",
                            "operator" => "AND",
                            "boost" => 3
                        ]
                    ],
                    [
                        "multi_match" => [
                            "query" => $searchInput,
                            "fields" => [
                                "ProductId^2",        // Boosting ProductId field with a higher priority
                                "ProductDescription"
                            ],
                            "type" => "most_fields",
                            "operator" => "OR",
                            "boost" => 2,
                            "fuzziness" => "Auto"
                        ]
                    ]
                );
            }
            $filterArray = [];

            if (count($req->status)) {
                array_push(
                    $filterArray, //NOSONAR
                    [
                        "terms" =>  [
                            "ProductStatus.keyword" => $req->status
                        ]
                    ]
                );
            } else {
                array_push(
                    $filterArray, //NOSONAR
                    [
                        "terms" =>  [
                            "ProductStatus.keyword" => [BrandProductMaster::ACTIVE, BrandProductMaster::INACTIVE]
                        ]
                    ]
                );
            }

            if (count($req->brandId)) {
                array_push(
                    $filterArray, //NOSONAR
                    [
                        "terms" =>  [
                            "BrandId" => $req->brandId
                        ]
                    ]
                );
            }

            if (count($req->techGroupId)) {
                array_push(
                    $filterArray, //NOSONAR
                    [
                        "terms" =>  [
                            "TechGroupId" => $req->techGroupId
                        ]
                    ]
                );
            }

            if (count($searchQueryArray)) {
                $queryBody = [
                    "query" =>  [
                        "bool" =>  [
                            // Filtering documents based on certain criteria
                            "filter" => $filterArray,
                            // Main bool clause to combine multiple should clauses
                            "must" => [
                                [
                                    "bool" => [
                                        "should" => $clientIdSearchArray,
                                        "minimum_should_match" => 1
                                    ]
                                ],
                                [
                                    "bool" => [
                                        "should" => $searchQueryArray,
                                        "minimum_should_match" => 1
                                    ]
                                ]
                            ]
                        ]
                    ]
                ];
            } else {
                $queryBody = [
                    "query" =>  [
                        "bool" =>  [
                            // Filtering documents based on certain criteria
                            "filter" => $filterArray,
                            "should" => $clientIdSearchArray,
                            "minimum_should_match" => 1
                        ]
                    ]
                ];
            }
            $response = $client->count([
                'index' => $indexName,
                'body' => $queryBody
            ]);
            return $response['count'];
        } catch (\Exception $e) {
            throw new \Exception($e);
        }
    }

    // Public method to get TechGroups
    public static function getTechGroups($request)
    {
        try {
            if ($request->dropDown) {
                return self::getDropdownTechGroups($request);
            }

            return self::getNestedTechGroups($request);
        } catch (\Exception $e) {
            throw new \Exception($e);
        }
    }


    // Get nested tech groups (tree structure)
    private static function getNestedTechGroups($request)
    {
        $brandId = $request->BrandId;
        $techTypeId = $request->TechTypesId;

        $techGroups = self::getFilteredTechGroups($request);
        $parentTechGroups = $techGroups->where('ParentGroupName', '');
        $techGroupIds = $techGroups->pluck('TechGroupId')->toArray();

        $existingProducts = self::getAllProducts($brandId, $techTypeId, $techGroupIds)->toArray();

        // Group tech groups by their parent group name
        $groupsByParent = self::groupTechGroupsByParent($techGroups);

        return self::buildParentTechGroupsTree($request, $parentTechGroups, $groupsByParent, $existingProducts);
    }

    // Get tech groups for dropdown (simple view)
    private static function getDropdownTechGroups($request)
    {
        return DB::table('TechGroup')
            ->select('GroupName', 'TechGroupId')
            ->orderBy('GroupName', 'ASC')
            ->when($request->searchName, fn($q) => $q->where('GroupName', 'like', "%{$request->searchName}%"))
            ->paginate($request->PerPage ? $request->PerPage : User::PAGE_COUNT_10);
    }


    // Filter tech groups based on request parameters
    private static function getFilteredTechGroups($request)
    {
        return DB::table('v_screen_1')
            ->where(function ($query) use ($request) {
                if ($request->IsTechGroupDeleted) {
                    $query->where(function ($subQuery) use ($request) {
                        $subQuery->where('TechGroupId', $request->TechGroupId)
                            ->where('Status', '<>', ItemTech::ACTIVE);
                    })->orWhere('Status', 'Active');
                } else {
                    $query->where('Status', 'Active'); // Default filter
                }
            })
            ->orderBy(TECHNOLOGY_GROUPS, 'asc')
            ->get();
    }

    // Group tech groups by their parent group name
    private static function groupTechGroupsByParent($techGroups)
    {
        $groupsByParent = [];
        foreach ($techGroups as $group) {
            $group->children = []; // Initialize children array
            $groupsByParent[$group->ParentGroupName][] = $group;
        }
        return $groupsByParent;
    }

    // Build the tree structure for parent tech groups
    private static function buildParentTechGroupsTree($request, $parentTechGroups, $groupsByParent, $existingProducts)
    {
        $groupD = [];
        foreach ($parentTechGroups as $group) {
            $groupData = self::processGroupNode($request, $group, $groupsByParent, $existingProducts);
            if ($groupData) {
                if (array_key_exists('title', $groupData)) {
                    $groupD[] = $groupData;
                } else {
                    $groupD = array_merge($groupD, [...$groupData]);
                }
            }
        }
        return $groupD;
    }

    // Process an individual group node and build its tree
    private static function processGroupNode($request, $group, $groupsByParent, $existingProducts)
    {
        $groupData = [];
        $isProductCreated = in_array($group->{'TechGroupId'}, $existingProducts);

        if ($isProductCreated || (!$request->has('TechTypesId') && !$request->has('BrandId'))) {
            $groupData = [
                'title' => $group->{TECHNOLOGY_GROUPS},
                'key' => $group->{'TechGroupId'}
            ];
            $res = self::buildChildrenTree($request, $group, $groupsByParent, $existingProducts);
            $groupData['children'] = count($res) ? $res : [];
            $groupData['isLeaf'] = empty($groupData['children']);
        } else {
            $res = self::buildChildrenTree($request, $group, $groupsByParent, $existingProducts);
            $groupData = count($res) ? $res : null;
        }

        return $groupData;
    }

    // Recursive helper function to build children tree
    private static function buildChildrenTree($request, $group, &$groupsByParent, $existingProducts)
    {
        $children = $groupsByParent[$group->{TECHNOLOGY_GROUPS}] ?? [];
        $groupData = [];

        foreach ($children as $child) {
            $groupItem = self::processGroupNode($request, $child, $groupsByParent, $existingProducts);
            if ($groupItem) {
                if (array_key_exists('title', $groupItem)) {
                    $groupData[] = $groupItem;
                } else {
                    $groupData = array_merge($groupData, [...$groupItem]);
                }
            }
        }

        return $groupData;
    }

    // Fetch all active products for the provided tech group IDs
    private static function getAllProducts($brandId, $techTypeId, $techGroupIds)
    {
        $user = auth('api')->user();
        $clientId = $user->userClientLink->ClientId;
        $client = app('opensearch');
        $indexName = config('scout.opensearch.index');

        $filterArray = [
            ["terms" => ["ClientId" => [$clientId, ADMIN_CLIENT_ID]]],
            ["term" => ["ProductStatus.keyword" => "Active"]],
            ["terms" => ["TechGroupId" => $techGroupIds]]
        ];

        if ($brandId) {
            $filterArray[] = ["term" => ["BrandId" => $brandId]];
        }
        if ($techTypeId) {
            $filterArray[] = ["term" => ["TechTypesId" => $techTypeId]];
        }

        $queryBody = [
            "size" => 0,
            "query" => ["bool" => ["filter" => $filterArray]],
            "aggs" => [
                "unique_tech_group_ids" => [
                    "terms" => ["field" => "TechGroupId", "size" => 10000]
                ]
            ]
        ];

        $response = $client->search(['index' => $indexName, 'body' => $queryBody]);

        // Extract unique TechGroupId values from the aggregation result
        return collect($response['aggregations']['unique_tech_group_ids']['buckets'])->pluck('key');
    }

    // Get TechTypes
    public static function getTechTypes($request)
    {
        try {
            if ($request->TechGroupId || $request->BrandId) {
                return DB::table(TECHTYPE_ALIAS)
                    ->leftJoin(BRAND_PRODUCT_MASTER_ALIAS, 'bpm.TechTypesId', '=', 'tt.TechTypesId')
                    ->when($request->TechGroupId, fn($q) => $q->where('bpm.TechGroupId', $request->TechGroupId))
                    ->when($request->BrandId, fn($q) => $q->where('bpm.BrandId', $request->BrandId))
                    ->select('tt.TechType', 'tt.TechTypesId')
                    ->distinct()
                    ->orderBy('tt.TechType', 'asc')
                    ->get()->toArray();
            }
            return DB::table('TechTypes')->get();
        } catch (\Exception $e) {
            throw new \Exception($e);
        }
    }

    // add product
    public static function addUpdateProduct($request)
    {
        try {
            DB::beginTransaction();

            // authenticated user details
            $user = auth('api')->user();
            $userId = $user->UserId;
            $clientId = $user->userClientLink->ClientId;
            $eventType = 'insert';

            // Prepare brand product data
            $brandProductData = [
                "ClientId" => $clientId,
                "BrandId" => $request->get('BrandId'),
                "ProductId" => $request->get("ProductName"),
                "TechGroupId" => $request->get('TechGroupId'),
                "TechTypesId" => $request->get('TechTypesId'),
                "ProductDescription" => $request->get('ProductDescription'),
                "ProductFeatures" => $request->get('ProductFeatures'),
                "ProductStatus" => $request->get('ProductStatus'),
                "CreatedBy" => $userId,
                "UpdatedBy" => $userId
            ];

            // Check if Product already exists or not
            $existBrandProduct = retrieveBrandProduct($request->get("ProductName"), $request->get('BrandId'));

            if ($existBrandProduct) {
                $request->merge(['BrandProductId' => $existBrandProduct->BrandProductId, 'Isconverted' => false]);
            }

            $product = BrandProductMaster::find($request->BrandProductId);

            if ($product) {
                if ($clientId != ADMIN_CLIENT_ID) {
                    if (
                        $product->ProductStatus == BrandProductMaster::DELETED ||
                        $product->ClientId == $clientId
                    ) {
                        $brandProductId = BrandProductMaster::updateOrCreate(
                            ['BrandProductId' => $request->BrandProductId],
                            $brandProductData
                        );
                    } else {
                        $brandProductId = BrandProductMaster::updateOrCreate(
                            ['BrandProductId' => $request->BrandProductId],
                            ['ClientId' => '1', 'UpdatedBy' => $clientId]
                        );
                        $brandProductId->Isconverted = true;
                        $request->merge(['Isconverted' => true]);
                    }
                } else {
                    $brandProductData = array_filter($brandProductData, function ($key) {
                        return $key != 'ClientId';
                    }, ARRAY_FILTER_USE_KEY);
                    $brandProductId = BrandProductMaster::updateOrCreate(
                        ['BrandProductId' => $request->BrandProductId],
                        $brandProductData
                    );
                }

                $brandProductData = DB::table(BRAND_PRODUCT_MASTER_ALIAS)
                    ->join(TECHGROUP_ALIAS, 'tg.TechGroupId', '=', 'bpm.TechGroupId')
                    ->join(TECHTYPE_ALIAS, 'tt.TechTypesId', '=', 'bpm.TechTypesId')
                    ->join(BRAND_ALIAS, 'b.BrandId', '=', 'bpm.BrandId')
                    ->select(
                        BRANDPRODUCTALAISID,
                        BPM_COLUMNS,
                        'tg.GroupName',
                        'tt.TechType',
                        'b.BrandName',
                        'b.BrandStatus',
                        'tg.TechGroupStatus'
                    )->where('bpm.BrandProductId', $brandProductId->BrandProductId)
                    ->first();
                $eventType = 'update';
            } else {
                $request->merge(['Isconverted' => true]);
                $brandProductId = BrandProductMaster::create($brandProductData);

                // Perform the join to include columns from multiple related tables
                $brandProductData = DB::table(BRAND_PRODUCT_MASTER_ALIAS)
                    ->join(TECHGROUP_ALIAS, 'tg.TechGroupId', '=', 'bpm.TechGroupId')
                    ->join(TECHTYPE_ALIAS, 'tt.TechTypesId', '=', 'bpm.TechTypesId')
                    ->join(BRAND_ALIAS, 'b.BrandId', '=', 'bpm.BrandId')
                    ->select(
                        BRANDPRODUCTALAISID,
                        BPM_COLUMNS,
                        'tg.GroupName',
                        'tt.TechType',
                        'b.BrandName',
                        'b.BrandStatus',
                        'tg.TechGroupStatus'
                    )->where('bpm.BrandProductId', $brandProductId->BrandProductId)
                    ->first();
            }

            // //get itemTech data before update
            $updateItem = ItemTech::where('BrandProductId', $request->BrandProductId)
                ->leftJoin('TechCostItemTechLink', 'TechCostItemTechLink.ItemTechId', '=', 'ItemTech.ItemTechId')
                ->leftJoin('TechCost as tc', 'tc.TechCostId', '=', 'TechCostItemTechLink.TechCostId')
                ->selectRaw('tc.*, ItemTech.*')
                ->get();

            //update ItemTech Table to update technology detail
            self::updateItemTechTable($request);

            // find costtype according to selected techtype
            $costType = getCostType($request->TechTypesId);

            // find paymenttype according to selected costtype
            $paymentType = getPaymentType($costType->CostTypeId);

            // find paymentperiod according to selected paymenttype
            $paymentPeriod = getPaymentPeriod($paymentType->PaymentTypeId);

            // Update related tech cost details
            self::updateTechCostDetails($updateItem, $costType, $paymentType, $paymentPeriod);

            // Handle caching of group data
            self::cacheGroupData($request);

            // Update tech chart and trigger asset job
            self::updateTechChartAndTriggerJob($clientId);

            // Update the Item Tech Log table
            static::updateItemTechLog($updateItem, $request, $costType, $paymentType, $paymentPeriod);

            DB::commit();
            if ($request->has('isBulk') && $request->isBulk) {
                return (array) $brandProductData;
            } else {
                event(new ProductDataQueuedEvent((array) $brandProductData, $eventType));
                return $brandProductId;
            }
        } catch (\Exception $e) {
            DB::rollback();
            throw new \Exception($e->getMessage());
        }
    }
    //to update itemtech by updating product master
    public static function updateItemTechLog($updateItem, $request, $costType, $paymentType, $paymentPeriod)
    {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId; //clientId

            foreach ($updateItem as $updateItemTech) {
                $lifeCycleStatus = $updateItemTech->LifeCycleStatusId;
                $attributes = [];
                if ($request->TechGroupId != $updateItemTech->TechGroupId) {
                    $attributes['TechGroup'] = [
                        DB::table('TechGroup')->where('TechGroupId', $request->TechGroupId)->first()->GroupName,
                        DB::table('TechGroup')->where('TechGroupId', $updateItemTech->TechGroupId)->first()->GroupName
                    ];
                }
                if ($request->TechTypesId != $updateItemTech->TechTypesId) {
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
                if ($updateItemTech->CostTypeId && $costType->CostTypeId != $updateItemTech->CostTypeId) {
                    $attributes['CostType'] = [
                        DB::table('CostType')->where('CostTypeId', $updateItemTech->CostTypeId)->first()->CostTypeName,
                        $costType->CostTypeName
                    ];
                }
                if ($updateItemTech->PaymentTypeId && $paymentType->PaymentTypeId != $updateItemTech->PaymentTypeId) {
                    $attributes['PaymentType'] = [
                        DB::table('PaymentType')->where('PaymentTypeId', $updateItemTech->PaymentTypeId)
                            ->first()
                            ->PaymentTypeName,
                        $paymentType->PaymentTypeName
                    ];
                }
                if (
                    $updateItemTech->PaymentPeriodId &&
                    $paymentPeriod->PaymentPeriodId != $updateItemTech->PaymentPeriodId
                ) {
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
                        'ClientId' => $clientId,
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
            throw new \Exception($e);
        }
    }

    // get product by id
    public static function getProductById($request)
    {
        try {
            $userDetails = auth('api')->user();
            $user_id = $userDetails->UserId;
            $userClient = UserClientLink::where('UserId', $user_id)->get();
            $clientId = $userClient[0]->ClientId; //clientId
            return BrandProductMasterView::where('BrandProductId', $request->get('BrandProductId'))
                ->where('ClientId', $clientId)
                ->get();
        } catch (\Exception $e) {
            throw new \Exception($e);
        }
    }

    public static function getProductsListDropdown($req)
    {
        try {
            $user = auth('api')->user();
            $clientId = $user->userClientLink->ClientId;

            if ($req->filled('BrandProductId')) {
                $responseData = new \stdClass;
                $data[] = DB::table('BrandProductMaster as bpm')->join('Brand as b', 'b.BrandId', '=', 'bpm.BrandId')
                            ->join('TechTypes as tt', 'tt.TechTypesId', '=', 'bpm.TechTypesId')
                            ->join('TechGroup as tg', 'tg.TechGroupId', '=', 'bpm.TechGroupId')
                            ->select(
                                'bpm.*',
                                'b.BrandName',
                                'tt.TechType',
                                'tg.GroupName',
                                'tg.TechGroupStatus'
                            )
                            ->where('BrandProductId', $req->BrandProductId)->first();
                $responseData->data = $data;
                $responseData->total = count($data);
                return $responseData;
            }

            $searchQuery = self::buildSearchQuery($req);
            $filterArray = self::buildFilters($req, $clientId);

            $from = ($req->Page - 1) * $req->Records;
            $filteredSort = self::getFilteredSort($req);

            $queryBody = self::buildQueryBody($filterArray, $searchQuery, $req->Records, $from, $filteredSort);

            $client = app('opensearch');
            $indexName = config('scout.opensearch.index');

            $response = $client->search([
                'index' => $indexName,
                'body' => $queryBody
            ]);

            $totalCount = self::getTotalCount($client, $indexName, $queryBody);

            return self::formatResponse($response, $totalCount);
        } catch (\Exception $e) {
            throw new \Exception($e);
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
                    'UnitOfMeasure'
                )
                ->where('GroupName', $req->GroupName)->where('TechType', $req->TechType)
                ->where('Status', User::ACTIVE)
                ->orderBy('DisplayOrder', 'ASC')
                ->orderBy('Name', 'ASC');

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
                    ->where('TechAttributesStatus', User::ACTIVE);
            }
            // get all preset attributes for techtype and get
            // only those which does not exists in createdattribute ids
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
                    'UnitOfMeasure'
                )
                ->where('GroupName', 'TechTypAttributes')
                ->whereNotIn('TechAttributeId', $createdAttrsIds)
                ->where('TechType', $req->TechType)
                ->where('Status', User::ACTIVE)
                ->when(isset($data), fn($q) => $q->union($data))
                ->orderBy('DisplayOrder', 'ASC')
                ->orderBy('Name', 'ASC')
                ->get();


            //merge both preset and created attributes
            $res = $defaultAttrs->merge($createdAttrs->get())->unique('TechAttributeId');
            foreach ($res as $attr) {
                if ($attr->Type == 'DropDown') {
                    $attr->ValueList = explode("|", $attr->ValueList);
                }
            }
            $nonAttributes = []; // this array will be used in bulk edit technology
            if (property_exists($req, 'BulkEdit') && $req->BulkEdit) {
                $nonAttributes = TechAttributes::whereNotIn(
                    'TechAttributesId',
                    $res->pluck('TechAttributeId')->toArray()
                )->where(
                    'TechAttributesStatus',
                    ItemTech::ACTIVE
                )->leftJoin('ItemTechAttributes as itr', function ($q) use ($req) {
                    $q->on('itr.AttributeId', 'TechAttributes.TechAttributesId')
                        ->where('ItemTechId', $req->ItemTechId);
                })->selectRaw('TechAttributesId as TechAttributeId,
                                        AttributeName as Name,
                                        DataType as Type,
                                        IsMandatory as Mandatory,
                                        TechAttributesStatus as Status,
                                        max_length as maxlength,
                                        TechAttributes.UnitOfMeasure as UnitOfMeasure,
                                        itr.TechAttributeValue as ValueList
                                    ')->get()->map(function ($q) {
                    if (!$q->ValueList) {
                        $q->Name = '[' . $q->Name . ']';
                    }
                    return $q;
                });
                $res = $res->merge($nonAttributes);
            }
            return $res;
        } catch (\Exception $e) {
            throw new \Exception($e);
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
                ->where('LifeCycleStatus', User::ACTIVE)
                ->where('TechTypesId', $req->TechTypesId)
                ->orderBy('LifeCycleStatusName')
                ->get();
        } catch (\Exception $e) {
            throw new \Exception($e);
        }
    }

    private static function getAttributeAcceptedValues($attributeId, $type, $name = null, $value = null)
    {
        try {
            return getAttributeAccepted($attributeId, $type, $name, $value);
        } catch (\Exception $e) {
            throw new \Exception($e);
        }
    }

    private static function getLifeCycleListStatus($techTypeId)
    {
        try {
            $statuses = DB::table('LifeCycleStatus')->select('LifeCycleStatusName')
                ->where('LifeCycleStatus', User::ACTIVE)
                ->where('TechTypesId', $techTypeId)
                ->get();
            $list = [];
            foreach ($statuses as $status) {
                $list[] = $status->LifeCycleStatusName;
            }
            return $list;
        } catch (\Exception $e) {
            throw new \Exception($e);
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
            throw new \Exception($e);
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
                ->whereIn('UserStatus', [
                    User::ACTIVE,
                    User::INVITED
                ])
                ->where(function ($q) use ($req) {
                    $q->whereRaw("concat(FirstName,' ',LastName) = ?", [$req->SearchInput])
                        ->orWhere("EmployeeId", $req->SearchInput);
                })
                ->select(DB::raw("concat(FirstName,' ',LastName) as AssignTo, EmployeeId as AssignId"))
                ->union($assignees)->get();
        } catch (\Exception $e) {
            throw new \Exception($e);
        }
    }

    /**
     * get team members + new assignees created in itemassigned table
     * fetch data from users, userclientlink and itemassigned table
     */
    public static function getTeamMembersAndAssignees($request)
    {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            $searchTerm = $request->input('SearchInput');

            // Fetch team member and assignee IDs
            $teamMemberIds = self::getTeamMemberIds($clientId);
            $allAssignees = self::getAllAssignees($clientId);

            // Remove assignees from team members
            $teamMemberIds = array_diff($teamMemberIds, $allAssignees);

            // Fetch active assignees and team members queries
            $activeAssigneesQuery = self::getActiveAssigneesQuery($clientId, $searchTerm);
            $teamMembersQuery = self::getTeamMembersQuery($teamMemberIds, $searchTerm);

            // Combine both queries
            $combinedQuery = $teamMembersQuery->union($activeAssigneesQuery)->orderBy('AssignTo', 'asc');

            // Return paginated or non-paginated results
            return self::handlePagination($combinedQuery, $request, $searchTerm);
        } catch (\Exception $e) {
            throw new \Exception($e); //NOSONAR
        }
    }

    private static function getTeamMemberIds($clientId)
    {
        return UserClientLink::where('ClientId', $clientId)->pluck('UserId')->toArray();
    }

    private static function getAllAssignees($clientId)
    {
        return DB::table('ItemAssigned')->where('ClientId', $clientId)->pluck('UserId')->toArray();
    }

    private static function getActiveAssigneesQuery($clientId, $searchTerm)
    {
        return DB::table('ItemAssigned as ia')
            ->where('ia.ClientId', $clientId)
            ->leftJoin(USER_TABLE_ALIAS, 'u.UserId', '=', 'ia.UserId')
            ->select(DB::raw(
                "(CASE WHEN u.FirstName IS NULL THEN CONCAT(ia.FirstName, ' ', IFNULL(ia.LastName, ''))
                    ELSE CONCAT(u.FirstName, ' ', IFNULL(u.LastName, '')) END) as AssignTo,
                (CASE WHEN ia.AssignedEmployeeId IS NULL THEN EmployeeId ELSE ia.AssignedEmployeeId END) as AssignId,
                u.UserId, ia.ItemAssignedId"
            ))
            ->where('ia.ItemAssignedStatus', ACTIVE)
            ->where(fn($q) => $q->whereNull('u.UserStatus')
                ->orWhere(fn($q) => $q->whereNotNull('u.UserStatus')
                    ->where('u.UserStatus', ACTIVE)))
            ->where(function ($query) use ($searchTerm) {
                if ($searchTerm) {
                    $query->where(DB::raw("CONCAT(u.FirstName, ' ', IFNULL(u.LastName, ''))"), 'LIKE', "%$searchTerm%")
                        ->orWhere(DB::raw("CONCAT(ia.FirstName, ' ', IFNULL(ia.LastName, ''))"), 'LIKE', "%$searchTerm%");
                }
            });
    }

    private static function getTeamMembersQuery($teamMemberIds, $searchTerm)
    {
        return DB::table('User')
            ->whereIn('UserId', $teamMemberIds)
            ->where('UserStatus', User::ACTIVE)
            ->select(DB::raw(
                "CONCAT(FirstName, ' ', IFNULL(LastName, '')) as AssignTo,
                EmployeeId as AssignId,
                UserId, '' as ItemAssignedId"
            ))
            ->where(function ($query) use ($searchTerm) {
                if ($searchTerm) {
                    $query->where(DB::raw("CONCAT(FirstName, ' ', IFNULL(LastName, ''))"), 'LIKE', "%$searchTerm%");
                }
            });
    }

    private static function handlePagination($combinedQuery, $request, $searchTerm)
    {
        if ($request->has('Paginate') && json_decode($request->Paginate)) {
            $paginationCount = $request->PerPage ? $request->PerPage : DROPDOWN_PAGE_COUNT;
            $page = $request->Page ? $request->Page : 1;
            $offset = ($page - 1) * $paginationCount;

            $results = $combinedQuery->skip($offset)->take($paginationCount)->get();

            // Handle SelectedId
            $selectedId = $request->has('SelectedId') ? $request->SelectedId : null;

            if ($page == 1 && $selectedId && !in_array($selectedId, $results->pluck('ItemAssignedId')->toArray())) {
                $selectedRecord = self::getSelectedRecord($selectedId, $searchTerm);
                if ($selectedRecord) {
                    $results->prepend($selectedRecord);
                }
            }

            return $results;
        }

        return $combinedQuery->get();
    }

    private static function getSelectedRecord($selectedId, $searchTerm)
    {
        return DB::table('ItemAssigned as ia')
            ->where('ia.ItemAssignedId', $selectedId)
            ->leftJoin(USER_TABLE_ALIAS, 'u.UserId', '=', 'ia.UserId')
            ->select(DB::raw(
                "(CASE WHEN u.FirstName IS NULL THEN CONCAT(ia.FirstName, ' ', IFNULL(ia.LastName, ''))
                    ELSE CONCAT(u.FirstName, ' ', IFNULL(u.LastName, '')) END) as AssignTo,
                (CASE WHEN ia.AssignedEmployeeId IS NULL THEN EmployeeId ELSE ia.AssignedEmployeeId END) as AssignId,
                u.UserId, ia.ItemAssignedId"
            ))
            ->where(function ($query) use ($searchTerm) {
                if ($searchTerm) {
                    $query->where(DB::raw("CONCAT(u.FirstName, ' ', IFNULL(u.LastName, ''))"), 'LIKE', "%$searchTerm%")
                        ->orWhere(DB::raw("CONCAT(ia.FirstName, ' ', IFNULL(ia.LastName, ''))"), 'LIKE', "%$searchTerm%");
                }
            })->first();
    }

    /**
     * get supplier from view v_Partner
     * list only 20 partners at a time in list
     */
    public static function getSupplier($request)
    {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;

            // Base query for fetching suppliers
            $query = DB::table(PARTNER_ALIAS)
                ->join(COMPANY_ALIAS, 'c.CompanyId', '=', 'p.CompanyId')
                ->select(PARTNER_ID_ALIAS, PARTNERNAME_ALIAS)
                ->distinct()
                ->where('p.RoleId', ClientRole::SUPPLIER)
                ->where('p.Status', User::ACTIVE)
                ->whereIn('c.CompanyStatus', [
                    Company::ACTIVE,
                    Company::INACTIVE,
                    Company::INVITED,
                ])
                ->when($request->filled('SearchInput'), function ($q) use ($request) {
                    $q->where('c.CompanyName', 'LIKE', "%{$request->SearchInput}%");
                })
                ->where(function ($q) use ($clientId) {
                    $q->where('p.ClientId', $clientId)->orWhere('p.ClientId', BrandProductMasterView::ADMIN);
                })
                ->orderBy('c.CompanyName');

            // Get the selected ID if provided
            $selectedId = $request->has('SelectedId') ? $request->SelectedId : null;

            // Pagination Logic
            if ($request->has('Paginate') && json_decode($request->Paginate)) {
                $paginationCount = $request->PerPage ? $request->PerPage : DROPDOWN_PAGE_COUNT;
                $page = $request->Page ? $request->Page : 1;
                $offset = ($page - 1) * $paginationCount;

                // Get paginated results
                $results = $query->skip($offset)->take($paginationCount)->get();

                // If a selected ID is provided and it's not in the current page's results, prepend it
                if ($selectedId && !in_array($selectedId, $results->pluck('PartnerId')->toArray())) {
                    $selectedRecord = DB::table(PARTNER_ALIAS)
                        ->join(COMPANY_ALIAS, 'c.CompanyId', '=', 'p.CompanyId')
                        ->select(PARTNER_ID_ALIAS, PARTNERNAME_ALIAS)
                        ->when($request->filled('SearchInput'), function ($q) use ($request) {
                            $q->where('c.CompanyName', 'LIKE', "%{$request->SearchInput}%");
                        })
                        ->where('p.RoleId', ClientRole::SUPPLIER)
                        ->where('p.CompanyId', $selectedId)
                        ->first();

                    if ($selectedRecord) {
                        // Prepend the selected record to the results
                        $results->prepend($selectedRecord);
                    }
                }

                return $results;
            } else {
                // If no pagination, return all results
                return $query->get();
            }
        } catch (\Exception $e) {
            throw new \Exception($e);
        }
    }

    /**
     * get support partner from view v_Partner
     * list only 20 partners at a time in list
     */
    public static function getSupportPartner($request)
    {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            $query = DB::table(PARTNER_ALIAS)
                ->join(COMPANY_ALIAS, 'c.CompanyId', '=', 'p.CompanyId')
                ->select(PARTNER_ID_ALIAS, PARTNERNAME_ALIAS)
                ->distinct()
                ->where('p.RoleId', ClientRole::SUPPORTPARTNER)
                ->where('p.Status', User::ACTIVE)
                ->whereIn('c.CompanyStatus', [
                    Company::ACTIVE,
                    Company::INACTIVE,
                    Company::INVITED,
                ])
                ->when($request->filled('SearchInput'), function ($q) use ($request) {
                    $q->where('c.CompanyName', 'LIKE', "%{$request->SearchInput}%");
                })
                ->where(function ($q) use ($clientId) {
                    $q->where('p.ClientId', $clientId)->orWhere('p.ClientId', BrandProductMasterView::ADMIN);
                })->orderBy('c.CompanyName');

            // Get the selected ID if provided
            $selectedId = $request->has('SelectedId') ? $request->SelectedId : null;

            // Pagination Logic
            if ($request->has('Paginate') && json_decode($request->Paginate)) {
                $paginationCount = $request->PerPage ? $request->PerPage : DROPDOWN_PAGE_COUNT;
                $page = $request->Page ? $request->Page : 1;
                $offset = ($page - 1) * $paginationCount;

                // Get paginated results
                $results = $query->skip($offset)->take($paginationCount)->get();

                // If a selected ID is provided and it's not in the current page's results, prepend it
                if ($selectedId && !in_array($selectedId, $results->pluck('PartnerId')->toArray())) {
                    $selectedRecord = DB::table(PARTNER_ALIAS)
                        ->join(COMPANY_ALIAS, 'c.CompanyId', '=', 'p.CompanyId')
                        ->select(PARTNER_ID_ALIAS, PARTNERNAME_ALIAS)
                        ->when($request->filled('SearchInput'), function ($q) use ($request) {
                            $q->where('c.CompanyName', 'LIKE', "%{$request->SearchInput}%");
                        })
                        ->where('p.RoleId', ClientRole::SUPPORTPARTNER)
                        ->where('p.CompanyId', $selectedId)
                        ->first();

                    if ($selectedRecord) {
                        // Prepend the selected record to the results
                        $results->prepend($selectedRecord);
                    }
                }

                return $results;
            } else {
                // If no pagination, return all results
                return $query->get();
            }
        } catch (\Exception $e) {
            throw new \Exception($e);
        }
    }

    /**
     * add technology
     * insert data in itemtech table
     */
    public static function createItemTech($req, $isBulkEdit=null, $isBulkUpload=null) //NOSONAR
    {
        try {
            return self::createOrUpdateItemTech($req, $isBulkEdit, $isBulkUpload);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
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
    ) {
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

                if (
                    array_key_exists('SupportPartnerId', $arr) &&
                    $oldData->SupportPartnerId != $arr['SupportPartnerId']
                ) {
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

                if (
                    array_key_exists('SupportPartnerId', $arr) &&
                    $oldData->SupportPartnerId != $arr['SupportPartnerId']
                ) {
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
                    $itemTechId,
                    Contract::ENDUSER_TO_SUPPLIER
                );
                $supportPartner = checkItemSharedInContract(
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
            throw new \Exception($e->getMessage());
        }
    }

    // get date in format: 2021-05-26T18:30:00.000Z
    // return Y-m-d
    public static function changeDateFormat($value, $format = null)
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
            throw new \Exception($e);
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
                $file->storeAs('TechnologyDocs/' . generateClientFolderName(), $fileName, S3_PRIVATE_BUCKET);
                $oldNewFileName = array();
                $oldNewFileName['ItemTechId'] = $req->ItemTechId;
                $oldNewFileName['DocumentBucketKey'] = $fileName;
                $oldNewFileName['DocumentOriginalName'] = $file->getClientOriginalName();
                $oldNewFileName['DocumentLink'] = Storage::disk(S3_PRIVATE_BUCKET)
                    ->temporaryUrl(
                        'TechnologyDocs/'
                            . generateClientFolderName() .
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
                            !$req->has('AssetDiscoverySoftwareFromCommand') &&
                                !$req->has('UI') ? auth('api')->user()->UserId : $req->UserId,
                            $contract->ClientIdTo,
                            $req->ItemTechId
                        );
                    }
                }
                // Emit socket for all team members:-
                GetMemberAndPartnerForSharedAssets::dispatch(
                    !$req->has('AssetDiscoverySoftwareFromCommand') &&
                        !$req->has('UI') ? auth('api')->user()->UserId : $req->UserId,
                    !$req->has('AssetDiscoverySoftwareFromCommand') &&
                        !$req->has('UI') ? auth('api')->user()->userClientLink->ClientId
                        : $req->ClientId,
                    $req->ItemTechId
                );
            }
            return $fileNames;
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    /**
     * display all tech added by logged in client
     *  @SuppressWarnings("php:S3776")
     */
    public static function getAddedTechListing($req, $itemIds)
    {
        try {
            self::$query  = DB::table(
                DB::raw("(
                    select
                        distinct
                        `it`.`ClientId` AS `ClientId`,
                        `it`.`ItemTechId` AS `ItemTechId`,
                        `it`.`GroupName` AS `Item`,
                        `it`.`BrandName` AS `Brand`,
                        `it`.`DepartmentName` AS `Department`,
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
                        COALESCE(`ai`.`TAG`, `ip`.`TAG`, `snmp`.`TAG`, `ai1`.`TAG`) AS `Agent`
                        from ((((((((((((`v_ItemTech` `it`
                            join `BrandProductMaster` `mas`
                                on((`it`.`BrandProductId` = `mas`.`BrandProductId`))))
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
                                select
                                    EntityId,
                                    ItemTechId,
                                    DataSourceId,
                                    MatchedAssetsStatus,
                                    row_number() OVER (PARTITION BY ItemTechId ORDER BY UpdatedAt DESC)  AS `rn`
                                from
                                    MatchedAssets
                            ) `ma`
                            on(((`ma`.`ItemTechId` = `it`.`ItemTechId`)
                                    and (`ma`.`MatchedAssetsStatus` = 'Active')
                                    and (`ma`.`rn` = 1))))
                            left join " . config('database.connections.mysql_internal_ocs.database') .
                    ".`ip_discovery` `ip`
                                on(`ma`.`EntityId` = `ip`.`ID`) and (`ma`.`DataSourceId` = 2))
                            left join " . config('database.connections.mysql_internal_ocs.database') .
                    ".`snmp_data` `snmp`
                                on(`ma`.`EntityId` = `snmp`.`ID`) and (`ma`.`DataSourceId` = 3))
                            left join " . config('database.connections.mysql_ocs.database') .
                    ".`software` `s`
                                on(`ma`.`EntityId` = `s`.`ID`) and (`ma`.`DataSourceId` = 4))
                            left join " . config('database.connections.mysql_ocs.database') .
                    ".`accountinfo` `ai1`
                                on(`ai1`.`HARDWARE_ID` = `s`.`HARDWARE_ID`) and (`ma`.`DataSourceId` = 4))
                            left join " . config('database.connections.mysql_ocs.database') .
                    ".`accountinfo` `ai`
                                on(`ma`.`EntityId` = `ai`.`HARDWARE_ID`) and (`ma`.`DataSourceId` = 1)
                                order by `it`.`ItemTechId`) as vd")
            )->select(
                'vd.ClientId',
                'vd.ItemTechId',
                'vd.Item',
                'vd.Brand',
                'vd.ProductDescription',
                'vd.EndOfLife',
                'tc.RenewalDate',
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
            )->groupByRaw('1,2,3,5,6,7,8,9,10,11,12,13,14,15,16,17,18,19');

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
             throw new Exception($e->getMessage());
        }
    }

    private static function checkforLinkAssets($assetId)
    {
        try {
            $childCount = ItemTechHierarchy::where('ItemTechParentId', $assetId)
                ->where('ItemTechHierarchyStatus', '<>', ItemTech::DELETED)
                ->where('ItemTechChildId', '!=', null)
                ->get()->count();
            $parentCount  = ItemTechHierarchy::where('ItemTechChildId', $assetId)
                ->where('ItemTechHierarchyStatus', '<>', ItemTech::DELETED)
                ->where('ItemTechParentId', '!=', null)
                ->get()->count();
            if ($parentCount > 0 || $childCount > 0) {
                return true;
            }

            return false;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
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
                ]
            )->first();
            return self::$query->leftJoin('TechCostItemTechLink as tci', 'tci.ItemTechId', '=', 'vd.ItemTechId')
                ->leftJoin('TechCost as tc', 'tci.TechCostId', '=', 'tc.TechCostId')
                ->leftJoin('v_ItemTechAttributes as ita', function ($join) {
                    $join->on('ita.ItemTechId', '=', 'vd.ItemTechId')
                        ->whereIn('ita.AttributeName', ['Product Version', TechAttributes::COMPUTER_HOSTNAME]);
                })
                ->when($req->ItemTechStatus, fn($q) => $q->whereNotIn('vd.ItemTechStatus', $req->ItemTechStatus))
                ->when(
                    count($itemIds) > 0,
                    fn($q) => $q->whereIn('vd.ItemTechId', array_keys((array)$itemIds)),
                    fn($q) => $q->when(
                        $clientId != ADMIN_CLIENT_ID ||
                            !$permission ||
                            (
                                $permission &&
                                $permission->Access != ClientUserModulePermission::ACTION
                            ),
                        fn($q) => $q->where('vd.ClientId', $clientId)
                    )
                )
                ->when(
                    property_exists($req, 'ItemTechId'),
                    fn($q) => $q->where('vd.ItemTechId', $req->ItemTechId)
                )
                ->when(
                    property_exists($req, 'SearchInput'),
                    fn($q) => $q->where(fn($q) => $q->where('Brand', 'like', "%{$req->SearchInput}%")
                        ->orWhere('vd.ProductId', 'like', "%{$req->SearchInput}%")
                        ->orWhere('AssignID', 'like', "%{$req->SearchInput}%")
                        ->orWhere('AssetId', 'like', "%{$req->SearchInput}%")
                        ->orWhere('vd.ProductDescription', 'like', "%{$req->SearchInput}%")
                        ->orWhere('vd.TechAttributeValue', 'like', "%{$req->SearchInput}%")
                        ->orWhere('ita.TechAttributeValue', 'like', "%{$req->SearchInput}%"))
                )
                // searchItemAssignedId is used to fetch data for particular Assign with ItemAssignId
                ->when($searchItemAssignedId != '', fn($q) => $q->where('ItemAssignedId', $searchItemAssignedId))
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
                            explode(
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
                            $req->UserId
                        )->first()->RoleId === UserRole::ASSET_USER,
                    fn($q) => $q->where(
                        'ItemAssignedUserId',
                        $req->UserId
                    )
                )
                ->when(
                    property_exists($req, 'ParentOrChildId'),
                    fn($q) => $q->where('vd.ItemTechId', '<>', $req->ParentOrChildId)
                        ->whereNotIn(
                            'vd.ItemTechId',
                            DB::table('ItemTechHierarchy')
                                ->where('ItemTechParentId', $req->ParentOrChildId)
                                ->where('ItemTechHierarchyStatus', '<>', ItemTech::DELETED)
                                ->pluck('ItemTechChildId')
                                ->toArray()
                        )
                        ->whereNotIn(
                            'vd.ItemTechId',
                            DB::table('ItemTechHierarchy')
                                ->where('ItemTechChildId', $req->ParentOrChildId)
                                ->where('ItemTechHierarchyStatus', '<>', ItemTech::DELETED)
                                ->pluck('ItemTechParentId')
                                ->filter(fn($q) => $q != null)
                                ->toArray()
                        )
                )
                ->when(
                    property_exists($req, 'TechTypes') &&
                        count($req->TechTypes) > 0,
                    fn($q) => $q->whereIn('vd.TechType', $req->TechTypes)
                )
                ->when(
                    (
                        property_exists($req, 'Export') &&
                        $req->Export && $req->All
                    ) ||
                        (!property_exists($req, 'Export')),
                    fn($q) => $q->orderBy($sort['Column'], $sort['Value']),
                    fn($q) => $q->orderBy('Brand', 'asc')
                )
                ->when(
                    property_exists($req, 'Suppliers') &&
                        count($req->Suppliers) > 0,
                    fn($q) => $q->whereIn('vd.SupplierName', $req->Suppliers)
                )
                ->when($req->Manufacturer && count($req->Manufacturer) > 0, function ($q) use ($req) {
                    $brands = Company::whereIn('CompanyName', $req->Manufacturer)
                        ->join('CompanyBrand as cb', 'cb.CompanyId', '=', 'Company.CompanyId')
                        ->join(BRAND_ALIAS, 'b.BrandId', '=', 'cb.BrandId')
                        ->pluck('b.BrandName')
                        ->toArray();
                    $q->whereIn('Brand', $brands);
                })->when(
                    property_exists($req, 'SupportPartners') &&
                        count($req->SupportPartners) > 0,
                    fn($q) => $q->whereIn('SupportPartnerName', $req->SupportPartners)
                )
                ->when(
                    property_exists($req, 'LocationNames') &&
                        count($req->LocationNames) > 0,
                    fn($q) => $q->whereIn('LocationName', $req->LocationNames)
                )
                ->when(
                    property_exists($req, 'BrandNames') &&
                        count($req->BrandNames) > 0,
                    fn($q) => $q->whereIn('vd.Brand', $req->BrandNames)
                )->when(
                    property_exists($req, 'DepartmentNames') &&
                        count($req->DepartmentNames) > 0,
                    fn($q) => $q->whereIn('vd.Department', $req->DepartmentNames)
                )->when(
                    property_exists($req, 'StatusNames') &&
                        count($req->StatusNames) > 0 &&
                        property_exists($req, 'isRemovedAssets') &&
                        !$req->isRemovedAssets,
                    fn($q) => $q->whereIn('vd.Status', $req->StatusNames)
                )
                ->when(
                    property_exists($req, 'StatusNames') &&
                        count($req->StatusNames) > 0 &&
                        property_exists($req, 'isRemovedAssets') &&
                        $req->isRemovedAssets,
                    fn($q) => $q->whereIn(
                        DB::raw(
                            "CASE WHEN vd.ItemTechStatus = 'Deleted'
                        THEN 'Removed'
                        ELSE vd.ItemTechStatus
                        END"
                        ),
                        $req->StatusNames
                    )
                )
                ->when(
                    property_exists($req, 'Year') &&
                        $req->Year,
                    fn($q) => $q->whereYear('PurchaseDt', $req->Year)
                )
                ->when(
                    property_exists($req, 'Shared')
                        && $req->Shared,
                    fn($q) => $q->whereIn('vd.ItemTechId', $req->SharedItemTechId)
                )
                ->when(property_exists($req, 'WithoutBudget') && $req->WithoutBudget, fn($q) => $q->where('vd.TechType', '<>', 'Freeware'))
                ->when(
                    property_exists($req, 'KeyFilters'),
                    fn($q) => $q->when(count($req->KeyFilters['Dates']), function ($q) use ($req) {
                        $fin = array_filter($req->KeyFilters['Dates'], fn($q) => $q != 'NonActiveAssetsInFy' && $q != 'ActiveAssetsOutFy');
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
                                fn($q) => $q != 'ExpenseType' &&
                                    $q != 'BudgetPaymentValue'
                            );
                            if (in_array('ExpenseType', $req->KeyFilters['Finance'])) {
                                $q->leftJoin('TechCostAttribute as tca', 'tca.TechCostId', '=', 'tc.TechCostId')
                                    ->leftJoin(
                                        'CostTypeAttribute as ct',
                                        'tca.CostTypeAttributeId',
                                        '=',
                                        'ct.CostTypeAttributeId'
                                    )
                                    ->where(fn($q) => $q->whereNull('ct.CostTypeAttributeName')
                                        ->orWhere(fn($q) => $q->where('ct.CostTypeAttributeName', 'ExpenseType')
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
                            $fin = array_filter($req->KeyFilters['AssetDetails'], fn($q) => $q != 'SerialNumber');
                            if (in_array('SerialNumber', $req->KeyFilters['AssetDetails'])) {
                                $attributes = DB::table('TechGroup_TechType_Link as ttl')
                                    ->join(
                                        'TechGroup_TypeTechAttributeLink as tt',
                                        'tt.TechGroupTypeId',
                                        '=',
                                        'ttl.TechGroup_TechType_LinkId'
                                    )
                                    ->join(TECHATTRIBUTES_ALIAS, 'ta.TechAttributesId', '=', 'tt.TechAttributeId')
                                    ->where('ta.AttributeName', TechAttributes::SERIAL_NO)
                                    ->select('ta.TechAttributesId', 'ttl.TechTypesId')->get()->toArray();
                                $defaultAttributes = DB::table('TechTypeTechAttributeLink as ttl')
                                    ->join(TECHATTRIBUTES_ALIAS, 'ta.TechAttributesId', '=', 'ttl.TechAttributeId')
                                    ->where('ta.AttributeName', TechAttributes::SERIAL_NO)
                                    ->selectRaw('ta.TechAttributesId, ttl.TechTypesId')->get()->toArray();
                                $attributes = array_merge($attributes, $defaultAttributes);
                                $items = ItemTech::leftJoin(ITEMTECHATTRIBUTES_ALIAS, fn($q) =>
                                $q->on('ita.ItemTechId', '=', 'ItemTech.ItemTechId')
                                    ->whereIn(
                                        'ita.AttributeId',
                                        array_map(
                                            fn($el) => $el->TechAttributesId,
                                            $attributes
                                        )
                                    ))
                                    ->whereIn(
                                        'ItemTech.TechTypesId',
                                        array_map(
                                            fn($el) => $el->TechTypesId,
                                            $attributes
                                        )
                                    )
                                    ->where(
                                        fn($q) => $q->whereNull('ita.TechAttributeValue')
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
                            }
                        )
                        ->when(
                            property_exists($req, 'CurrentvsPreviousYear') &&
                                $req->CurrentvsPreviousYear !== null,
                            function ($q) use ($req) {
                                $columnName = $req->CurrentvsPreviousYear;
                                $q->join('v_it_spend_assets_fy as vits', 'vd.ItemTechId', '=', 'vits.ItemTechId')
                                    ->whereRaw("ABS(COALESCE(SUBSTRING_INDEX(CAST({$columnName} AS CHAR), '.', -1) *
                                        vits.BudgetPaymentValue,0)) > 0");
                            }
                        )
                        ->when(
                            property_exists($req, 'FiveYearForecast') && $req->FiveYearForecast !== null,
                            function ($q) use ($req) {
                                $columnName = $req->FiveYearForecast;
                                $q->join(
                                    'v_it_forecast_spend_4_years',
                                    'vd.ItemTechId',
                                    '=',
                                    'v_it_forecast_spend_4_years.ItemTechId'
                                )
                                    ->when(
                                        property_exists($req, 'ExpenseType') &&
                                            $req->ExpenseType,
                                        fn($q) => $q->where(
                                            'v_it_forecast_spend_4_years.ExpenseType',
                                            $req->ExpenseType
                                        )
                                    )
                                    ->whereNotNull("v_it_forecast_spend_4_years.{$columnName}");
                            }
                        )
                );
        } catch (\Exception $e) {
            throw new \Exception($e);
        }
    }


    /**Bulk
     * get single Item tech from v_ItemTech view
     */
    public function getItemTech($req) //NOSONAR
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
                    DB::raw('v_ItemTech.PurchaseOrderNo'), // itemtech
                    DB::raw('v_ItemTech.WarrantyEndDt'), // itemtech
                    DB::raw('v_ItemTech.PurchaseDt'), // itemtech
                    DB::raw('v_BrandProductMaster.EndOfLife'), // BrandProdcutMaster
                    DB::raw('v_ItemTech.LifeCycleStatusName as Status'), // itemtech
                    DB::raw('v_ItemTech.StatusChangeDt'), // itemtech
                    DB::raw('v_ItemTech.Comment'), // itemtech
                    DB::raw('v_ItemTech.AssignedName'), // remove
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
            $itemTech->isRemovedAsset = in_array(
                $itemTech->ItemTechStatus,
                [ItemTech::DELETED, ItemTech::INACTIVE]
            ) ? true : false;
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
                        fn($q) => $q->where(
                            'ClientId',
                            property_exists($req, 'Export') && $req->Export ?
                                $req->ClientId : $this->client
                        ),
                        fn($q) => $q->where(
                            'CompanyId',
                            property_exists($req, 'Export') && $req->Export ?
                                $req->CompanyId : $this->companyId
                        )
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
                    )->where(fn($q) => $q->where('cm.IsDeleted', 0)->orWhere('cm.IsDeleted', null))
                    ->groupByRaw('1,2,3,4,5,6,7,8,9')
                    ->get()->count();
            }
            $itemAttributes = ItemTechAttributes::where('ItemTechId', $req->ItemTechId)
                                ->pluck('TechAttributeValue',
                                    'AttributeId')
                                ->toArray();
            // global data associated
            // with tech type only
            $techAttributes = TechTypeTechAttributeLink::with('techAttribute')
                ->where(['TechTypesId' => $itemTech->TechTypesId])
                ->whereHas('techAttribute', fn($q) => $q->where('TechAttributesStatus', 'Active'))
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
                    ->whereHas('techAttribute', fn($q) => $q->where('TechAttributesStatus', 'Active'))
                    ->pluck('TechAttributeId')->toArray();
            }
            $attributes = array_merge(
                $techAttributes,
                isset($groupAndTypeLinkedAttributes) ?
                    $groupAndTypeLinkedAttributes : []
            );
            $nonAttributes = []; // this array will be used in bulk edit technology
            if (property_exists($req, 'BulkEdit') && $req->BulkEdit) {
                $nonAttributes = TechAttributes::whereNotIn('TechAttributesId', $attributes)
                    ->where('TechAttributesStatus', ItemTech::ACTIVE)
                    ->pluck('TechAttributesId')->toArray();
                $itemTech->PurchaseDt = $itemTech->PurchaseDt ?
                    self::changeDateFormat($itemTech->PurchaseDt, DATE_FORMAT_UI_US) : null;
                $itemTech->StatusChangeDt = $itemTech->StatusChangeDt ?
                    self::changeDateFormat($itemTech->StatusChangeDt, DATE_FORMAT_UI_US) : null;
                $itemTech->WarrantyEndDt = $itemTech->WarrantyEndDt ?
                    self::changeDateFormat($itemTech->WarrantyEndDt, DATE_FORMAT_UI_US) : null;
            }

            $attributesToShow = array();
            foreach ($itemAttributes as $attributeId => $attributeValue) {
                // check if selected tech group attributes
                // not in tech group/type as asset edited and
                // its tech type and group is changed
                // if not exist and empty then remove from API
                if (
                    in_array($attributeId, $attributes)
                    || (!in_array($attributeId, $attributes) && $attributeValue != '')
                ) {
                    array_push($attributesToShow, $attributeId);
                }
            }

            /**
             * push master attributes that are not present
             * in ItemTechAttributes table
             */
            foreach ($attributes as $attributeId) {
                if (!in_array($attributeId, $attributesToShow)) {
                    array_push($attributesToShow, $attributeId);
                }
            }

            $techAttributes = array_unique($attributesToShow);

            // fetch only those nonAttributes(not part of tech type and tech group)
            // that are not present in techAttributes variable
            // as duplicates are occuring in array
            $nonAttributes = array_diff($nonAttributes, $techAttributes);
            $attributes = [];
            foreach ($techAttributes as $techAttribute) {
                $techAttribute = TechAttributes::find($techAttribute);
                $attribute = new stdClass;
                $unitOfMeasure = $techAttribute->UnitOfMeasure;
                $dataType = $techAttribute->DataType;
                $attribute->Name = $techAttribute->AttributeName;
                $attribute->AttributeId = $techAttribute->TechAttributesId;
                $attribute->ValueList = array_key_exists(
                    $techAttribute->TechAttributesId,
                    $itemAttributes
                ) ?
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
                $attribute->Name = '[' . $techAttribute->AttributeName . ']';
                $attribute->AttributeId = $techAttribute->TechAttributesId;
                $attribute->ValueList = array_key_exists(
                    $techAttribute->TechAttributesId,
                    $itemAttributes
                ) ?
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
                        $techCost->FirstPaymentDate,
                        DATE_FORMAT_UI_US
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
                            $data->ValueList = $costAttributeData->DataType == 'DateTime' ?
                                self::changeDateFormat($costAttribute[$attrId], DATE_FORMAT_UI_US) :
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
                            $attribute->CostTypeAttributeName = '[' . $attribute->CostTypeAttributeName . ']';
                        }
                        if ($attribute->Status == CostTypeAttribute::ACTIVE) {

                            if (array_key_exists($attribute->CostTypeAttributeId, $costAttribute)) {
                                $attribute->ValueList = $attribute->DataType == 'DateTime' ?
                                    self::changeDateFormat(
                                        $costAttribute[$attribute->CostTypeAttributeId],
                                        // need to change this ternary operator else condition
                                        // if date format changes in user profile
                                        ($formattedDate)
                                    ) : $costAttribute[$attribute->CostTypeAttributeId];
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
                    $attribute->CostTypeAttributeName = '[' . $attribute->CostTypeAttributeName . ']';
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
                        ->temporaryUrl(
                            'TechnologyDocs/' . $dbFile->DocumentBucketKey,
                            now()->addMinutes(20)
                        );
                } else {
                    // Generate a temporary URL from the private bucket
                    $file['DocumentLink'] = Storage::disk(S3_PRIVATE_BUCKET)
                        ->temporaryUrl(
                            'TechnologyDocs/' . generateClientFolderName(
                                isset($req->Export) ? $req->ClientId : ''
                            ) . $dbFile->DocumentBucketKey,
                            now()->addMinutes(20)
                        );
                }
                $file['DocumentOriginalName'] = $dbFile->DocumentOriginalName;
                $file['DocumentBucketKey'] = $dbFile->DocumentBucketKey;

                array_push($files, $file);
            }

            $itemTech->AddressBookName = AddressBook::with('location')
                ->select(
                    'LocationTypeId',
                    'BuildingName',
                    'BuildingNo',
                    'Room',
                    'Floor',
                    'StreetAddress1',
                    'StreetAddress2',
                    'City',
                    'State',
                    'Zip',
                    'Country'
                )
                ->where('AddressBookId', $itemTech->AddressBookId)->first();
            $itemTech->SupportPartnerName = $itemTech->SupportPartnerId ?
                DB::table(PARTNER_ALIAS)
                ->join(COMPANY_ALIAS, 'c.CompanyId', '=', 'p.CompanyId')
                ->where('p.Status', User::ACTIVE)
                ->whereIn('c.CompanyStatus', [
                    Company::ACTIVE,
                    Company::INACTIVE,
                    Company::INVITED,
                ])
                ->where('p.CompanyId', $itemTech->SupportPartnerId)
                ->first()->CompanyName : null;
            $itemTech->SupplierName = $itemTech->SupplierId ?
                DB::table(PARTNER_ALIAS)
                ->join(COMPANY_ALIAS, 'c.CompanyId', '=', 'p.CompanyId')
                ->where('p.Status', User::ACTIVE)
                ->whereIn('c.CompanyStatus', [
                    Company::ACTIVE,
                    Company::INACTIVE,
                    Company::INVITED,
                ])
                ->where('p.CompanyId', $itemTech->SupplierId)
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
                    $req->ItemTechId,
                    Contract::ENDUSER_TO_SUPPLIER
                );
                $itemTech->sharedWithSupplier = $supplier ? true : false;
                $support = checkItemSharedInContract(
                    $req->ItemTechId,
                    Contract::ENDUSER_TO_SUPPORTPARTNER
                );
                $itemTech->sharedWithSupport = $support ? true : false;
            }

            $matchedAsset = DB::table('MatchedAssets')
                ->where('ItemTechId', $req->ItemTechId)
                ->where(MA_STATUS, ACTIVE)
                ->whereIn('DataSourceId', [OCS_AGENT_SOURCE_ID, OCS_SOFTWARE_SOURCE_ID])
                ->orderBy('UpdatedAt', 'desc')
                ->first();

            if ($matchedAsset) {
                $multipleMacAddress = fetchMultipleMacAddress($req->ItemTechId);
                $multipleMacAddress
                    ? $itemTech->MultiMacAddress = $multipleMacAddress
                    : $itemTech->MultiMacAddress = null;
                if ($matchedAsset->DataSourceId == OCS_AGENT_SOURCE_ID) {
                    $hardware = DB::table(config('database.connections.mysql_ocs.database') . '.hardware as h')
                        ->join(config('database.connections.mysql_ocs.database') .
                                    '.accountinfo as ai',
                                    'ai.HARDWARE_ID', '=', 'h.ID'
                                    )
                        ->leftJoin(config('database.connections.mysql_ocs.database') . '.networks as n', function ($q) {
                            $q->on('n.HARDWARE_ID', '=', 'ai.HARDWARE_ID')
                                ->where('n.STATUS', 'UP')
                                ->where('n.IPMASK', '<>', config('app.invalid_ip_mask'))
                                ->where(macAddressFilter('n.MACADDR'));
                        })
                        ->where('h.ID', $matchedAsset->EntityId)
                        ->selectRaw(
                            'h.ID as HardwareId,
                            ai.TAG as Tag,
                            h.USERID as ConnectedUser,
                            h.NAME as HostName,
                            h.WORKGROUP as WorkGroup,
                            h.OSNAME as OSName,
                            n.MACADDR as MacAddress,
                            ? as MatchType,
                            ? as EntityId,
                            ? as DataSourceId',
                            [$matchedAsset->MatchType, $matchedAsset->EntityId, $matchedAsset->DataSourceId]
                        )->first();
                    $itemTech->EntityId = $matchedAsset->EntityId;
                    $itemTech->DataSourceId = $matchedAsset->DataSourceId;
                    $itemTech->OCSHardwareDetails = $hardware;
                    $itemTech->OCSSoftwareDetails = null;
                } elseif ($matchedAsset->DataSourceId == OCS_SOFTWARE_SOURCE_ID) {
                    $software = DB::table(config('database.connections.mysql_ocs.database') . '.hardware as h')
                        ->join(
                            config('database.connections.mysql_ocs.database') .
                                '.accountinfo as ai',
                            'ai.HARDWARE_ID',
                            '=',
                            'h.ID'
                        )
                        ->join(config('database.connections.mysql_ocs.database') .
                            '.software as s', 's.HARDWARE_ID', '=', 'h.ID')
                        ->where('s.ID', $matchedAsset->EntityId)
                        ->selectRaw(
                            's.ID as SoftwareId,
                        ai.TAG as Tag,
                        s.HARDWARE_ID as HardwareId,
                        ? as MatchType',
                            [$matchedAsset->MatchType]
                        )->first();
                    $itemTech->OCSHardwareDetails = null;
                    $itemTech->OCSSoftwareDetails = $software;
                } else {
                    $itemTech->OCSHardwareDetails = null;
                    $itemTech->OCSSoftwareDetails = null;
                }
            } else {
                $itemTech->OCSHardwareDetails = null;
                $itemTech->OCSSoftwareDetails = null;
            }
            return $itemTech;
        } catch (\Exception $e) {
            throw new \Exception($e);
        }
    }

    /**
     * delete files from s3
     */
    public static function removeFiles($req)
    {
        try {
            RemoveTechFiles::dispatch($req->DocumentBucketKey, 'TechnologyDocs/' . generateClientFolderName());
            return DB::table('ItemTechDocumentLink')->whereIn('DocumentBucketKey', $req->DocumentBucketKey)->delete();
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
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
            throw new \Exception($e);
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
            throw new Exception($e->getMessage());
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

            foreach ($techTypes as $techType) {
                // Converting into Array(Sorting Variables):-
                if (isset($req->{'Sort' . str_replace(' ', '', $techType->TechType)})) {
                    $req->{$techType->TechType} = json_decode(
                        $req->{'Sort' . str_replace(' ', '', $techType->TechType)},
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
                    property_exists($req, 'PerPage' . str_replace(' ', '', $techType->TechType))
                        ? $req->{'PerPage' . str_replace(' ', '', $techType->TechType)} : null,
                    property_exists($req, 'page' . str_replace(' ', '', $techType->TechType))
                        ? $req->{'page' . str_replace(' ', '', $techType->TechType)} : null,
                    property_exists($req, 'ClientId') ? $req->ClientId : null,
                    $req->{$techType->TechType}
                );
            }
            return $components;
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    public static function paginateComponents($itemTechId, $type, $perPage, $page, $clientId, $sort)
    {
        try {
            // Getting sorting column and value:-
            $sort = getSorting($sort, 'ActionDate', 'desc');
            $techIds = DB::table('ItemTechHierarchy')->select('ItemTechChildId')
                ->where('ClientId', $perPage ? auth('api')->user()->userClientLink->ClientId : $clientId)
                ->where(fn($q) => $q->where('ItemTechChildId', $itemTechId)->orWhere('ItemTechParentId', $itemTechId))
                ->where('ItemTechHierarchyStatus', '<>', ItemTech::DELETED)
                ->pluck('ItemTechChildId');
            $techComponents = \DB::table(V_ITEM_TECH_ALIAS)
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
            throw new Exception($e->getMessage());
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

            foreach ($techTypes as $techType) {
                if (isset($req->{'Sort' . str_replace(' ', '', $techType->TechType)})) {
                    $req->{$techType->TechType} = json_decode(
                        $req->{'Sort' . str_replace(' ', '', $techType->TechType)},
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
                    property_exists($req, 'PerPage' . str_replace(' ', '', $techType->TechType))
                        ? $req->{'PerPage' . str_replace(' ', '', $techType->TechType)} : null,
                    property_exists($req, 'page' . str_replace(' ', '', $techType->TechType))
                        ? $req->{'page' . str_replace(' ', '', $techType->TechType)} : null,
                    property_exists($req, 'ClientId') ? $req->ClientId : null
                );
            }

            return $parents;
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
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
                ->where(fn($q) => $q->where('ItemTechChildId', $itemTechId))
                ->where('ItemTechHierarchyStatus', '<>', ItemTech::DELETED)
                ->pluck('ItemTechParentId');
            $techParents = DB::table(V_ITEM_TECH_ALIAS)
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
                ) : $techParents->get();
        } catch (\Exception $e) {
            throw new Exception($e->getMessage());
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
                        ->join(LOCATIONTYPE_ALIAS, 'ab.LocationTypeId', '=', 'lt.LocationTypeId')
                        ->where('ab.AddressBookId', $rec->OldValue)
                        ->select('lt.*')
                        ->first()->LocationTypeName;
                    $rec->NewValue = DB::table(ADDRESSBOOK_ALIAS)
                        ->join(LOCATIONTYPE_ALIAS, 'ab.LocationTypeId', '=', 'lt.LocationTypeId')
                        ->where('ab.AddressBookId', $rec->NewValue)
                        ->select('lt.*')
                        ->first()->LocationTypeName;
                }
                $rec->Status = DB::table('LifeCycleStatus')
                    ->where('LifeCycleStatusid', $rec->Status)
                    ->pluck('LifeCycleStatusName')->first();
                $user = User::find($rec->UserId);
                $rec->UserId = str_starts_with($user->EmployeeId, 'AAD_') ? $user->FirstName . $user->LastName : $user->Email;
                return $rec;
            });

            return $res;
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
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
                    fn($q) => $q->where(
                        'ClientId',
                        property_exists($req, 'Export') &&
                            $req->Export
                            ? $req->ClientId
                            : $this->client
                    ),
                    fn($q) => $q->where(
                        'CompanyId',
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
            throw new Exception($e->getMessage());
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
                    ]
                )
                ->leftjoin(ADDRESSBOOK_ALIAS, 'itl.OldValue', '=', 'ab.AddressBookId')
                ->leftjoin(LOCATIONTYPE_ALIAS, 'ab.LocationTypeId', '=', 'lt.LocationTypeId')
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
            throw new Exception($e->getMessage());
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
                        $clientId,
                        true,
                        null
                    );
                }
                $partners = Contract::where('ClientIdFrom', $clientId)
                    ->whereIn('ContractStatusId', [Contract::ACTIVE, Contract::REACTIVATED])
                    ->pluck('ClientIdTo')->toArray();
                Redis::set(self::UPDATE_TECH_CHART . $clientId, json_encode($partners));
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
            throw new \Exception($e->getMessage());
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
            Redis::set(self::UPDATE_TECH_CHART . $clientId, json_encode($partners));
            AssetTriggerJob::dispatch();
            return $update;
        } catch (Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * get current assets count and created assets count
     */
    public static function getTechCount($req)
    {
        try {
            $userClientLink = !$req->has('AssetDiscoverySoftwareFromCommand')
                && !$req->has('UI') ?
                auth('api')->user()->userClientLink :
                UserClientLink::with(['userClient', 'subscription'])
                ->where('UserId', $req->UserId)->first();
            $clientId = $userClientLink->ClientId;
            $subscription = $userClientLink->subscription;
            // optimization on query
            if ($userClientLink->userClient->RoleId != ClientRole::ENDUSER) {
                $contractIds = Contract::whereIn(
                    'ContractStatusId',
                    [
                        Contract::ACCEPTED,
                        Contract::REACTIVATED,
                        Contract::ACTIVE
                    ]
                )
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
                $totalCreatedAssets = DB::table('ItemTech')->where('ClientId', $userClientLink->ClientId)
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
            throw new Exception($e->getMessage());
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
            throw new Exception($e->getMessage());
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
            $techGroupIds = ItemTech::when($clientId != ADMIN_CLIENT_ID, fn($q) =>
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
                    ->join(TECHGROUP_ALIAS, 'tg.TechGroupId', 'tgh.TechGroupChildId');
            }, 'child')
                ->selectRaw(
                    'child.TechGroupId,
                                child.GroupName as `Technology Groups`,
                                tg.GroupName as ParentName'
                )->leftJoin(TECHGROUP_ALIAS, 'tg.TechGroupId', 'child.TechGroupParentId')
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
                    if (static::fetchChild($group->{TECHNOLOGY_GROUPS}, $techGroupIds, $groups)) {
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
            throw new Exception($e->getMessage());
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
                    $techGroupFound = static::fetchChild($group->{TECHNOLOGY_GROUPS}, $techGroupIds, $groups);
                }

                if ($techGroupFound) {
                    break;
                }
            }
            return $techGroupFound;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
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
            $contractIds = Contract::where(
                'CompanyIdTo',
                property_exists($req, 'Export') &&
                    $req->Export ?
                    $req->CompanyId :
                    $user->userClientLink->CompanyId
            )
                ->join('ContractType as ct', 'ct.ContractTypeId', '=', 'Contract.ContractTypeId')
                ->whereIn('ContractStatusId', [Contract::ACTIVE, Contract::REACTIVATED])
                ->where(
                    'ct.ClientRoleIdTo',
                    property_exists($req, 'Export') &&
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
                // get list of itemtechid from contract
                $itemTechId = $contractItems->where('ContractId', '=', $contractId)
                    ->pluck('ContractItemTechStatus', 'ItemTechId');
                // return multiple values as one contract can have multiple tech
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
            // return property_exists($req, 'Export') &&
            // $req->Export ? self::getAddedTechListingForExport($req, $items) :
            return self::getAddedTechListing($req, $items);
        } catch (Exception $e) {
            \Log::info($e->getMessage());
            throw new Exception($e->getMessage());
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
                ->select(TECHNOLOGY_GROUPS)
                ->where('Status', '<>', ItemTech::DELETED)
                ->where(TECHNOLOGY_GROUPS, 'like', "%{$req->SearchInput}%")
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
            throw new Exception($e->getMessage());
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
                ->where('TechTypesStatus', User::ACTIVE)
                ->where('TechType', 'like', "%{$searchInput}%")
                ->get();
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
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
            return DB::table(ITEMTECH_ALIAS)
                ->join(BRAND_ALIAS, 'b.BrandId', 'it.BrandId')
                ->when($clientId != ADMIN_CLIENT_ID, fn($q) => $q->where('it.ClientId', $clientId))
                ->where('b.BrandName', 'like', "%{$searchInput}%")
                ->distinct()
                ->orderBy('b.BrandName', 'ASC')
                ->pluck('b.BrandName')->toArray();
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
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
            throw new Exception($e->getMessage());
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
            throw new Exception($e->getMessage());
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
            $partners = DB::table(PARTNER_ALIAS)
                ->join(COMPANY_ALIAS, 'c.CompanyId', '=', 'p.CompanyId')
                ->select('c.CompanyName', 'p.RoleId as CompanyRoleId')
                ->where('p.Status', User::ACTIVE)
                ->whereIn('c.CompanyStatus', [
                    Company::ACTIVE,
                    Company::INACTIVE,
                    Company::INVITED,
                ])
                ->when(
                    $clientId != ADMIN_CLIENT_ID,
                    fn($q) =>
                    $q->where(['p.ClientId' => $clientId])
                )
                ->groupByRaw('1, 2')->get();
            $brandIds = ItemTech::when(
                $clientId != ADMIN_CLIENT_ID,
                fn($q) =>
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
            throw new Exception($e->getMessage());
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
                ->join(LOCATIONTYPE_ALIAS, 'lt.LocationTypeId', '=', 'ab.LocationTypeId')
                ->join(CLIENT_ALIAS, 'c.ClientId', '=', 'CompanyAddress.ClientIdAddedBy')
                ->whereNull('ab.DeletedAt')
                ->where(['AddressTypeId' => AddressBook::OFFICE_ADR])
                ->when($company->ClientId != ADMIN_CLIENT_ID, fn($q) =>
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
            throw new Exception($e->getMessage());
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
            throw new Exception($e->getMessage());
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
            throw new Exception($e->getMessage());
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
                ->when($request->filled('SearchRecipientEmail'), fn($q) => $q->where('Email', 'like', "%{$request->SearchRecipientEmail}%"))
                ->get()->toArray();
            $clients = Contract::whereIn('ContractStatusId', [Contract::ACCEPTED, Contract::REACTIVATED, Contract::ACTIVE])
                ->when($request->filled('ItemTechId'), fn($q) => $q->join('ContractItemTech as cit', 'cit.ContractId', '=', 'Contract.ContractId')->where('cit.ItemTechId', $request->ItemTechId))
                ->selectRaw('(CASE WHEN ClientIdFrom = ? THEN ClientIdTo WHEN ClientIdTo = ? THEN ClientIdFrom END) as ClientId', [$clientId, $clientId])
                ->get();
            $partnerIds = UserClientLink::whereIn('ClientId', $clients)->pluck('UserId')->toArray();
            $partners = User::whereIn('UserId', $partnerIds)
                ->selectRaw('UserId, Email, concat(FirstName, " ", Lastname) as UserName')
                ->when($request->filled('SearchRecipientEmail'), fn($q) => $q->where('Email', 'like', "%{$request->SearchRecipientEmail}%"))
                ->get()->toArray();
            array_push($users, ...$partners);
            return $users;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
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
                ->where(fn($q) => $q->where('IsPublicLink', 1)
                    ->orWhere(
                        fn($q) => $q->where('IsPublicLink', 0)
                            ->where(fn($q) =>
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
            throw new Exception($e->getMessage());
        }
    }

    /**
     * get payment partner
     */
    public static function getPaymentPartner()
    {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            return DB::table(PARTNER_ALIAS)
                ->join(COMPANY_ALIAS, 'c.CompanyId', '=', 'p.CompanyId')
                ->select(PARTNER_ID_ALIAS, PARTNERNAME_ALIAS)
                ->distinct()
                ->where('p.Status', User::ACTIVE)
                ->whereIn('c.CompanyStatus', [
                    Company::ACTIVE,
                    Company::INACTIVE,
                    Company::INVITED,
                ])
                ->where('p.ClientId', $clientId)
                ->limit(20)->get();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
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
            throw new Exception($e->getMessage());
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
            throw new Exception($e->getMessage());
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
            throw new Exception($e->getMessage());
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
            throw new Exception($e->getMessage());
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
                    ->when(
                        !$request->Wizard ||
                            $request->Template,
                        fn($q) => $q->where(
                            'CostTypeId',
                            $request->CostTypeId
                        )
                    )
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
                        UnitOfMeasure'
                )->where('CostTypeName', $request->CostTypeName)
                    ->groupByRaw('1,2,4,5,6,7,8')->get()
                    ->concat(CostTypeAttribute::selectRaw(
                        'CostTypeAttributeId,
                        CostTypeAttributeName,
                        "" as ValueList,
                        IsMandatory,
                        "" as DataType,
                        max_length,
                        AttributeType,
                        UnitOfMeasure'
                    )
                        ->get()->map(function ($q) {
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
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * insert item in alert if added or updated
     */
    public static function techAlert(...$params)
    {
        try {
            TechAlert::dispatch($params[0], $params[1], $params[2], $params[3], $params[4], $params[5], $params[6], $params[7], $params[8])->delay(now()->addSeconds(5));
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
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
            $clientId = auth('api')->user()->userClientLink->ClientId;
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
                ->where('ProductStatus', BrandProductMasterView::ACTIVE)
                ->whereIn('ClientId', [$clientId, ADMIN_CLIENT_ID]);
            // Execution of Query with Filters
            //\DB::enableQueryLog();
            $this->execute = $this->executeQuery();
            // Result Set
            return $this->execute->orderBy(
                $sort['Column'],
                $sort['Value']
            )
                ->paginate($request->perPage ?? BrandProductMasterView::PAGE_COUNT);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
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

            $this->execute->when(!empty($this->brand), fn($q) => $q->where('BrandId', $this->brand))
                ->when(!empty($this->brandtype), fn($q) => $q->where('TechType', $this->brandtype))
                ->when(!empty($this->groupName), fn($q) => $q->whereIn('TechGroupId', $this->techHierarchyIds))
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
            throw new Exception($e->getMessage());
        }
    }

    /**
     * validate product information
     */
    public static function validateProduct($request) //NOSONAR
    {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            $res = [];
            $upload = false;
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

                $product = BrandProductMaster::join(
                    TECHGROUP_ALIAS,
                    'tg.TechGroupId',
                    '=',
                    'BrandProductMaster.TechGroupId'
                )
                    ->where('tg.TechGroupStatus', ItemTech::ACTIVE)
                    ->where(
                        [
                            'BrandId' => $brand ?
                                $brand->BrandId :
                                null,
                            'ProductId' => isset($data->Product) &&
                                $data->Product ?
                                $data->Product :
                                null
                        ]
                    )->first();

                $data->ProductDesc = $product ? $product->ProductDescription : null;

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
                        array_push($invalidErr, SUPPORT_PARTNER);
                        $upload = false;
                    } else {
                        $support = PartnerDetails::where(['CompanyId' => $compId->CompanyId, 'ClientId' => $clientId, 'RoleId' => 4])->first();
                        if (!$support) {
                            array_push($invalidErr, SUPPORT_PARTNER);
                            $upload = false;
                        } elseif ($support->Status == PartnerDetails::INACTIVE) {
                            array_push($inactiveErr, SUPPORT_PARTNER);
                            $upload = false;
                        } elseif ($support->Status == PartnerDetails::DELETED) {
                            array_push($deletedErr, SUPPORT_PARTNER);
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
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * create data wizard template
     */
    public static function createTemplate($request) //NOSONAR
    {
        try {
            $groupType = BrandProductMasterView::whereIn('BrandProductId', array_map(fn($el) => $el['BrandProductId'], $request->Data))
                ->whereNotIn('BrandProductId', $request->Exclude)
                ->select('GroupName', 'TechType', 'TechTypesId')
                ->groupByRaw('1,2')
                ->get();

            $products = BrandProductMasterView::whereIn('BrandProductId', array_map(fn($el) => $el['BrandProductId'], $request->Data))
                ->whereNotIn('BrandProductId', $request->Exclude)
                ->where(['GroupName' => count($groupType) ? $groupType->first()->GroupName : "", 'TechType' => count($groupType) ? $groupType->first()->TechType : ""])
                ->pluck('BrandProductId')->toArray();
            $res = [];

            foreach ($request->Data as $data) {
                $data = (object)$data;
                if (in_array($data->BrandProductId, $products)) {
                    $brandProductMaster = BrandProductMasterView::where('BrandProductId', $data->BrandProductId)
                        ->get()
                        ->first();
                    $statusList = self::getLifeCycleListStatus($brandProductMaster->TechTypesId);
                    for ($i = 0; $i < $data->ItemTechCount; $i++) {
                        $data->TechGroup = $groupType->first()->GroupName;
                        $data->TechType = $groupType->first()->TechType;
                        $techTypeId = $groupType->first()->TechTypesId;
                        $costType = self::getTechCostType($brandProductMaster);
                        $dynaAttributes = self::getProductAttributes($groupType->first());
                        $wiz = new stdClass;
                        $wiz->Wizard = true;
                        $wiz->Template = true;
                        $costTypeWithCostAttributeId = [];
                        $acceptedPaymentType = [];
                        $acceptedPaymentPeriod = [];
                        foreach ($costType as $cost) {
                            $wiz->CostTypeId = $cost->CostTypeId;
                            $techCost = self::getTechCostAttributes($wiz);
                            $paymentType = fetchPaymentTypeAccCostType($techTypeId, $cost->CostTypeId);
                            foreach ($paymentType as $paymentValue => $paymentId) {
                                $acceptedPaymentType[] = $paymentValue;
                                $paymentPeriods = fetchPaymentPeriodAccCostTypePaymentType(
                                    $techTypeId,
                                    $cost->CostTypeId,
                                    $paymentId
                                );
                                $acceptedPaymentPeriod = array_merge($acceptedPaymentPeriod, $paymentPeriods);
                            }
                            $costData = [
                                'CostTypeId' => $cost->CostTypeId,
                                'CostTypeName' => $cost->CostTypeName,
                                'CostAttributeIds' => []
                            ];
                            foreach ($techCost as $costAttr) {
                                $costData['CostAttributeIds'][] = $costAttr->CostTypeAttributeId;
                            }
                            $costData['CostAttributeIds'] = array_unique($costData['CostAttributeIds']);
                            $costTypeWithCostAttributeId[] = $costData;
                            foreach ($techCost as $costAttr) {
                                $costAttributes[] = $costAttr;
                                $dynaCostAttributes = array_unique($costAttributes);
                            }
                        }

                        $attr = [];
                        foreach ($dynaAttributes as $attribute) {
                            $obj = new stdClass;
                            $obj->headerName = $attribute->Name;
                            $obj->field = $attribute->TechAttributeId;
                            $obj->type = $attribute->Type;
                            $obj->IsMandatory = $attribute->Mandatory;
                            $obj->accepted = self::getAttributeAcceptedValues(
                                $attribute->TechAttributeId,
                                $attribute->Type,
                                $attribute->Name
                            );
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
                        $data->CostType = $costTypeWithCostAttributeId;
                        $data->Attributes = $attr;
                        $data->CostAttributes = $costAttr;
                        $data->acceptedPaymentType = array_unique($acceptedPaymentType);
                        $data->acceptedPaymentPeriod = array_unique($acceptedPaymentPeriod);
                        array_push($res, $data);
                    }
                }
            }
            return $res;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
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
                    $parent = array_filter(explode(';', $data['ParentId']), fn($el) => ($el != "" || $el != null));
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
                    $dups = array_filter($parentsDup, fn($el) => $el > 1);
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
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * create bulk assets data
     * @SuppressWarnings("php:S1541","php:S3776","php:S138")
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
            $validationFaliedAssetCount = 0; //used for logging
            $exceptionOccurredAssetCount = 0; //used for logging
            $successAssetCount = 0; //used for logging
            $totalAssets = count($req->Data);
            $startTime = microtime(true);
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
                            ->join(LOCATIONTYPE_ALIAS, 'lt.LocationTypeId', '=', 'ab.LocationTypeId')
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
                        $asset = self::createItemTech($req, null, true);
                        if (array_key_exists('ItemTechId', $asset)) {
                            $data['ItemTechId'] = $asset['ItemTechId'];
                            $data['UploadMessage'] = __('message.upload_success');
                            if ($req->has('UI')) {
                                $uiRes['ItemTechId'] = $asset['ItemTechId'];
                                $uiRes['Success'] = 'true';
                                $uiRes['Reason'] = __('message.upload_success');
                            }
                            $successAssetCount+=1;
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
                        $exceptionOccurredAssetCount+=1;
                    }
                } else {
                    $data['UploadMessage'] = __('message.upload_failed');
                    if ($req->has('UI')) {
                        $uiRes['ItemTechId'] = '';
                        $uiRes['Success'] = 'false';
                        $uiRes['Reason'] = $data['ValidationError'];
                    }
                    $validationFaliedAssetCount+=1;
                }
                $req->has('UI')?
                array_push($res,$uiRes):
                array_push($res, $data);
            }
            self::updateCharts($clientId);
            GetMemberAndPartnerForSharedAssets::dispatch(
                $userId,
                $clientId,
                isset($asset) && array_key_exists('ItemTechId', $asset) ?
                    $asset['ItemTechId'] : null);
            $endTime = microtime(true);
            self::logAssetStats(
                    $clientId,
                    $totalAssets,
                    $validationFaliedAssetCount,
                    $exceptionOccurredAssetCount,
                    $successAssetCount,
                    $endTime-$startTime,
                    'Upload done'
                );
            return $res;
        } catch (\Exception $e) {
            $endTime = microtime(true);
            self::updateCharts($clientId);
            self::logAssetStats(
                $clientId,
                $totalAssets,
                $validationFaliedAssetCount,
                $exceptionOccurredAssetCount,
                $successAssetCount,
                $endTime-$startTime,
                'Exception occurred'
            );
            GetMemberAndPartnerForSharedAssets::dispatch(
                $userId,
                $clientId,
                isset($asset) && array_key_exists('ItemTechId', $asset) ?
                    $asset['ItemTechId'] : null);
            throw new \Exception($e->getMessage(), (int)$e->getCode());
        }
    }

    private static function updateCharts($clientId)
    {
        try {

            $clients = Contract::where('ClientIdFrom', $clientId)
                ->whereIn(
                    'ContractStatusId',
                    [
                        Contract::ACCEPTED,
                        Contract::ACTIVE,
                        Contract::REACTIVATED
                    ]
                )
                ->pluck('ClientIdTo')->toArray();
            Redis::set(self::UPDATE_TECH_CHART . $clientId, json_encode($clients));
            Redis::set('updateSharedTechChart: ' . $clientId, json_encode($clients));
            AssetTriggerJob::dispatch();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private static function logAssetStats(...$vars)
    {
        try {
            Log::channel('asset-upload-stats')->info('Uploaded assets stats', [
                'Object' => "{$vars[6]} -> ClientId: {$vars[0]},
                                Total assets: {$vars[1]},
                                Validation failed assets: {$vars[2]},
                                Exception occurred assets: {$vars[3]},
                                Successfully uploaded assets: {$vars[4]},
                                Time taken: {$vars[5]}"
            ]);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }
    /**
     * @SuppressWarnings("php:S3776","php:S1541","php:S138")
     */
    public function validateAssets($request)
    {

        try {
            $user = $request->has('UI') ? User::find($request->UserId) : auth('api')->user();
            $clientId = $request->has('UI') ? $request->ClientId : $user->userClientLink->ClientId;
            $res = [];
            $asset_array = [];
            $macAddressArray = [];
            $paymentAttributes = [
                'BudgetPaymentValue' => 'Budget payment value',
                'LastActualPaymentValue' => 'Actual payment value'
            ];
            foreach ($request->Data as $data) {
                $err = [];
                $validationError = [];
                $requiredFields = [];
                $requiredWarnings = [];
                $validationWarning = [];
                $invalidErr = [];
                $invalidlengthErr = [];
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
                    ->select('BrandProductId', 'TechTypesId')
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
                    array_push($requiredWarnings, SUPPORT_PARTNER);
                }
                if (isset($data->SupportPartner) && $data->SupportPartner) {
                    $compId = Company::where('CompanyName', $data->SupportPartner)->value('CompanyId');
                    if (!$compId) {
                        array_push($invalidErr, SUPPORT_PARTNER);
                    } else {
                        $support = PartnerDetails::where(
                            [
                                'CompanyId' => $compId,
                                'ClientId' => $clientId,
                                'RoleId' => 4
                            ]
                        )->first();
                        if (!$support) {
                            array_push($invalidErr, SUPPORT_PARTNER);
                        } elseif ($support->Status == PartnerDetails::INACTIVE) {
                            array_push($inactiveErr, SUPPORT_PARTNER);
                        } elseif ($support->Status == PartnerDetails::DELETED) {
                            array_push($deletedErr, SUPPORT_PARTNER);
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
                    if (isset($data->AssetId) && strlen($data->AssetId) > 200) {
                        array_push(
                            $invalidlengthErr,
                            __(
                                'message.length_should_not_be_more_then',
                                ['name' => 'Asset Id', 'value' => '200']
                            )
                        );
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
                if ((property_exists($data, 'TECHDYNA_12') && $data->TECHDYNA_12 != null) && $data->TECHDYNA_11 == null) {
                    array_push($requiredFields, 'Contract End Date');
                }

                // Payment Attribute Validations
                foreach ($paymentAttributes as $attribute => $message) {
                    if (isset($data->$attribute) && $data->$attribute) {
                        $errors = checkPaymentAttr($data->$attribute, $message);
                        foreach ($errors as $errorKey => $errorValue) {
                            array_push($$errorKey, $errorValue); //NOSONAR
                        }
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
                    $clientDepts = ClientDeptLink::join(
                        DEPARTMENT_ALIAS,
                        'd.DepartmentId',
                        '=',
                        'ClientDeptLink.DepartmentId'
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
                         /**
                         * @SuppressWarnings("php:S1764")
                         */
                        if (($brandId &&
                                $product) &&
                            ($techAttribute->AttributeName == TechAttributes::SERIAL_NO ||
                                $techAttribute->AttributeName == TechAttributes::SERIAL_NO)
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
                                array_push(
                                    $validationError,
                                    __(
                                        'message.already_exists',
                                        ['name' => $techAttribute->AttributeName]
                                    )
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
                                array_push(
                                    $validationError,
                                    __(
                                        'message.already_exists',
                                        ['name' => $techAttribute->AttributeName]
                                    )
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
                    if (!empty($data->{$ex}) && array_key_exists($ex, (array)$data)) {
                        $array = explode('_', $ex);
                        $costTypeAttribute = CostTypeAttribute::find($array[1]);
                        // DropDown Validation
                        if ($costTypeAttribute->DataType == 'DropDown') {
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
                                array_push($invalidErr, $costTypeAttribute->CostTypeAttributeName . ' format');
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
                    if ($product) {
                        $costtype = CostTypeView::where('TechTypesId', $product->TechTypesId)
                            ->pluck('CostTypeId', 'CostTypeName')->toArray();
                        if (!in_array($data->CostType, array_keys($costtype))) {
                            array_push($invalidErr, 'Cost type');
                        }
                    }
                }

                if (!isset($data->PaymentType) || (isset($data->PaymentType) && !$data->PaymentType)) {
                    array_push($requiredWarnings, PaymentType::ATTRIBUTE);
                } else {
                    if ($product) {
                        $paymentTypes = fetchPaymentTypeAccCostType(
                            $product->TechTypesId,
                            isset($costtype) &&
                                array_key_exists($data->CostType, $costtype) ?
                                $costtype[$data->CostType] : null
                        );
                        if (
                            !empty($paymentTypes) &&
                            !in_array($data->PaymentType, array_keys($paymentTypes))
                        ) {
                            $types = implode(',', array_keys($paymentTypes));

                            array_push(
                                $validationError,
                                __(
                                    'message.invalid_please_enter_valid',
                                    [
                                        'name' => PaymentType::ATTRIBUTE,
                                        'attribute' => PaymentType::ATTRIBUTE,
                                        'type' => $types
                                    ]
                                )
                            );
                        }
                    }
                }

                if (!isset($data->PaymentPeriod) || (isset($data->PaymentPeriod) && !$data->PaymentPeriod)) {
                    array_push($requiredWarnings, 'Payment period');
                } else {
                    if ($product) {
                        $paymentPeriods = fetchPaymentPeriodAccCostTypePaymentType(
                            $product->TechTypesId,
                            isset($costtype) &&
                                array_key_exists($data->CostType, $costtype) ?
                                $costtype[$data->CostType] : null,
                            isset($paymentTypes) &&
                                array_key_exists($data->PaymentType, $paymentTypes) ?
                                $paymentTypes[$data->PaymentType] : null
                        );

                        if (
                            !empty($paymentPeriods) &&
                            !in_array($data->PaymentPeriod, $paymentPeriods)
                        ) {
                            $types = implode(',', $paymentPeriods);

                            array_push(
                                $validationError,
                                __(
                                    'message.invalid_please_enter_valid',
                                    [
                                        'name' => PaymentPeriod::ATTRIBUTE,
                                        'attribute' => PaymentPeriod::ATTRIBUTE,
                                        'type' => $types
                                    ]
                                )
                            );
                        }
                    }
                }

                // validation for costcenter
                if (isset($data->CostCenter) && strlen($data->CostCenter) > 50) {
                    array_push(
                        $invalidlengthErr,
                        __(
                            'message.length_should_not_be_more_then',
                            ['name' => 'Cost Center', 'value' => '50']
                        )
                    );
                }
                // validation for PurchaseOrderNo
                if (isset($data->PurchaseOrderNo) && strlen($data->PurchaseOrderNo) > 125) {
                    array_push(
                        $invalidlengthErr,
                        __(
                            'message.length_should_not_be_more_then',
                            ['name' => 'Order No', 'value' => '125']
                        )
                    );
                }
                // validation for Comment
                if (isset($data->Comment) && strlen($data->Comment) > 250) {
                    array_push(
                        $invalidlengthErr,
                        __(
                            'message.length_should_not_be_more_then',
                            ['name' => 'Comment', 'value' => '250']
                        )
                    );
                }
                if (isset($data->PaymentPartner) && $data->PaymentPartner) {
                    $compId = Company::where('CompanyName', $data->PaymentPartner)->value('CompanyId');
                    if (!$compId) {
                        array_push($invalidErr, 'Payment Partner');
                    }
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
                    if (count($invalidlengthErr)) {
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
            throw new \Exception($e->getMessage());
        }
    }

    private function lifeCycleStatusCheck($techTypeId)
    {
        try {
            return DB::table('LifeCycleStatus')
                ->where('TechTypesId', $techTypeId)
                ->get()
                ->pluck('LifeCycleStatusName');
        } catch (\Exception $e) {
            throw new Exception($e->getMessage());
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
            throw new Exception($e->getMessage());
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
                    ->where('AttributeName', TechAttributes::SERIAL_NO)->first();

                $data->{$serialNum ? $serialNum->AttributeName : TechAttributes::SERIAL_NO} = $serialNum ? $serialNum->TechAttributeValue : '';

                $data->Attributes = $attr;
                array_push($res, $data);
            }
            return $res;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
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
            throw new \Exception($e->getMessage());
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
            throw new \Exception($e->getMessage());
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
            throw new \Exception($e->getMessage());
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
            throw new \Exception($e->getMessage());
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
            throw new \Exception($e->getMessage());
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
            throw new \Exception($e->getMessage());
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
            throw new \Exception($e->getMessage());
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
            throw new Exception($e->getMessage());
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

            return Contract::join(COMPANY_ALIAS, 'c.CompanyId', '=', 'Contract.CompanyIdFrom')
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
                ->when($request->SearchInput, fn($q) => $q->where('c.CompanyName', 'like', "{$request->SearchInput}%"))
                ->where('Contract.CompanyIdTo', $company->CompanyId)
                ->where('Contract.ClientIdTo', $this->client)
                ->where('ab.LocationReference', '*Main Office')
                ->whereRaw('ca.ClientIdAddedBy = Contract.ClientIdFrom')
                ->whereIn('Contract.ContractStatusId', [Contract::ACCEPTED, Contract::ACTIVE, Contract::CANCEL_REQUEST])
                ->groupByRaw('1,2,4,5,6,7,8,9,10,11')
                ->when($request->contractAsc, fn($q) => $q->orderBy('ContractCount', $contractOrder))
                ->when($request->assetAsc, fn($q) => $q->orderBy('SharedAssetCount', $assetOrder))
                //->orderBy('ContractCount', $contractOrder)
                //->orderBy('SharedAssetCount', $contractOrder)

                ->paginate($request->PerPage ? $request->PerPage : Contract::PAGE, ['*'], 'Page');
        } catch (\Exception $e) {
            throw new Exception($e->getMessage());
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
            throw new Exception($e->getMessage());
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

                ->when(sizeof($this->filters) > 0  && $this->filters['Status'], fn($q) => $q->join('ItemTech', 'cl.ClientId', '=', 'ItemTech.ClientId')
                    ->join('LifeCycleStatus', 'ItemTech.LifeCycleStatusId', '=', 'LifeCycleStatus.LifeCycleStatusId')
                    ->whereIn('LifeCycleStatusName', $this->filters['Status']))
                ->when(sizeof($this->filters) > 0  &&  $this->filters['TechType'], fn($q) => $q->join('ItemTech', 'cl.ClientId', '=', 'ItemTech.ClientId')
                    ->join('TechTypes', 'ItemTech.TechTypesId', '=', 'TechTypes.TechTypesId')
                    ->whereIn('TechType', $this->filters['TechType']))
                ->when(sizeof($this->filters) > 0  &&  $this->filters['Brand'], fn($q) => $q->join('CompanyBrand', 'Company.CompanyId', '=', 'CompanyBrand.CompanyId')
                    ->join('Brand', 'Brand.BrandId', '=', 'CompanyBrand.BrandId')
                    ->whereIn('BrandName', $this->filters['Brand']))
                ->when(isset($request->GroupName), fn($q) =>  $q->join('ItemTech', 'cl.ClientId', '=', 'ItemTech.ClientId')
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
                ->when($request->assetAsc, fn($q) => $q->orderBy('TotalAssetCount', $request->assetAsc))
                ->when($request->contractAsc, fn($q) => $q->orderBy('ContractCount', $request->contractAsc))
                ->paginate($request->PerPage, ['*'], 'Page');
        } catch (\Exception $e) {
            throw new Exception($e->getMessage());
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
                    fn($q) => $q->join('CompanyAddress', 'CompanyAddress.CompanyId', '=', 'Company.CompanyId')
                        ->join('AddressBook', 'AddressBook.AddressBookId', '=', 'CompanyAddress.AddressBookId')
                )->join('ContractItemTech', 'Contract.ContractId', '=', 'ContractItemTech.ContractId')
                ->join(ITEMTECH_ALIAS, 'it.ItemTechId', '=', 'ContractItemTech.ItemTechId')
                ->when(
                    $type == 'filterCityStateCountry',
                    fn($q) => $q->join('AddressBook', 'AddressBook.AddressBookId', '=', 'it.AddressBookId')
                )
                ->join(TECHTYPE_ALIAS, 'it.TechTypesId', '=', 'tt.TechTypesId')
                ->leftjoin(ITEMTECHATTRIBUTES_ALIAS, 'it.ItemTechId', '=', 'ita.ItemTechId')
                ->join('TechCostItemTechLink as tcit', 'tcit.ItemTechId', '=', 'it.ItemTechId')
                ->join('TechCost as tc', 'tc.TechCostId', '=', 'tcit.TechCostId')
                ->join(LIFECYCLESTATUS_ALIAS, 'lcs.LifeCycleStatusId', '=', 'it.LifeCycleStatusId')
                ->join(BRAND_PRODUCT_MASTER_ALIAS, 'bpm.BrandProductId', '=', 'it.BrandProductId')
                ->join(BRAND_ALIAS, 'b.BrandId', '=', 'bpm.BrandId')
                ->where('Contract.CompanyIdTo', $company->CompanyId)
                ->where('Contract.ClientIdTo', $company->ClientId)
                ->whereIn('Contract.ContractStatusId', [Contract::ACCEPTED, CONTRACT::ACTIVE, CONTRACT::CANCEL_REQUEST])
                ->whereIn('it.BrandId', $brands)
                ->where('ContractItemTech.ContractItemTechStatus', '<>', ItemTech::DELETED)
                ->when($type == 'sharedAssets', fn($q) => $q->where([
                    'CompanyIdFrom' => $request->CompanyIdFrom,
                    'ClientIdFrom' => $request->ClientIdFrom
                ])->whereColumn('AddressBook.AddressBookId', '=', 'it.AddressBookId'))
                ->when(
                    $type == 'productLocation',
                    fn($q) => $q->join('AddressBook', 'AddressBook.AddressBookId', '=', 'it.AddressBookId')
                        ->when($request->Country && !$request->has('State') && !$request->has('City'), fn($q) => $q->where('AddressBook.Country', 'like', "%{$request->Country}%"))
                        ->when($request->has('State') && $request->State && !$request->has('City'), fn($q) => $q->where('AddressBook.Country', 'like', "%{$request->Country}%")->where('AddressBook.State', 'like', "%{$request->State}%"))
                        ->when($request->has('State') && !$request->State && !$request->has('City'), fn($q) => $q->where('AddressBook.Country', 'like', "%{$request->Country}%")->whereNull('AddressBook.State'))
                        ->when($request->has('City') && $request->City, fn($q) => $q->where('AddressBook.Country', 'like', "%{$request->Country}%")->where('AddressBook.State', $request->State)->where('AddressBook.City', 'like', "%{$request->City}%"))
                        ->when($request->has('City') && !$request->City, fn($q) => $q->where('AddressBook.Country', 'like', "%{$request->Country}%")->where('AddressBook.State', $request->State)->whereNull('AddressBook.City'))
                )->where(
                    fn($q) => $q->where('it.AssetId', 'like', "%{$input}%")
                        ->OrWhere('b.BrandName', 'like', "%{$input}%")
                        ->OrWhere('bpm.ProductId', 'like', "%{$input}%")
                        ->OrWhere('ita.TechAttributeValue', 'like', "%{$input}%")
                )
                ->when(
                    $type == 'techGroup',
                    fn($q) => $q->join(TECHGROUP_ALIAS, 'tg.TechGroupId', '=', 'it.TechGroupId')
                        ->join('AddressBook', 'AddressBook.AddressBookId', '=', 'it.AddressBookId')
                        ->when(count($request->TechGroups), fn($q) => $q->whereIn('tg.GroupName', $request->TechGroups))
                        ->when($request->ProductId, fn($q) => $q->where('bpm.ProductId', $request->ProductId))
                    // ->where(['AddressBook.LocationReference' => '*Main Office'])
                )
                ->when($request->CompanyId, fn($q) => $q->where('CompanyIdFrom', $request->CompanyId))
                ->when($request->Country, fn($q) => $q->where('AddressBook.Country', $request->Country))
                ->when($request->State, fn($q) => $q->where(['AddressBook.Country' => $request->Country, 'AddressBook.State' => $request->State]))
                ->when($request->City, fn($q) => $q->where(['AddressBook.Country' => $request->Country, 'AddressBook.State' => $request->State, 'AddressBook.City' => $request->City]))
                ->when($this->filters['Status'], fn($q) => $q->whereIn('lcs.LifeCycleStatusName', $this->filters['Status']))
                ->when($this->filters['Brand'], fn($q) => $q->whereIn('b.BrandName', $this->filters['Brand']))
                ->when($this->filters['TechType'], fn($q) => $q->whereIn('tt.TechType', $this->filters['TechType']))
                ->selectRaw('Company.CompanyId, Contract.CompanyIdFrom, Company.CompanyName,
                    Contract.CompanyIdTo, Contract.ClientIdTo, Contract.ClientIdFrom,
                    it.ItemTechId, it.BrandProductId, it.BrandId, it.TechTypesId,
                    bpm.ProductId, bpm.EndOfLife as EndOfLife, it.AssetId,
                    lcs.LifeCycleStatusName as AssetStatus, b.BrandName,
                    AddressBook.LocationReference as Location, tc.RenewalDate');
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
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
            throw new \Exception($e->getMessage());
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
            throw new \Exception($e->getMessage());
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
                    ->join(ITEMTECH_ALIAS, 'it.ItemTechId', '=', 'cit.ItemTechId')
                    ->join('LifeCycleStatus as ls', 'ls.LifeCycleStatusId', '=', 'it.LifeCycleStatusId')
                    ->join(ADDRESSBOOK_ALIAS, 'ab.AddressBookId', '=', 'it.AddressBookId')
                    ->join(TECHTYPE_ALIAS, 'tt.TechTypesId', '=', 'it.TechTypesId')
                    ->join(BRAND_PRODUCT_MASTER_ALIAS, 'bpm.BrandProductId', '=', 'it.BrandProductId')
                    ->join(BRAND_ALIAS, 'b.BrandId', '=', 'bpm.BrandId')
                    ->when(!$request->Country, fn($q) => $q->selectRaw('ab.Country, count(distinct it.ItemTechId) SharedAssetId'))
                    ->when(count($request->Filter['Country']), fn($q) => $q->whereIn('ab.Country', $request->Filter['Country']))
                    ->when(count($request->Filter['State']), fn($q) => $q->where(fn($q) => $q->whereIn('ab.Country', $request->Filter['Country'])->orWhere('ab.Country', $request->Country))
                        ->when(count($request->Filter['State']) == 1 && in_array(null, $request->Filter['State']), fn($q) => $q->whereNull('ab.State'))
                        ->when(count($request->Filter['State']) > 1 && in_array(null, $request->Filter['State']), fn($q) => $q->where(fn($q) => $q->whereNull('ab.State')->whereIn('ab.State', array_filter($request->Filter['State'], fn($e) => $e != null), 'or')))
                        ->when(count($request->Filter['State']) >= 1 && !in_array(null, $request->Filter['State']), fn($q) => $q->whereIn('ab.State', $request->Filter['State'])))
                    ->when(count($request->Filter['City']), fn($q) => $q->where(fn($q) => $q->where(fn($q) => $q->whereIn('ab.Country', $request->Filter['Country'])->orWhere('ab.Country', $request->Country))->where(fn($q) => $q->whereIn('ab.State', $request->Filter['State'])->orWhere('ab.State', $request->State)))
                        ->when(count($request->Filter['City']) == 1 && in_array(null, $request->Filter['City']), fn($q) => $q->whereNull('ab.City')))
                    ->when(count($request->Filter['City']) > 1 && in_array(null, $request->Filter['City']), fn($q) => $q->where(fn($q) => $q->whereNull('ab.City')->whereIn('ab.City', array_filter($request->Filter['City'], fn($e) => $e != null), 'or')))
                    ->when(count($request->Filter['City']) >= 1 && !in_array(null, $request->Filter['City']), fn($q) => $q->whereIn('ab.City', $request->Filter['City']))
                    ->where(['Contract.ContractStatusId' => 8, 'Contract.ClientIdTo' => $clientId, 'Contract.CompanyIdTo' => $companyId])
                    ->when($request->has('Brand') && count($request->Brand), fn($q) => $q->whereIn('b.BrandName', $request->Brand))
                    ->when($request->has('Status') && count($request->Status), fn($q) => $q->whereIn('ls.LifeCycleStatusName', $request->Status))
                    ->when($request->has('TechType') && count($request->TechType), fn($q) => $q->whereIn('tt.TechType', $request->TechType))
                    ->when(($request->Country || ($request->Country && $request->Filter['State'])) && !$request->has('State') && !$request->has('City'), fn($q) => $q->selectRaw('ab.State, count(distinct it.ItemTechId) SharedAssetId')->where('ab.Country', $request->Country))
                    ->when($request->Country && ($request->has('State') && !$request->State || ($request->has('State') && !$request->State && $request->Filter['City'])) && !$request->has('City'), fn($q) => $q->selectRaw('ab.City, count(distinct it.ItemTechId) SharedAssetId')->whereNull('ab.State')->where('ab.Country', $request->Country))
                    ->when($request->Country && ($request->State || ($request->State && $request->Filter['City'])) && !$request->has('City'), fn($q) => $q->selectRaw('ab.City, count(distinct it.ItemTechId) SharedAssetId')->where('ab.State', $request->State)->where('ab.Country', $request->Country))
                    ->when($request->Country && $request->State && $request->has('City') && !$request->City, fn($q) => $q->selectRaw('ab.StreetAddress2, count(distinct it.ItemTechId) SharedAssetId')->where('ab.State', $request->State)->whereNull('ab.City')->where('ab.Country', $request->Country))
                    ->when($request->Country && $request->State && $request->has('City') && $request->City, fn($q) => $q->selectRaw('ab.StreetAddress2, count(distinct it.ItemTechId) SharedAssetId')->where('ab.State', $request->State)->where('ab.City', $request->City)->where('ab.Country', $request->Country))
                    ->when($request->Country && $request->has('State') && !$request->State && $request->City, fn($q) => $q->selectRaw('ab.StreetAddress2, count(distinct it.ItemTechId) SharedAssetId')->whereNull('ab.State')->where('ab.City', $request->City)->where('ab.Country', $request->Country))
                    ->when($request->Country && $request->has('State') && !$request->State && $request->has('City') && !$request->City, fn($q) => $q->selectRaw('ab.StreetAddress2, count(distinct it.ItemTechId) SharedAssetId')->whereNull('ab.State')->whereNull('ab.City')->where('ab.Country', $request->Country))
                    ->groupByRaw('1')->get();
            } else {
                $brands = CompanyBrand::where('CompanyId', $this->companyId)->pluck('BrandId')->toArray();
                return ItemTech::join('LifeCycleStatus as ls', 'ls.LifeCycleStatusId', '=', 'ItemTech.LifeCycleStatusId')
                    ->join(ADDRESSBOOK_ALIAS, 'ab.AddressBookId', '=', 'ItemTech.AddressBookId')
                    ->join(TECHTYPE_ALIAS, 'tt.TechTypesId', '=', 'ItemTech.TechTypesId')
                    ->join(BRAND_PRODUCT_MASTER_ALIAS, 'bpm.BrandProductId', '=', 'ItemTech.BrandProductId')
                    ->join(BRAND_ALIAS, 'b.BrandId', '=', 'bpm.BrandId')
                    ->whereIn('ItemTech.BrandId', $brands)
                    ->when(!$request->Country, fn($q) => $q->selectRaw('ab.Country, count(distinct ItemTech.ItemTechId) TotalAssetId,
                                                                            (select count(distinct cit.ItemTechId) from ContractItemTech
                                                                            cit join Contract c on c.ContractId = cit.ContractId join
                                                                            ItemTech ite on ite.ItemTechId = cit.ItemTechId join AddressBook as abo
                                                                            on abo.AddressBookId=ite.AddressBookId where abo.Country=ab.Country
                                                                            and c.ContractStatusId in (?,?,?) and ite.ItemTechStatus <> ?
                                                                            and c.CompanyIdTo = ? and ite.BrandId in
                                                                            (select BrandId from CompanyBrand where CompanyId = ?)) as SharedAssetId', [Contract::ACCEPTED, Contract::ACTIVE, Contract::CANCEL_REQUEST, ItemTech::DELETED, $this->companyId, $this->companyId]))
                    ->when(count($request->Filter['Country']), fn($q) => $q->whereIn('ab.Country', $request->Filter['Country']))
                    ->when(count($request->Filter['State']), fn($q) => $q->where(fn($q) => $q->whereIn('ab.Country', $request->Filter['Country'])->orWhere('ab.Country', $request->Country))
                        ->when(count($request->Filter['State']) == 1 && in_array(null, $request->Filter['State']), fn($q) => $q->whereNull('ab.State'))
                        ->when(count($request->Filter['State']) > 1 && in_array(null, $request->Filter['State']), fn($q) => $q->where(fn($q) => $q->whereNull('ab.State')->whereIn('ab.State', array_filter($request->Filter['State'], fn($e) => $e != null), 'or')))
                        ->when(count($request->Filter['State']) >= 1 && !in_array(null, $request->Filter['State']), fn($q) => $q->whereIn('ab.State', $request->Filter['State'])))
                    ->when(count($request->Filter['City']), fn($q) => $q->where(fn($q) => $q->where(fn($q) => $q->whereIn('ab.Country', $request->Filter['Country'])->orWhere('ab.Country', $request->Country))->where(fn($q) => $q->whereIn('ab.State', $request->Filter['State'])->orWhere('ab.State', $request->State)))
                        ->when(count($request->Filter['City']) == 1 && in_array(null, $request->Filter['City']), fn($q) => $q->whereNull('ab.City')))
                    ->when(count($request->Filter['City']) > 1 && in_array(null, $request->Filter['City']), fn($q) => $q->where(fn($q) => $q->whereNull('ab.City')->whereIn('ab.City', array_filter($request->Filter['City'], fn($e) => $e != null), 'or')))
                    ->when(count($request->Filter['City']) >= 1 && !in_array(null, $request->Filter['City']), fn($q) => $q->whereIn('ab.City', $request->Filter['City']))
                    // ->where(['Contract.ContractStatusId' => 8, 'Contract.ClientIdTo' => $clientId, 'Contract.CompanyIdTo' => $companyId])
                    ->when($request->has('Brand') && count($request->Brand), fn($q) => $q->whereIn('b.BrandName', $request->Brand))
                    ->when($request->has('Status') && count($request->Status), fn($q) => $q->whereIn('ls.LifeCycleStatusName', $request->Status))
                    ->when($request->has('TechType') && count($request->TechType), fn($q) => $q->whereIn('tt.TechType', $request->TechType))
                    ->when(($request->Country || ($request->Country && $request->Filter['State'])) && !$request->has('State') && !$request->has('City'), fn($q) => $q->selectRaw('ab.State, count(distinct ItemTech.ItemTechId) TotalAssetId, (select count(distinct cit.ItemTechId) from ContractItemTech
                                                                            cit join Contract c on c.ContractId = cit.ContractId join
                                                                            ItemTech ite on ite.ItemTechId = cit.ItemTechId join AddressBook as abo
                                                                            on abo.AddressBookId=ite.AddressBookId where abo.State=ab.State and abo.Country = ? and
                                                                            ite.ItemTechStatus <> ? and c.ContractStatusId in (?,?,?) and c.CompanyIdTo = ? and ite.BrandId in
                                                                            (select BrandId from CompanyBrand where CompanyId = ?)) as SharedAssetId', [$request->Country, ItemTech::DELETED, Contract::ACCEPTED, Contract::ACTIVE, Contract::CANCEL_REQUEST, $this->companyId, $this->companyId])->where('ab.Country', $request->Country))
                    ->when($request->Country && ($request->has('State') && !$request->State || ($request->has('State') && !$request->State && $request->Filter['City'])) && !$request->has('City'), fn($q) => $q->selectRaw('ab.City, count(distinct ItemTech.ItemTechId) TotalAssetId, (select count(distinct cit.ItemTechId) from ContractItemTech
                                                                            cit join Contract c on c.ContractId = cit.ContractId join
                                                                            ItemTech ite on ite.ItemTechId = cit.ItemTechId join AddressBook as abo
                                                                            on abo.AddressBookId=ite.AddressBookId where abo.State is null and ite.ItemTechStatus <> ?
                                                                            and abo.Country = ? and c.ContractStatusId in (?,?,?) and c.CompanyIdTo = ? and ite.BrandId in
                                                                            (select BrandId from CompanyBrand where CompanyId = ?)) as SharedAssetId', [ItemTech::DELETED, $request->Country, Contract::ACCEPTED, Contract::ACTIVE, Contract::CANCEL_REQUEST, $this->companyId, $this->companyId])->whereNull('ab.State')->where('ab.Country', $request->Country))
                    ->when($request->Country && ($request->State || ($request->State && $request->Filter['City'])) && !$request->has('City'), fn($q) => $q->selectRaw('ab.City, count(distinct ItemTech.ItemTechId) TotalAssetId, (select count(distinct cit.ItemTechId) from ContractItemTech
                                                                            cit join Contract c on c.ContractId = cit.ContractId join
                                                                            ItemTech ite on ite.ItemTechId = cit.ItemTechId join AddressBook as abo
                                                                            on abo.AddressBookId=ite.AddressBookId where abo.City=ab.City and abo.State = ? and abo.Country = ?
                                                                            and c.ContractStatusId in (?,?,?) and ite.ItemTechStatus <> ? and c.CompanyIdTo = ? and ite.BrandId in
                                                                            (select BrandId from CompanyBrand where CompanyId = ?)) as SharedAssetId', [$request->State, $request->Country, Contract::ACCEPTED, Contract::ACTIVE, Contract::CANCEL_REQUEST, ItemTech::DELETED, $this->companyId, $this->companyId])->where('ab.State', $request->State)->where('ab.Country', $request->Country))
                    ->when($request->Country && $request->State && $request->has('City') && !$request->City, fn($q) => $q->selectRaw('ab.StreetAddress2, count(distinct ItemTech.ItemTechId) TotalAssetId, (select count(distinct cit.ItemTechId) from ContractItemTech
                                                                            cit join Contract c on c.ContractId = cit.ContractId join
                                                                            ItemTech ite on ite.ItemTechId = cit.ItemTechId join AddressBook as abo
                                                                            on abo.AddressBookId=ite.AddressBookId where abo.Country=? and abo.State = ? and abo.City is null
                                                                            and c.ContractStatusId in (?,?,?) and ite.ItemTechStatus <> ? and c.CompanyIdTo = ? and ite.BrandId in
                                                                            (select BrandId from CompanyBrand where CompanyId = ?)) as SharedAssetId', [$request->Country, $request->State, Contract::ACCEPTED, Contract::ACTIVE, Contract::CANCEL_REQUEST, ItemTech::DELETED, $this->companyId, $this->companyId])->where('ab.State', $request->State)->whereNull('ab.City')->where('ab.Country', $request->Country))
                    ->when($request->Country && $request->State && $request->has('City') && $request->City, fn($q) => $q->selectRaw('ab.StreetAddress2, count(distinct ItemTech.ItemTechId) TotalAssetId, (select count(distinct cit.ItemTechId) from ContractItemTech
                                                                            cit join Contract c on c.ContractId = cit.ContractId join
                                                                            ItemTech ite on ite.ItemTechId = cit.ItemTechId join AddressBook as abo
                                                                            on abo.AddressBookId=ite.AddressBookId where abo.Country=? and abo.State = ? and abo.City = ?
                                                                            and c.ContractStatusId in (?,?,?) and ite.ItemTechStatus <> ? and c.CompanyIdTo = ? and ite.BrandId in
                                                                            (select BrandId from CompanyBrand where CompanyId = ?)) as SharedAssetId', [$request->Country, $request->State, $request->City, Contract::ACCEPTED, Contract::ACTIVE, Contract::CANCEL_REQUEST, ItemTech::DELETED, $this->companyId, $this->companyId])->where('ab.State', $request->State)->where('ab.City', $request->City)->where('ab.Country', $request->Country))
                    ->when($request->Country && $request->has('State') && !$request->State && $request->City, fn($q) => $q->selectRaw('ab.StreetAddress2, count(distinct ItemTech.ItemTechId) TotalAssetId, (select count(distinct cit.ItemTechId) from ContractItemTech
                                                                            cit join Contract c on c.ContractId = cit.ContractId join
                                                                            ItemTech ite on ite.ItemTechId = cit.ItemTechId join AddressBook as abo
                                                                            on abo.AddressBookId=ite.AddressBookId where abo.Country=ab.Country
                                                                            and c.ContractStatusId in (?,?,?) and ite.ItemTechStatus <> ? and c.CompanyIdTo = ? and ite.BrandId in
                                                                            (select BrandId from CompanyBrand where CompanyId = ?)) as SharedAssetId', [Contract::ACCEPTED, Contract::ACTIVE, Contract::CANCEL_REQUEST, ItemTech::DELETED, $this->companyId, $this->companyId])->whereNull('ab.State')->where('ab.City', $request->City)->where('ab.Country', $request->Country))
                    ->when($request->Country && $request->has('State') && !$request->State && $request->has('City') && !$request->City, fn($q) => $q->selectRaw('ab.StreetAddress2, count(distinct ItemTech.ItemTechId) TotalAssetId, (select count(distinct cit.ItemTechId) from ContractItemTech
                                                                            cit join Contract c on c.ContractId = cit.ContractId join
                                                                            ItemTech ite on ite.ItemTechId = cit.ItemTechId join AddressBook as abo
                                                                            on abo.AddressBookId=ite.AddressBookId where abo.Country=ab.Country
                                                                            and c.ContractStatusId in (?,?,?) and ite.ItemTechStatus <> ? and c.CompanyIdTo = ? and ite.BrandId in
                                                                            (select BrandId from CompanyBrand where CompanyId = ?)) as SharedAssetId', [Contract::ACCEPTED, Contract::ACTIVE, Contract::CANCEL_REQUEST, ItemTech::DELETED, $this->companyId, $this->companyId])->whereNull('ab.State')->whereNull('ab.City')->where('ab.Country', $request->Country))
                    ->groupByRaw('1,3')->get();
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * get shared assets list filtered by state, city, country
     */
    private function getAssetsFilterByStateCityCountry($request)
    {
        try {
            return $this->sharedAssetsQuery($this->userClientLink, $request, 'filterCityStateCountry')
                ->when($request->Country, fn($q) => $q->where('AddressBook.Country', $request->Country))
                ->when($request->has('State') && $request->State, fn($q) => $q->where(['AddressBook.Country' => $request->Country, 'AddressBook.State' => $request->State]))
                ->when($request->has('State') && !$request->State, fn($q) => $q->where('AddressBook.Country', $request->Country)->whereNull('AddressBook.State'))
                ->when($request->has('City') && !$request->City, fn($q) => $q->where(['AddressBook.Country' => $request->Country, 'AddressBook.State' => $request->State])->whereNull('AddressBook.City'))
                ->when($request->has('City') && $request->City, fn($q) => $q->where(['AddressBook.Country' => $request->Country, 'AddressBook.State' => $request->State, 'AddressBook.City' => $request->City]))
                ->when($request->has('AddressLine2') && !$request->AddressLine2, fn($q) => $q->where(['AddressBook.Country' => $request->Country, 'AddressBook.State' => $request->State, 'AddressBook.City' => $request->City])->whereNull('AddressBook.StreetAddress2'))
                ->when($request->has('AddressLine2') && $request->AddressLine2, fn($q) => $q->where(['AddressBook.Country' => $request->Country, 'AddressBook.State' => $request->State, 'AddressBook.City' => $request->City, 'AddressBook.StreetAddress2' => $request->AddressLine2]))
                ->groupByRaw('1,2,3,4,5,6,7,8,9,10,11,12,13,14,15,16,17')
                ->paginate($request->PerPage ? $request->PerPage : ItemTech::PAGE_COUNT_10, ['*'], 'Page');
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }
    /**
     * get assets data according to group
     * segregate according to group name and product name
     */
    public function assetDataByGroup($request)
    {
        try {

            $clientIds = CompanyClientLink::when($request->CompanyId, fn($q) => $q->where('CompanyId', $request->CompanyId))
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
                ->when(
                    $request->Country &&
                        !$request->has('State'),
                    fn($q) => $q->join(
                        'AddressBook',
                        'ItemTech.AddressBookId',
                        '=',
                        'AddressBook.AddressBookId'
                    )->where('AddressBook.Country', $request->Country)
                )
                ->when(
                    $request->Country &&
                        $request->State &&
                        !$request->has('City'),
                    fn($q) => $q->join(
                        'AddressBook',
                        'ItemTech.AddressBookId',
                        '=',
                        'AddressBook.AddressBookId'
                    )
                        ->where(['AddressBook.Country' => $request->Country, 'AddressBook.State' => $request->State])
                )
                ->when(
                    $request->Country &&
                        $request->State &&
                        $request->City,
                    fn($q) => $q->join(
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
                            ]
                        )
                )
                ->join(TECHGROUP_ALIAS, 'tg.TechGroupId', '=', 'bpm.TechGroupId')
                ->when(
                    count($request->filter['Brand']),
                    fn($q) => $q->join(BRAND_ALIAS, 'b.BrandId', '=', 'ItemTech.BrandId')
                        ->whereIn('b.BrandName', $request->filter['Brand'])
                )
                ->when(
                    count($request->filter['TechType']),
                    fn($q) => $q->join(TECHTYPE_ALIAS, 'tt.TechTypesId', '=', 'ItemTech.TechTypesId')
                        ->whereIn('tt.TechType', $request->filter['TechType'])
                )
                ->when(
                    count($request->filter['Status']),
                    fn($q) => $q->join(
                        LIFECYCLESTATUS_ALIAS,
                        'lcs.LifeCycleStatusId',
                        '=',
                        'ItemTech.LifeCycleStatusId'
                    )->whereIn('lcs.LifeCycleStatusName', $request->filter['Status'])
                )
                ->when($request->CompanyId, fn($q) => $q->whereIn('ItemTech.ClientId', $clientIds))
                ->whereIn('ItemTech.BrandId', $brands)
                ->whereNotIn('ItemTech.LifeCycleStatusId', [ItemTech::DISPOSED, ItemTech::NOTREQUIRED])
                ->where('ItemTechStatus', '<>', 'Deleted')
                ->select('ItemTech.ItemTechId', 'ItemTech.ClientId', 'tg.GroupName')
                ->distinct()
                ->get()->groupBy('GroupName')->toArray();
            $sharedAssets = Contract::join('ContractItemTech as cit', 'cit.ContractId', '=', 'Contract.ContractId')
                ->join('ItemTech', 'ItemTech.ItemTechId', '=', 'cit.ItemTechId')
                ->when(
                    $request->Country &&
                        !$request->has('State'),
                    fn($q) => $q->join('AddressBook', 'ItemTech.AddressBookId', '=', 'AddressBook.AddressBookId')
                        ->where('AddressBook.Country', $request->Country)
                )
                ->when(
                    $request->Country &&
                        $request->State &&
                        !$request->has('City'),
                    fn($q) => $q->join('AddressBook', 'ItemTech.AddressBookId', '=', 'AddressBook.AddressBookId')
                        ->where(['AddressBook.Country' => $request->Country, 'AddressBook.State' => $request->State])
                )
                ->when(
                    $request->Country
                        && $request->State
                        && $request->City,
                    fn($q) => $q->join('AddressBook', 'ItemTech.AddressBookId', '=', 'AddressBook.AddressBookId')
                        ->where(
                            [
                                'AddressBook.Country' => $request->Country,
                                'AddressBook.State' => $request->State,
                                'AddressBook.City' => $request->City
                            ]
                        )
                )
                ->join(BRAND_PRODUCT_MASTER_ALIAS, 'bpm.BrandProductId', '=', 'ItemTech.BrandProductId')
                ->join(TECHGROUP_ALIAS, 'tg.TechGroupId', '=', 'bpm.TechGroupId')
                ->when(
                    count($request->filter['Brand']),
                    fn($q) => $q->join(BRAND_ALIAS, 'b.BrandId', '=', 'ItemTech.BrandId')
                        ->whereIn('b.BrandName', $request->filter['Brand'])
                )
                ->when(
                    count($request->filter['TechType']),
                    fn($q) => $q->join(TECHTYPE_ALIAS, 'tt.TechTypesId', '=', 'ItemTech.TechTypesId')
                        ->whereIn('tt.TechType', $request->filter['TechType'])
                )
                ->when(
                    count($request->filter['Status']),
                    fn($q) => $q->join(
                        LIFECYCLESTATUS_ALIAS,
                        'lcs.LifeCycleStatusId',
                        '=',
                        'ItemTech.LifeCycleStatusId'
                    )->whereIn('lcs.LifeCycleStatusName', $request->filter['Status'])
                )
                ->when($request->CompanyId, fn($q) => $q->whereIn('ItemTech.ClientId', $clientIds))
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
                        $techGroupsWithParents->groupBy('ParentName')->toArray()
                    );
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
            throw new \Exception($e->getMessage());
        }
    }

    private function getFilterByProduct($request)
    {
        try {
            return $this->getAllGroups($request);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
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
                    fn($q) => $q->where('TechGroupParentId', '=', null)
                )->when(isset($request->Type) &&
                    $request->Type == 'Click' &&
                    $request->TechGroupName, function ($query) use ($resultid) {
                    $query->where('TechGroupParentId', $resultid);
                })->when(
                    isset($request->Type) &&
                        $request->Type == 'Search' &&
                        $request->TechGroupName,
                    function ($query) use ($resultid) {
                        $query->where('TechGroupChildId', $resultid);
                    }
                )
                ->get()
                ->toArray();

            if ($request->Type) {
                return ['Children' => $techGroups, 'Breadcrumb' => $breadcrumb];
            }

            return $techGroups;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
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
            throw new \Exception($e->getMessage());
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
            throw new \Exception($e->getMessage());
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
                    fn($q) => $q->where('Contract.CompanyIdFrom', $request->CompanyIdFrom)
                )
                ->when(
                    $request->has('ClientIdFrom') && $request->ClientIdFrom,
                    fn($q) => $q->where('Contract.ClientIdFrom', $request->ClientIdFrom)
                )
                ->distinct()
                ->pluck('Brand.BrandName')->toArray();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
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
            throw new \Exception($e->getMessage());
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
            throw new \Exception($e->getMessage());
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
                ->when($request->CompanyId, fn($q) => $q->where('ItemTech.ClientId', $clientId))
                ->when(
                    $request->Country &&
                        !$request->has('State'),
                    fn($q) => $q->join('AddressBook', 'ItemTech.AddressBookId', '=', 'AddressBook.AddressBookId')
                        ->where('AddressBook.Country', $request->Country)
                )
                ->when(
                    $request->Country &&
                        $request->State &&
                        !$request->has('City'),
                    fn($q) => $q->join('AddressBook', 'ItemTech.AddressBookId', '=', 'AddressBook.AddressBookId')
                        ->where(['AddressBook.Country' => $request->Country, 'AddressBook.State' => $request->State])
                )
                ->when(
                    $request->Country &&
                        $request->State &&
                        $request->City,
                    fn($q) => $q->join('AddressBook', 'ItemTech.AddressBookId', '=', 'AddressBook.AddressBookId')
                        ->where(
                            [
                                'AddressBook.Country' => $request->Country,
                                'AddressBook.State' => $request->State,
                                'AddressBook.City' => $request->City
                            ]
                        )
                )
                ->when(
                    count($request->filter['Brand']),
                    fn($q) => $q->join(BRAND_ALIAS, 'b.BrandId', '=', 'ItemTech.BrandId')
                        ->whereIn('b.BrandName', $request->filter['Brand'])
                )
                ->when(
                    count($request->filter['TechType']),
                    fn($q) => $q->join(TECHTYPE_ALIAS, 'tt.TechTypesId', '=', 'ItemTech.TechTypesId')
                        ->whereIn('tt.TechType', $request->filter['TechType'])
                )
                ->when(
                    count($request->filter['Status']),
                    fn($q) => $q->join(
                        LIFECYCLESTATUS_ALIAS,
                        'lcs.LifeCycleStatusId',
                        '=',
                        'ItemTech.LifeCycleStatusId'
                    )
                        ->whereIn('lcs.LifeCycleStatusName', $request->filter['Status'])
                )
                ->where('ItemTech.ItemTechStatus', '<>', ItemTech::DELETED)
                ->select('bpm.ProductId', 'bpm.BrandProductId')
                ->groupByRaw('1,2')
                ->get();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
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
            throw new \Exception($e->getMessage());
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
                $hierarchy->where(
                    'TechGroupChildId',
                    $group->TechGroupParentId
                )->first()
            );
            $data['TechGroupId'] = $group->TechGroupChildId;
            $data['GroupName'] = $hierarchy->where('TechGroupChildId', $group->TechGroupChildId)
                ->first()->GroupName;
            array_push($groups, $data);
            return $groups;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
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
            return ItemTech::join(TECHGROUP_ALIAS, 'tg.TechGroupId', '=', 'ItemTech.TechGroupId')
                ->whereIn('ItemTech.BrandId', $brandIds)
                ->join('TechGroupHierarchy as tgh', 'tgh.TechGroupChildId', '=', 'ItemTech.TechGroupId')
                ->where('tg.GroupName', 'like', "%{$input}%")
                ->when($request->CompanyId, fn($q) => $q->where('ItemTech.ClientId', $clientId))
                ->when(
                    $request->Country &&
                        !$request->has('State'),
                    fn($q) => $q->join('AddressBook', 'ItemTech.AddressBookId', '=', 'AddressBook.AddressBookId')
                        ->where('AddressBook.Country', $request->Country)
                )
                ->when(
                    $request->Country &&
                        $request->State &&
                        !$request->has('City'),
                    fn($q) => $q->join('AddressBook', 'ItemTech.AddressBookId', '=', 'AddressBook.AddressBookId')
                        ->where(['AddressBook.Country' => $request->Country, 'AddressBook.State' => $request->State])
                )
                ->when(
                    $request->Country &&
                        $request->State &&
                        $request->City,
                    fn($q) => $q->join('AddressBook', 'ItemTech.AddressBookId', '=', 'AddressBook.AddressBookId')
                        ->where(
                            [
                                'AddressBook.Country' => $request->Country,
                                'AddressBook.State' => $request->State,
                                'AddressBook.City' => $request->City
                            ]
                        )
                )
                ->when(
                    count($request->filter['Brand']),
                    fn($q) => $q->join(BRAND_ALIAS, 'b.BrandId', '=', 'ItemTech.BrandId')
                        ->whereIn('b.BrandName', $request->filter['Brand'])
                )
                ->when(
                    count($request->filter['TechType']),
                    fn($q) => $q->join(TECHTYPE_ALIAS, 'tt.TechTypesId', '=', 'ItemTech.TechTypesId')
                        ->whereIn('tt.TechType', $request->filter['TechType'])
                )
                ->when(
                    count($request->filter['Status']),
                    fn($q) => $q->join(
                        LIFECYCLESTATUS_ALIAS,
                        'lcs.LifeCycleStatusId',
                        '=',
                        'ItemTech.LifeCycleStatusId'
                    )->whereIn('lcs.LifeCycleStatusName', $request->filter['Status'])
                )
                ->where('ItemTech.ItemTechStatus', '<>', 'Deleted')
                ->select('tgh.TechGroupChildId', 'tgh.TechGroupParentId')
                ->groupBy('tgh.TechGroupChildId', 'tgh.TechGroupParentId')
                ->get();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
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
                ->join(TECHGROUP_ALIAS, 'tg.TechGroupId', '=', 'bpm.TechGroupId')
                ->when($request->TechGroupName, fn($q) => $q->where('tg.GroupName', $request->TechGroupName))
                ->when($request->ProductId, fn($q) => $q->where('bpm.ProductId', $request->ProductId))
                ->when($request->CompanyId, fn($q) => $q->selectRaw('bpm.ProductId,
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
                ->when($request->Country, fn($q) => $q->selectRaw('bpm.ProductId,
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
                ->when(!$request->Country && !$request->CompanyId, fn($q) => $q->selectRaw('bpm.ProductId,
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
            throw new \Exception($e->getMessage());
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
                ->when(count($request->Filter['Country']), fn($q) => $q->whereIn('ab.Country', $request->Filter['Country']))
                ->when(count($request->Filter['State']), fn($q) => $q->whereIn('ab.Country', $request->Filter['Country'])->whereIn('ab.State', $request->Filter['State']))
                ->when(count($request->Filter['City']), fn($q) => $q->whereIn('ab.Country', $request->Filter['Country'])->whereIn('ab.State', $request->Filter['State'])->whereIn('ab.City', $request->Filter['City']))
                ->when(!$request->has('Country') && !count($request->Filter['State']), fn($q) => $q->selectRaw('ab.Country as CountryName, (select count(distinct CompanyAddress.CompanyId) from CompanyAddress join AddressBook on
                                                            AddressBook.AddressBookId = CompanyAddress.AddressBookId join ItemTech on
                                                            ItemTech.AddressBookId = CompanyAddress.AddressBookId
                                                            where ab.Country = AddressBook.Country and AddressBook.LocationReference = "*Main Office"
                                                            and ItemTech.BrandId in (' . join(',', $brands) . ')) as Partners,
                                                            (select count(distinct ItemTechId) from ItemTech it join
                                                            AddressBook as abo on abo.AddressBookId = it.AddressBookId
                                                            where abo.Country = ab.Country and it.ItemTechStatus <> ? and it.BrandId in (' . join(',', $brands) . ')) as Products', [ItemTech::DELETED])->groupByRaw('1'))
                ->when($request->Country && (!$request->State || ($request->State && $request->City)) && !count($request->Filter['City']), fn($q) => $q->selectRaw('ab.State, (select count(distinct CompanyAddress.CompanyId) from CompanyAddress join AddressBook on
                                                            AddressBook.AddressBookId = CompanyAddress.AddressBookId join ItemTech on
                                                            ItemTech.AddressBookId = CompanyAddress.AddressBookId
                                                            where ab.Country = AddressBook.Country and (case when ab.State is not null then ab.State = AddressBook.State else AddressBook.State is null end) and AddressBook.LocationReference = "*Main Office"
                                                            and ItemTech.BrandId in (' . join(',', $brands) . ')) as Partners, (select count(distinct ItemTechId) from ItemTech it join
                                                            AddressBook as abo on abo.AddressBookId = it.AddressBookId
                                                            where abo.Country = ab.Country and it.ItemTechStatus <> ? and (case when ab.State is not null then ab.State = abo.State else abo.State is null end) and it.BrandId in (' . join(',', $brands) . ')) as Products', [ItemTech::DELETED])->where('ab.Country', $request->Country)->groupBy('ab.State', 'Partners', 'Products'))
                ->when($request->Country && ($request->State || count($request->Filter['City'])), fn($q) => $q->selectRaw(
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
            throw new \Exception($e->getMessage());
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
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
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
                DB::table(config('database.connections.mysql_ocs.database') . '.matched_assets')->insert([
                    'ENTITYID' => $request->ID,
                    'ENTITY' => $request->Entity,
                    'MATCH_TYPE' => 'Created',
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
                if ($contract->IsDynamic && !property_exists($request, 'AssetDiscoverySoftwareFromCommand')) {
                    // Emit socket event for all partner with active contract
                    GetMemberAndPartnerForSharedAssets::dispatch(
                        auth('api')->user()->UserId,
                        $contract->ClientIdTo,
                        $request->ItemTechId
                    );
                }
            }
            // Emit socket for all team members:-
            if (!property_exists($request, 'AssetDiscoverySoftwareFromCommand')) {
                GetMemberAndPartnerForSharedAssets::dispatch(
                    auth('api')->user()->UserId,
                    auth('api')->user()->userClientLink->ClientId,
                    $request->ItemTechId
                );
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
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
            throw new \Exception($e->getMessage());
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
            if ($linkedCollection) {
                $dlink = ItemTechHierarchy::find($linkedCollection->ItemTechHierarchyId);
                $dlink->ItemTechHierarchyStatus = 'Deleted';
                $dlink->save();

                return [
                    'dlinkasset' => $dlink,
                    'linkedAssetStatus'  =>  self::checkforLinkAssets($iteamTech)
                        ? true
                        : false
                ];
            }
            return null;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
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
            throw new \Exception($e->getMessage());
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
                    'FileFormat as Format'
                )
                ->first();
            $headers = [
                'Content-Type'        => 'application/png',
                'Content-Disposition' => 'attachment; filename="' . $item->ItemTechId . '_qr.png' . '"',
            ];
            Storage::disk('s3')->get($item->Url);
            return \Response::make(Storage::disk('s3')->get($item->Url), 200, $headers);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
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
                $uniqueId = hash('sha256', $item->ItemTechId);
                $fileName = $uniqueId . '_qr.' . $item->Format;
                return Storage::download(
                    config('aithentic.utility.storage.technology') .
                    '-scan-qr-images/' . $fileName,
                    $fileName
                );
            } else {
                return false;
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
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
            throw new \Exception($e->getMessage());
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
            throw new \Exception($e->getMessage());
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
            throw new \Exception($e->getMessage());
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
            throw new \Exception($e->getMessage());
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
                    ->when($request->TechTypesId, fn($q) => $q->where('TechTypesId', $request->TechTypesId))
                    ->when($request->BrandId, fn($q) => $q->where('BrandId', $request->BrandId))
                    ->when($request->SearchInput, fn($q) => $q->where('GroupName', 'like', "%{$request->SearchInput}%"))
                    ->when($request->LastGroupId, fn($q) => $q->where('TechGroupId', '>', $request->LastGroupId))
                    ->select('GroupName', 'TechGroupId')
                    ->distinct()->limit(BrandProductMasterView::PAGE_COUNT)
                    ->orderBy('TechGroupId', 'asc')
                    ->get()->toArray();
            }
            return $techGroupList;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * validate product information
     */
    public static function validateBulkProducts($request) //NOSONAR
    {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            $res = [];
            $upload = true;
            $brandProductsErr = [];

            foreach ($request->Products as $data) {
                $productExistInGrid = false;
                $data = (object)$data;
                $data->ValidationErrors = [];
                $data->ValidationWarnings = [];

                // Check if the product exists in the grid for the brand
                $productExistInGrid = self::checkProductExistence(
                    $data,
                    $brandProductsErr
                );

                $data->Validation = "";
                $data->ValidationErrors = "";

                // Validate the presence of necessary data fields in the product.
                self::checkProductDataFields($data);

                $brand = Brand::where('BrandName', $data->Brand)
                    ->first(['BrandStatus', 'BrandId']);

                // Check if the product can be edited
                $data->ValidationErrors = self::checkProductEditability(
                    $data,
                    $clientId,
                    $data->ProductName
                );

                // Retrieve product details and perform validation.
                $product = self::getProductDetails($data, $brand);
                $errors = self::validateProductData(
                    $data,
                    $product,
                    $clientId,
                    $brand,
                    $productExistInGrid
                );

                $data->ValidationErrors = implode(', ', generateErrors($errors['errors']));
                $data->ValidationWarnings = implode(', ', generateWarnings($errors['warnings']));

                // Determine if the product can be uploaded based on the validation results.
                if ($request->Upload && !$errors['errors']) {
                    $data->Upload = __('message.upload_prepared');
                } else {
                    $data->Upload = $errors['errors'] ? "" : __('message.upload_prepared');
                    $upload = false;
                }

                array_push($res, $data);
            }

            return [
                'data' => $res,
                'Upload' => $upload
            ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }


    /**
     * insert product bulk import data
     */
    public static function insertBulkProducts($request) //NOSONAR
    {
        try {
            $res = [];
            $uiRes = [];
            $isBulkEdit = false;
            $brandProductData = [];
            $loggedInUser = auth('api')->user();
            $technology = new Technology();
            foreach ($request->Products['data'] as $product) {
                if (array_key_exists('UI', $request->Products) && $request->Products['UI']) {
                    $nonUIData['Products'] = [$product];
                    $nonUIDataRequest = new Request();
                    $nonUIDataRequest->replace($nonUIData);
                    $product = (array)$technology->validateBulkProducts($nonUIDataRequest)['data'][0];
                }
                $isBulkEdit = isset($product['BrandProductId']) ? true : false;
                if (!$product['ValidationErrors']) {
                    $brand = Brand::where('BrandName', $product['Brand'])->first('BrandId');
                    $techGroup = DB::table('TechGroup')
                        ->where('GroupName', $product['TechGroup'])
                        ->first('TechGroupId');
                    $techType = DB::table('TechTypes')->where('TechType', $product['TechType'])->first('TechTypesId');
                    $product['BrandId'] = $brand ? $brand->BrandId : null;
                    $product['TechTypesId'] = $techType ? $techType->TechTypesId : null;
                    $product['TechGroupId'] = $techGroup ? $techGroup->TechGroupId : null;
                    $req = new Request;
                    $req->merge($product);
                    $req->merge(['isBulk' =>  true]);
                    try {
                        $brandProduct = self::addUpdateProduct($req);
                        array_push($brandProductData, $brandProduct);
                        if ($brandProduct) {
                            $product = (object)$product;
                            $product->Upload = __('message.upload_success');
                            if (array_key_exists('UI', $request->Products) && $request->Products['UI']) {
                                $uiRes['BrandProductId'] = $brandProduct->BrandProductId;
                                $uiRes['Success'] = 'true';
                                $uiRes['Reason'] = __('message.upload_success');
                            }
                        }
                    } catch (\Exception $e) {
                        $data['UploadMessage'] = __('message.upload_failed');
                        if (array_key_exists('UI', $request->Products) && $request->Products['UI']) {
                            $uiRes['BrandProductId'] = '';
                            $uiRes['Success'] = 'false';
                            $uiRes['Reason'] = $e->getMessage();
                        }
                    }
                } else {
                    if (array_key_exists('UI', $request->Products) && $request->Products['UI']) {
                        $uiRes['BrandProductId'] = '';
                        $uiRes['Success'] = 'false';
                        $uiRes['Reason'] = $product['ValidationErrors'];
                    } else {
                        $product = (object)$product;
                        $product->Upload = __('message.upload_failed');
                    }
                }
                array_push(
                    $res,
                    (
                        array_key_exists('UI', $request->Products) &&
                        $request->Products['UI']
                    ) ?
                        $uiRes :
                        $product
                );
            }
            if (count($brandProductData)) {
                event(new ProductDataQueuedEvent($brandProductData, $isBulkEdit ? 'bulkUpdate' : 'bulkUpload'));
            }
            $users = findTeamMembers($loggedInUser->userClientLink->ClientId, '', ACTIVE);
            foreach ($users as $user) {
                ExportFiles::dispatch(PRODUCT_LISTING, [], $loggedInUser, BULK, $user);
            }
            return ['response' => $res, 'isBulkEdit' => $isBulkEdit];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * load assets with attributes for bulk edit
     * @param ItemTechId
     * @return array
     */
    public function bulkAssets($request)
    {
        try {
            $response = [];
            foreach ($request->ItemTechId as $itemTechId) {
                $itemTechRequest = new stdClass;
                $itemTechRequest->ItemTechId = $itemTechId;
                $itemTechRequest->BulkEdit =  true;
                array_push($response, $this->getItemTech($itemTechRequest));
            }
            return $response;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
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
                ->join(BRAND_ALIAS, 'b.BrandId', 'bpm.BrandId')
                ->join(TECHTYPE_ALIAS, 'tt.TechTypesId', 'bpm.TechTypesId')
                ->join(TECHGROUP_ALIAS, 'tg.TechGroupId', 'bpm.TechGroupId')
                ->whereIn('ItemTechId', $request->ItemTechId)
                ->orderByRaw('TechType ASC, GroupName ASC, BrandName ASC, ProductId ASC')
                ->pluck('ItemTechId')->toArray();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * validate bulk edit assets
     * @SuppressWarnings("php:S3776","php:S1541","php:S138")
     */
    public function validateEditAssets($request)
    {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            $res = [];
            $asset_array = [];
            $paymentAttributes = [
                'BudgetPaymentValue' => 'Budget payment value',
                'LastActualPaymentValue' => 'Actual payment value'
            ];
            foreach ($request->Data as $data) {
                $err = [];
                $validationError = [];
                $requiredFields = [];
                $requiredWarnings = [];
                $validationWarning = [];
                $invalidErr = [];
                $inactiveErr = [];
                $invalidlengthErr = [];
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

                if (
                    !property_exists($data, 'TechnologyType') ||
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

                if (
                    !property_exists($data, 'TechnologyGroup') ||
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

                if (
                    !property_exists($data, 'ModelProductName') ||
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
                    array_push($requiredWarnings, SUPPORT_PARTNER);
                }
                if (isset($data->SupportPartnerName) && $data->SupportPartnerName) {
                    $compId = Company::where('CompanyName', $data->SupportPartnerName)->first();
                    if (!$compId) {
                        array_push($invalidErr, SUPPORT_PARTNER);
                    } else {
                        $support = PartnerDetails::where(['CompanyId' => $compId->CompanyId, 'ClientId' => $clientId, 'RoleId' => 4])->first();
                        if (!$support) {
                            array_push($invalidErr, SUPPORT_PARTNER);
                        } elseif ($support->Status == PartnerDetails::INACTIVE) {
                            array_push($inactiveErr, SUPPORT_PARTNER);
                        } elseif ($support->Status == PartnerDetails::DELETED) {
                            array_push($deletedErr, SUPPORT_PARTNER);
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
                    if (isset($data->AssetId) && strlen($data->AssetId) > 200) {
                        array_push(
                            $invalidlengthErr,
                            __(
                                'message.length_should_not_be_more_then',
                                ['name' => 'Asset Id', 'value' => '200']
                            )
                        );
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

                // Payment Attribute Validations
                foreach ($paymentAttributes as $attribute => $message) {
                    if (isset($data->$attribute) && $data->$attribute) {
                        $errors = checkPaymentAttr($data->$attribute, $message);
                        foreach ($errors as $errorKey => $errorValue) {
                            array_push($$errorKey, $errorValue); //NOSONAR
                        }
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
                if (isset($data->CostCenter) && strlen($data->CostCenter) > 50) {
                    array_push(
                        $invalidlengthErr,
                        __(
                            'message.length_should_not_be_more_then',
                            ['name' => 'Cost Center', 'value' => '50']
                        )
                    );
                }
                //Order Number length validation error
                if (isset($data->PurchaseOrderNo) && strlen($data->PurchaseOrderNo) > 125) {
                    array_push(
                        $invalidlengthErr,
                        __(
                            'message.length_should_not_be_more_then',
                            ['name' => 'Order No', 'value' => '125']
                        )
                    );
                }
                //Comment length validation error
                if (isset($data->Comment) && strlen($data->Comment) > 250) {
                    array_push(
                        $invalidlengthErr,
                        __(
                            'message.length_should_not_be_more_then',
                            ['name' => 'Comment', 'value' => '250']
                        )
                    );
                }
                //Payment Partner valiation error
                if (isset($data->PaymentPartnerName) && $data->PaymentPartnerName) {
                    $compId = Company::where('CompanyName', $data->PaymentPartnerName)->value('CompanyId');
                    if (!$compId) {
                        array_push($invalidErr, 'Payment Partner');
                    }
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
                    $clientDepts = ClientDeptLink::join(
                        DEPARTMENT_ALIAS,
                        'd.DepartmentId',
                        '=',
                        'ClientDeptLink.DepartmentId'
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
                         /**
                         * @SuppressWarnings("php:S1067")
                         */
                        if (isset($product) && ($brand && $product && $techAttribute->AttributeName == TechAttributes::SERIAL_NO || $techAttribute->AttributeName == TechAttributes::SERIAL_NO)) {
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
                                array_push(
                                    $validationError,
                                    __(
                                        'message.already_exists',
                                        ['name' => $techAttribute->AttributeName]
                                    )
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
                                array_push(
                                    $validationError,
                                    __(
                                        'message.already_exists',
                                        ['name' => $techAttribute->AttributeName]
                                    )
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
                            if ($costTypeAttribute->DataType == 'DropDown') {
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
                                    array_push($invalidErr, $costTypeAttribute->CostTypeAttributeName . ' format');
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
                    isset($data->CostTypeName) &&
                    $data->CostTypeName &&
                    empty($data->LastPaymentDate)
                ) {
                    array_push($requiredWarnings, 'Last Payment date');
                }

                if (!isset($data->CostTypeName) || (isset($data->CostTypeName) && !$data->CostTypeName)) {
                    array_push($requiredWarnings, 'Cost type');
                } else {
                    if (isset($product) && $product) {
                        $costtype = CostTypeView::where('TechTypesId', $product->TechTypesId)
                            ->pluck('CostTypeId', 'CostTypeName')
                            ->toArray();
                        if (!in_array($data->CostTypeName, array_keys($costtype))) {
                            array_push($invalidErr, 'Cost type');
                        }
                    }
                }
                if (
                    !isset($data->PaymentType) ||
                    (isset($data->PaymentType) && !$data->PaymentType)
                ) {
                    array_push($requiredWarnings, PaymentType::ATTRIBUTE);
                } else {
                    if (isset($product) && $product) {
                        $paymentTypes = fetchPaymentTypeAccCostType(
                            $product->TechTypesId,
                            isset($costtype) &&
                                array_key_exists($data->CostTypeName, $costtype)
                                ? $costtype[$data->CostTypeName]
                                : null
                        );

                        if (
                            !empty($paymentTypes) &&
                            !in_array($data->PaymentType, array_keys($paymentTypes))
                        ) {
                            $types = implode(',', array_keys($paymentTypes));

                            array_push(
                                $validationError,
                                __(
                                    'message.invalid_please_enter_valid',
                                    [
                                        'name' => PaymentType::ATTRIBUTE,
                                        'attribute' => PaymentType::ATTRIBUTE,
                                        'type' => $types
                                    ]
                                )
                            );
                        }
                    }
                }

                if (
                    !isset($data->PaymentPeriod) ||
                    (isset($data->PaymentPeriod) && !$data->PaymentPeriod)
                ) {
                    array_push($requiredWarnings, 'Payment period');
                } else {
                    if (isset($product) && $product) {
                        $paymentArray = fetchPaymentPeriodAccCostTypePaymentType(
                            $product->TechTypesId,
                            isset($costtype) &&
                                array_key_exists($data->CostTypeName, $costtype)
                                ? $costtype[$data->CostTypeName]
                                : null,
                            isset($paymentTypes) &&
                                array_key_exists($data->PaymentType, $paymentTypes)
                                ? $paymentTypes[$data->PaymentType]
                                : null
                        );

                        if (!empty($paymentArray) && !in_array($data->PaymentPeriod, $paymentArray)) {
                            $types = implode(',', $paymentArray);

                            array_push(
                                $validationError,
                                __(
                                    'message.invalid_please_enter_valid',
                                    [
                                        'name' => PaymentPeriod::ATTRIBUTE,
                                        'attribute' => PaymentPeriod::ATTRIBUTE,
                                        'type' => $types
                                    ]
                                )
                            );
                        }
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
                    if (count($invalidlengthErr)) {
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
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * This function is used to update bulk edited assets
     * @SuppressWarnings("php:S138")
     */
    public static function updateBulkEditedAssets($request)
    {
        try {
            $clientId = auth('api')->user()->userClientLink->ClientId;
            $BrandId = Brand::where('BrandName', $request['Brand'])->value('BrandId');
            $DepartmentId = Department::where(
                [
                    'DepartmentName' => $request['DepartmentName'],
                    'ClientId' => $clientId
                ]
            )->value('DepartmentId');
            if (!$DepartmentId) {
                $DepartmentId = Department::where('DepartmentName', $request['DepartmentName'])->value('DepartmentId');
            }
            $TechGroupId = DB::table('TechGroup')->where(
                'GroupName',
                $request['TechnologyGroup']
            )->value('TechGroupId');
            $TechTypesId = DB::table('TechTypes')->where(
                'TechType',
                $request['TechnologyType']
            )->value('TechTypesId');
            $AddressBookId = AddressBook::join(
                LOCATIONTYPE_ALIAS,
                'lt.LocationTypeId',
                '=',
                'AddressBook.LocationTypeId'
            )->where('LocationTypeName', $request['LocationTypeName'])
                ->value('AddressBookId');
            $ActualPaymentCurrencyID = Currency::where(
                'CurrencyCode',
                $request['ActualPaymentCurrency'] ?? 'USD'
            )->value('CurrencyId');
            $BudgetCurrencyID = Currency::where(
                'CurrencyCode',
                $request['BudgetPaymentCurrency'] ?? 'USD'
            )->value('CurrencyId');
            $SupplierId = Company::where('CompanyName', $request['SupplierName'])->value('CompanyId');
            $PaymentPartnerId = Company::where('CompanyName', $request['PaymentPartnerName'])->value('CompanyId');
            $SupportPartnerId = Company::where('CompanyName', $request['SupportPartnerName'])->value('CompanyId');
            $itemAssignedId = ItemAssigned::whereRaw(
                ItemAssigned::FULL_NAME_CONCAT,
                [$request['AssignedName']]
            )->value('ItemAssignedId');
            if (!$itemAssignedId) {
                $UserId = User::whereRaw(
                    ItemAssigned::FULL_NAME_CONCAT,
                    [$request['AssignedName']]
                )
                    ->value('UserId');
            }
            $EmployeeId = ItemAssigned::whereRaw(
                ItemAssigned::FULL_NAME_CONCAT,
                [$request['AssignedName']]
            )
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
             /**
             * @SuppressWarnings("php:S836")
             */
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
                'Brand',
                'PaymentPeriod',
                'DepartmentName',
                'TechnologyGroup',
                'TechnologyType',
                'LocationTypeName',
                'ActualPaymentCurrency',
                'BudgetPaymentCurrency',
                'SupplierName',
                'PaymentPartnerName',
                'SupportPartnerName',
                'AssignedName',
                'Status',
                'ModelProductName',
                'Validation',
                'ValidationError',
                'ValidationWarning',
                'isEdit',
                'CostTypeName',
                'PaymentType',
                'sharedWithSupplier',
                'sharedWithSupport'
            ];
            $request = array_diff_key($request, array_flip($elementsToRemove));
            if (array_key_exists('Upload', $request)) {
                unset($request['Upload']);
            }
            $data = new Request($request);
            $response = self::createItemTech($data, true);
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
        try {
            return BrandProductMasterView::whereIn(
                'BrandProductId',
                array_map(fn($el) => $el['BrandProductId'], $request->Data)
            )->select('GroupName', 'TechType')
                ->groupByRaw('1,2')
                ->get();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function assetBudget($request)
    {
        try {
            $techCost = DB::table('TechCostItemTechLink as a1')
                ->join('ItemTech as a2', 'a1.ItemTechId', 'a2.ItemTechId')
                ->join('TechCost as a3', 'a3.TechCostId', 'a1.TechCostId')
                ->leftJoin('PaymentPeriod as a4', 'a4.PaymentPeriodId', 'a3.PaymentPeriodId')
                ->where(['a2.ClientId' => $request->ClientId, 'a2.ItemTechId' => $request->ItemTechId])
                ->first();

            $res = [
                'PaymentPeriod' => null,
                'BudgetCost' => null,
                'DailyCost' => null
            ];
            if ($techCost) {
                $res['PaymentPeriod'] = $techCost->PaymentPeriodName;
                $res['BudgetCost'] = $techCost->BudgetPaymentValue;
                if ($techCost->PaymentPeriodName && $techCost->BudgetPaymentValue) {
                    $res['DailyCost'] = $this->calculateDailyValue($techCost->BudgetPaymentValue, $techCost->PaymentPeriodName);
                } else {
                    $res['DailyCost'] = null;
                }
            }

            if ($techCost && $techCost->PaymentPeriodName === 'Once') {
                $res['DailyCost'] = null;
            }
            return $res;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function calculateDailyValue($totalValue, $period)
    {
        try {
            switch ($period) {
                case 'Monthly':
                    $daysInPeriod = Carbon::now()->daysInMonth;
                    break;
                case 'Annual':
                    $daysInPeriod = Carbon::now()->daysInYear;
                    break;
                case 'Quarterly':
                    $daysInPeriod = 90;
                    break;
                case '2 Years':
                    $daysInPeriod = Carbon::now()->daysInYear * 2;
                    break;
                case '3 Years':
                    $daysInPeriod = Carbon::now()->daysInYear * 3;
                    break;
                case '4 Years':
                    $daysInPeriod = Carbon::now()->daysInYear * 4;
                    break;
                case '5 Years':
                    $daysInPeriod = Carbon::now()->daysInYear * 5;
                    break;
                case '10 Years':
                    $daysInPeriod = Carbon::now()->daysInYear * 10;
                    break;
                default:
                    $daysInPeriod = 1;
                    break;
            }
            return round($totalValue / $daysInPeriod, 2);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }
}
