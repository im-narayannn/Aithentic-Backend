<?php

namespace App\Services\v7;

use App\Models\Contract\ContractLocation;
use Illuminate\Support\Facades\DB;
use App\Models\LocationType as LocationModel;
use App\Models\Address\AddressBook as AddressBookModel;
use App\Models\Company\CompanyAddress;
use App\Models\Partner\PartnerContactLocation;
use App\Models\Technology\ItemTech;
use App\Models\User\UserClientLink;
use App\Models\User\User;
use Exception;
use Illuminate\Support\Facades\Auth;
use App\Services\Traits\v7\LocationTrait;
use App\Models\Location\LocationHierarchy;

/** php:S112 is Used to ignore the throw Generic exception sonar error
* @SuppressWarnings("php:S112","php:S1448")
*/
class Location {

    use LocationTrait;
    /**
     * @var array
     */
    protected $response = [];

    protected $authenticateUser;
    protected $authenticateUserId;
    protected $authenticateClientId;

    public function __construct() {
        $this->authenticateUser = Auth::user();

        // Check if the user is authenticated and has a userClientLink
        if ($this->authenticateUser && $this->authenticateUser->userClientLink) {
            $this->authenticateUserId = $this->authenticateUser->UserId;
            $this->authenticateClientId = $this->authenticateUser->userClientLink->ClientId;
        } else {
            $this->authenticateUserId = null;
            $this->authenticateClientId = null;
        }
    }

    public function getAction($request, $action) {
        switch ($action) {
            case "store":
                $this->response = $this->store($request);
                break;
            case "update":
                $this->response = $this->update($request);
                break;
            case "getLocation":
                $this->response = $this->getLocation($request);
                break;
            case "find":
                $this->response =  $this->findLocation($request);
                break;
            // case "getLocationGroupedByName":
            //     $this->response = $this->getLocationGroupedByName($request);
            //     break;
            case "getLocationDropdown":
                $this->response = $this->getLocationForDropdown($request);
                break;
            case "getLocationFilter":
                $this->response = $this->getLocationFilterCountryStateCity($request);
                break;
            case 'getLocationNames':
                $this->response = $this->getLocationNames($request);
                break;
            case 'validateBulkLocations':
                $this->response = $this->validateBulkLocations($request);
                break;
            case 'insertBulkLocations':
                $this->response = $this->insertBulkLocations($request);
                break;
            case 'deleteIPSubnet':
                $this->response = $this->deleteIPSubnet($request);
                break;
            default:
                $this->response = "Invalid method name";
                break;
        }
        return $this->response;
    }
    /**
     * store location
     *
     */
    private function store($request, $userDetailsFromBulkRequest = null) {
        try {
            DB::beginTransaction(); // Start the transaction
            // Retrieve details of the currently logged-in user.
            $userDetails = $userDetailsFromBulkRequest ?? getLoggedInUserDetails();

            $locationExist = LocationModel::from(LOCATIONTYPE_ALIAS)
                ->leftJoin(ADDRESSBOOK_ALIAS, 'ab.LocationTypeId', '=', 'lt.LocationTypeId')
                ->leftJoin('UserClientLink as ucl', 'ucl.UserId', '=', 'ab.UserId')
                ->where('lt.LocationTypeName', $request->LocationTypeName)
                ->first([
                    'lt.LocationTypeId',
                    'lt.LocationTypeName',
                    'lt.LocationTypeStatus',
                    'ucl.ClientId'
                ]);

            $location = $this->createLocation(
                $request,
                $locationExist,
                $this->authenticateClientId
            );

            if (!$location) {
                DB::rollBack();
                return false;
            }

            $address = $this->createAddress($request, $location, $userDetails);

            if (!$address) {
                DB::rollBack();
                return false;
            }

            DB::commit();
            return true;
        } catch (Exception $e) {
            DB::rollBack();
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * update location
     *
     */
    private function update($request, $userDetailsFromBulkRequest = null) {
        try {
            DB::beginTransaction();

            // Retrieve details of the currently logged-in user.
            $userDetails = $userDetailsFromBulkRequest ?? getLoggedInUserDetails();

            $location = $this->findLocation($request->Id);
            if ($location) {
                $location->where('LocationTypeId', $request->Id)
                    ->update(['LocationTypeName' => $request->LocationTypeName]);

                $addressIds = CompanyAddress::where('ClientIdAddedBy', $userDetails->ClientId)
                    ->pluck('AddressBookId')
                    ->toArray();

                $address = AddressBookModel::where('LocationTypeId', $location->LocationTypeId)
                    ->whereIn('AddressBookId', $addressIds)
                    ->first();
                $addressBookId = $address->AddressBookId;


                if ($address) {
                    AddressBookModel::where(['AddressBookId' => $addressBookId])
                        ->update([
                            "Country" => $request->Country,
                            "StreetAddress1" => $request->StreetAddress1,
                            "StreetAddress2" => $request->StreetAddress2,
                            "City" => $request->City,
                            "State" => $request->State,
                            "Zip" => $request->Zip,
                            "BuildingName" => $request->BuildingName,
                            "Floor" => $request->Floor,
                            "Room" => $request->Room,
                            "CostCenter" => $request->CostCenter,
                            "LocationReference" => $request->LocationTypeName
                        ]);
                    $this->updateIPSubnet($addressBookId, $request->IPSubnets);
                    if (isset($request->ParentLocation) || isset($request->ChildLocations)) {
                        $this->checkParentLocation($request, $this->authenticateClientId);
                        $this->createOrUpdateLocationHierarchy($request, $addressBookId, $userDetails);
                    }
                } else {
                    $this->createAddress($request, $location, $userDetails);
                }

                DB::commit();

                // Update Redis only if requested for a single update, not for bulk updates.
                if (!$userDetailsFromBulkRequest) {
                    $this->updateRedisForLocationData($userDetails->UserId);
                }
                return true;
            }

            DB::rollBack();
            return false;
        } catch (Exception $e) {
            DB::rollBack();
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * find Location
     *
     */
    private function findLocation($id) {
        try {
            return LocationModel::with(['address' => function ($query) {
                $query->withCount('technology')
                    ->with(['ipsubnet' => function ($subnetQuery) {
                        $subnetQuery->with('subnet');
                    }])
                    ->with(['parentLocation', 'childLocations']);
            }])
                ->where('LocationTypeId', $id)
                ->first();
        } catch (Exception $e) {
            DB::rollBack();
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * This function is used to delete a location. And It also used to do
     * active or inactive a location.
     * cannot delete location if it has team member or tech or it is main office
     */
    public function delete($request, $isDelete = true) {
        try {

            DB::beginTransaction();
            $location = $this->findLocation($request->get('Id'));
            $addressBook = AddressBookModel::where('LocationTypeId', $request->Id)->first();
            $addressBookId = $addressBook->AddressBookId;
            $companyAddress = CompanyAddress::where('AddressBookId', $addressBookId)->first();
            $status = $isDelete ? LocationModel::DELETED : $request->Status;

            $activeContractCount = ContractLocation::with('contracts')
                ->where('locationTypeId', $request->Id)
                ->get()
                ->count();

            $activePartners = PartnerContactLocation::with('activePartners')
                ->where('LocationTypeId', $request->Id)
                ->get()
                ->count();

            // check if to be deleted location present in contract, partner, team member, technology
            $isMainOffice = $companyAddress && $addressBook->LocationReference == '*Main Office';
            $hasActiveLocationResources = $location && (
                ($location->address && $location->address->technology_count > 0) ||
                count($location->user) > 0
            );

            $hasActiveResources = $activeContractCount > 0 ||
                $hasActiveLocationResources ||
                $activePartners > 0;


            if ($isMainOffice || $hasActiveResources) {
                return false;
            }


            if ($location && $location->address && $isDelete) {
                $addressBook = AddressBookModel::where('LocationTypeId', $location->LocationTypeId)
                    ->delete();
                    LocationHierarchy::where('AddressBookChildId', $addressBookId)
                    ->update([
                        'Status' => ItemTech::DELETED,
                        'UpdatedBy' => $this->authenticateUserId
                    ]);
                    LocationHierarchy::where('AddressBookParentId', $addressBookId)
                    ->update([
                        'AddressBookParentId' => null,
                        'UpdatedBy' => $this->authenticateUserId
                    ]);
            }

            // Observer has been added on delete action.
            $response = LocationModel::where('LocationTypeId', $location->LocationTypeId)
                ->update(['LocationTypeStatus' => $status]);

            if ($response && $this->updateIPSubnetStatus(
                $addressBookId,
                $status,
                $this->authenticateUserId
            )) {
                DB::commit();
                return true;
            }

            // Rollback if update or IP subnet deletion fails
            DB::rollBack();
            return false;
        } catch (\Exception $e) {
            DB::rollBack();
            throw new \Exception($e->getMessage()); // NOSONAR
        }
    }

    /**
     * get grouped by location name
     *  ** NoSONAR is temprary solution to ignore sonar issue we need solve this later
     * In this method Request is coming as an object so we can use request methods
     *  @return mixed
     */
    public function getLocation($request, $params = null, $locationNames = null) {
        try {
            $childAddressBookIds = [];
            $company = $this->getLocationCompanyDetails($request);

            // Sorting according to given parameters
            if ($params !== LOCATION_WIZARD) {
                $sort = getSorting($request->Sort, 'LocationType.UpdatedAt', 'desc');
                $orderByColumn = $sort['Column'];
                $orderByValue = $sort['Value'];
            }
            $filterDetails = $this->getFilterDetails($request, $company);

            if (!empty($request->AddressBookId)) {
                $childAddressBookIds = $this->getChildLocationIds($request->AddressBookId);
            }

            $locationIds = $this->getLocationIdsForLocationListing($request, $filterDetails, $childAddressBookIds, $locationNames);

            if ($params == LOCATION_WIZARD) {
                return $locationIds;
            } else {
            $locations = $this->getLocations($request, $locationIds, $orderByColumn, $orderByValue);
            $locationWithIPSubnet = DB::table(DB::raw("({$locations->toSql()}) as lo"))
                ->mergeBindings($locations->getQuery())
                ->leftJoin('IPSubnet as ip', 'lo.IPSubnetId', '=', 'ip.SubnetId')
                ->selectRaw('lo.*, ip.Subnet as IPSubnets');

            $paginationCount = getHelperFunctions()->getPerPage($request);
            $locations = property_exists($request, 'Export') && $request->Export
                ? $locationWithIPSubnet->get()->map(fn($item) => (array) $item)->toArray()
                : $locationWithIPSubnet->paginate($paginationCount);

            }

            return $locations;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }



    /**
     * create address
     * if locationid is chosen system generated then update combination of (clientid + addressbookid) in locationreference column
     */

    private function createAddress($request, $location, $userDetails) {
        try {
            $addressBook  = AddressBookModel::withTrashed()->updateOrCreate(
                [
                    'LocationTypeId' => $location->LocationTypeId,
                ],
                [
                    "Country" => $request->Country,
                    "StreetAddress1" => $request->StreetAddress1,
                    "StreetAddress2" => $request->StreetAddress2,
                    "City" => $request->City,
                    "State" => $request->State,
                    "Zip" => $request->Zip,
                    "BuildingName" => $request->BuildingName,
                    "Floor" => $request->Floor,
                    "Room" => $request->Room,
                    "LocationReference" => $request->LocationTypeName,
                    "LocationTypeId" => $location->LocationTypeId,
                    "UserId" => $userDetails->UserId,
                    "CostCenter" => $request->CostCenter,
                    "DeletedAt" =>  null
                ]
            );

            $subnet = $this->createIPSubnet(
                $addressBook->AddressBookId,
                $request->IPSubnets,
                $this->authenticateUserId,
                $this->authenticateClientId
            );
            if (isset($request->ParentLocation) || isset($request->ChildLocations)) {
                $this->checkParentLocation($request, $this->authenticateClientId);
                $this->createOrUpdateLocationHierarchy($request, $addressBook->AddressBookId, $userDetails);
            }

            $companyAddress = CompanyAddress::updateOrCreate(
                [
                    'AddressBookId' => $addressBook->AddressBookId,
                ],
                [
                    'AddressBookId' => $addressBook->AddressBookId,
                    'AddressTypeId' => AddressBookModel::OFFICE_ADR,
                    'CompanyId' => $userDetails->CompanyId,
                    'ClientIdAddedBy' => $userDetails->ClientId,
                    'CreatedBy' => $userDetails->UserId,
                    'UpdatedBy' => $userDetails->UserId,
                ]
            );
            if (($addressBook  && $companyAddress) || $subnet) {
                return $addressBook;
            }
            return false;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * get grouped by location name
     *
     */
    private function getLocationForDropdown($request) {
        try {
            $company = $this->getCompanyDetails($request);

            $locationIds = $this->getLocationIds($company);

            $locations = $this->buildLocationQuery($locationIds, $request);

            if ($this->shouldPaginate($request)) {
                return $this->applyPagination($locations, $request);
            } else {
                return $locations->get();
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function getCompanyDetails($request) {
        if (isset($request->PartnerClientId) && $request->PartnerClientId) {
            return UserClientLink::where('ClientId', $request->PartnerClientId)->first();
        }
        return auth('api')->user()->userClientLink;
    }

    private function getLocationIds($company) {
        return CompanyAddress::join('AddressBook as ab', 'CompanyAddress.AddressBookId', '=', 'ab.AddressBookId')
            ->join('Client as c', 'c.ClientId', '=', 'CompanyAddress.ClientIdAddedBy')
            ->join('LocationType as lt', 'lt.LocationTypeId', '=', 'ab.LocationTypeId')
            ->where([
                'CompanyId' => $company->CompanyId,
                'AddressTypeId' => AddressBookModel::OFFICE_ADR,
                'c.RoleId' => $company->userClient->RoleId,
                'CompanyAddress.ClientIdAddedBy' => $company->ClientId,
                'lt.LocationTypeStatus' => ACTIVE,
                'CompanyAddress.CompanyAddressStatus' => ACTIVE
            ])
            ->pluck('lt.LocationTypeId')
            ->toArray();
    }

    private function buildLocationQuery($locationIds, $request) {
        return LocationModel::with('address')
            ->whereIn('LocationTypeId', $locationIds)
            ->where('LocationTypeStatus', LocationModel::ACTIVE)
            ->when($request->filled('SearchInput'), function ($q) use ($request) {
                $q->where('LocationTypeName', 'LIKE', "%{$request->SearchInput}%");
            })
            ->orderBy('LocationTypeName', 'ASC');
    }

    private function shouldPaginate($request) {
        return $request->has('Paginate') && json_decode($request->Paginate);
    }

    private function applyPagination($locations, $request) {
        $paginationCount = $request->PerPage ? $request->PerPage : DROPDOWN_PAGE_COUNT;
        $page = $request->Page ? $request->Page : 1;
        $offset = ($page - 1) * $paginationCount;

        $locations = $locations->skip($offset)->take($paginationCount)->get();

        $selectedId = $request->has('SelectedId') ? $request->SelectedId : null;

        if ($page == 1 && $selectedId && !in_array($selectedId, $locations->pluck('LocationTypeId')->toArray())) {
            $selectedLocation = $this->getSelectedLocation($selectedId, $request);

            if ($selectedLocation) {
                $locations->prepend($selectedLocation);
            }
        }

        return $locations;
    }

    private function getSelectedLocation($selectedId, $request) {
        return LocationModel::with('address')
            ->where('LocationTypeId', $selectedId)
            ->when($request->filled('SearchInput'), function ($q) use ($request) {
                $q->where('LocationTypeName', 'LIKE', "%{$request->SearchInput}%");
            })
            ->where('LocationTypeStatus', LocationModel::ACTIVE)
            ->first();
    }



    /**
     * get getLocation Filter Country State City
     *
     */
    private function getLocationFilterCountryStateCity($request) {
        try {
            $company = property_exists($request, 'Export') && $request->Export
                ? null
                : auth('api')->user()->userClientLink;

            $locationAddressBookIds = CompanyAddress::join(
                ADDRESSBOOK_ALIAS,
                'CompanyAddress.AddressBookId',
                '=',
                'ab.AddressBookId'
            )
                ->join(
                    'Client as c',
                    'c.ClientId',
                    '=',
                    'CompanyAddress.ClientIdAddedBy'
                )
                ->where([
                    'CompanyId' => property_exists($request, 'Export')
                    ? $request->CompanyId
                        : $company->CompanyId,
                    'AddressTypeId' => AddressBookModel::OFFICE_ADR,
                    'c.RoleId' => property_exists($request, 'Export')
                    ? $request->ClientRoleId
                        : $company->userClient->RoleId,
                    'CompanyAddress.ClientIdAddedBy' => property_exists($request, 'Export')
                    ? $request->ClientId
                        : $company->ClientId
                ])
                ->pluck('ab.AddressBookId')
                ->toArray();

            $address = LocationModel::with([
                'address' => fn($q) => $q->withCount('technology')
            ])
                ->where(function ($q) use ($request) {
                    foreach ($request->data as $value) {
                        $value = (array) $value;

                        $q->whereHas('address', function ($q) use ($value) {
                            $q->where('Country', $value['country'])
                            ->when(isset($value['states']), function ($q) use ($value) {
                                $q->whereIn('State', $value['states']);
                            })
                                ->when(isset($value['cities']), function ($q) use ($value) {
                                    $q->whereIn('City', $value['cities']);
                                });
                        });
                    }
                })
                ->whereHas('address', fn($q) => $q->whereIn("AddressBookId", $locationAddressBookIds))
                ->orderBy('CreatedAt', "desc");

            $paginationCount = $request->PerPage
                ? $request->PerPage
                : LocationModel::PAGE_COUNT_10;

            $address = property_exists($request, 'Export') && $request->Export
                ? $address->get()
                : $address->paginate($paginationCount);

            return $address;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * get location
     *
     */
    private function getLocationNames($request) {
        try {
            $company = auth('api')->user()->userClientLink;

            $locationIds = CompanyAddress::join(
                ADDRESSBOOK_ALIAS,
                'CompanyAddress.AddressBookId',
                '=',
                'ab.AddressBookId'
            )
                ->join(
                    'Client as c',
                    'c.ClientId',
                    '=',
                    'CompanyAddress.ClientIdAddedBy'
                )
                ->join(
                    LOCATIONTYPE_ALIAS,
                    'lt.LocationTypeId',
                    '=',
                    'ab.LocationTypeId'
                )
                ->where([
                    'CompanyId' => $company->CompanyId,
                    'AddressTypeId' => AddressBookModel::OFFICE_ADR,
                    'c.RoleId' => $company->userClient->RoleId,
                    'CompanyAddress.ClientIdAddedBy' => $company->ClientId
                ])
                ->pluck('lt.LocationTypeId')
                ->toArray();

            $names = explode(',', $request->Name);

            $location = LocationModel::query();
            foreach ($names as $name) {
                $location->orWhere(
                    'LocationTypeName',
                    'LIKE',
                    '%' . $name . '%'
                );
            }

            $location = $location->with([
                'address' => function ($query) {
                    $query->withCount('technology');
                }
            ])
                ->orderBy('LocationTypeName', "ASC")
                ->get()
                ->whereIn('LocationTypeId', $locationIds)
                ->where('LocationTypeStatus', '<>', LocationModel::DELETED)
                ->groupBy('LocationTypeName');

            return $location;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * validate bulk import locations
     */
    private function validateBulkLocations($req) {
        try {
            $locationDataWithValidation = [];
            $duplicateLocation = [];

            foreach ($req->Locations as $location) {
                $location = (object)$location;

                // Default properties
                $this->initializeValidateLocationDefaults($location);

                // Location validation
                $validationResult = $this->validateLocationData(
                    $location,
                    $this->authenticateClientId,
                    $duplicateLocation
                );

                $location->validationWarnings = implode(
                    ', ',
                    generateWarnings($validationResult["warnings"])
                );

                $location->validationErrors = implode(
                    ', ',
                    generateErrors($validationResult["errors"])
                );

                array_push($locationDataWithValidation, $location);
            }

            return $locationDataWithValidation;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * insert bulk locations in database
     */
    private function insertBulkLocations($req) {
        try {
            // Retrieve details of the currently logged-in user.
            $userDetails = getLoggedInUserDetails();

            $res = [];
            foreach ($req->Locations as $location) {
                $location = (object)$location;
                if (!$location->validationErrors) {
                    // ***** Check if request of bulk edit or not ***** //
                    if (isset($location->LocationTypeId) && $location->LocationTypeId != null) {
                        $this->bulkEdit($location, $userDetails);
                    } else {
                        $location->IPSubnets = explode(',', $location->IPSubnets);
                        $this->store($location, $userDetails);
                        $location->Upload = __('message.upload_success');
                    }
                } else {
                    $location->Upload = __('message.upload_failed');
                }
                array_push($res, $location);
            }

            /**
             * Update Redis once for all bulk updates at the end of the function,
             * rather than for each value individually.
             */
           $this->updateRedisForLocationData($userDetails->UserId);

            return $res;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function bulkEdit($location, $userDetails) {
        try {
            $resIPSubnet = $location->IPSubnets;
            $resParentLocation = $location->ParentLocation;
            $location->IPSubnets = explode(',', $location->IPSubnets);
            $oldsubnets = $this->getOldSubnet($location->AddressBookId);
            $firstOldSubnet = reset($oldsubnets);
            $newSubnet = in_array($firstOldSubnet, $location->IPSubnets);
            $location->IPSubnets = array_unique(array_merge($oldsubnets, $location->IPSubnets));
            if (!$newSubnet) {
                $key = array_search($firstOldSubnet, $location->IPSubnets);
                if ($key !== false) {
                    unset($location->IPSubnets[$key]);
                }
            }
            $location->Id = $location->LocationTypeId;
            $this->update($location, $userDetails);
            $location->IPSubnets = $resIPSubnet;
            $location->ParentLocation= $resParentLocation;
            $location->Upload = __('message.upload_success');
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * This function is used to refresh the data in the redis database
     */
    private function updateRedisForLocationData($userId) {
        try {
            updateUserRedis($userId);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * function to delete IP Subnet
     */
    public function deleteIPSubnet($id) {
        try {
            $ipSubnet = DB::table('AddressBookIPSubnetLink')
                ->where('Id', $id)
                ->update([
                    'Status' => 'Deleted',
                    'DeletedBy' => $this->authenticateUserId
                ]);

            if ($ipSubnet) {
                return true;
            }
            return false;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * function to get the parent locations and child locations from the LocationHierarchy table
     * In this when its bulk edit or import it will fetch all the parent locations but no child locaions
     */
    public function locationHierarchyDropdown($req) {
        try {
            $perPage = getHelperFunctions()->getPerPage($req);
            $commonColumns = ['lt.LocationTypeName', 'ab.AddressBookId'];

            // Common query conditions
            $baseQuery = function ($query) {
                return $query->join('AddressBook as ab', 'ab.AddressBookId', '=', 'lh.AddressBookChildId')
                    ->join(LOCATIONTYPE_ALIAS, 'lt.LocationTypeId', '=', 'ab.LocationTypeId')
                    ->where('lh.ClientId', $this->authenticateClientId)
                    ->where('lt.LocationTypeStatus', USER::ACTIVE);
            };

            // Parent locations query
            $parentLocationQuery = DB::table(LOCATIONHIERARCHY_ALIAS)
                ->tap($baseQuery)
                ->when(
                    $req->filled('LocationAddressBookId'),
                    function ($query) use ($req) {
                        $excludeParentIds = $this->getChildLocationIds($req->LocationAddressBookId);
                        return $query->whereNotIn('ab.AddressBookId', $excludeParentIds);
                    }
                )
                ->when(
                    $req->filled('ParentSerach'),
                    function ($query) use ($req) {
                        return $query->where('lt.LocationTypeName', 'like', "%{$req->ParentSerach}%");
                    }
                );

            // Get parent locations with conditional pagination
            $parentLocations = $req->boolean('bulk')
                ? ['data' => $parentLocationQuery->get()]
                : $parentLocationQuery->paginate($perPage, $commonColumns, 'PagePL');

            // Child locations query
            $childLocations = DB::table('LocationHierarchy as lh')
                ->tap($baseQuery)
                ->when(
                    $req->filled('ParentAddressBookId'),
                    function ($query) use ($req) {
                        $excludeChildIds = $this->getParentLocationIds($req->ParentAddressBookId);
                        return $query->whereNotIn('ab.AddressBookId', $excludeChildIds);
                    }
                )
                ->whereNull('AddressBookParentId')
                ->when(
                    $req->filled('ChildSearch'),
                    function ($query) use ($req) {
                        return $query->where('lt.LocationTypeName', 'like', "%{$req->ChildSearch}%");
                    }
                )
                ->paginate($perPage, $commonColumns, 'PageCL');

            return [
                'ParentLocation' => $parentLocations,
                'ChildLocation'  => $childLocations
            ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }


    /**
     * function to get the location hierarchy for side bar
     */
    public function getLocationHierarchy($req) {
        try {
            $perPage = getHelperFunctions()->getPerPage($req);
            $locationIdsQuery = LocationHierarchy::where('ClientId', $this->authenticateClientId)
                ->where('Status', '<>', User::DELETED)
                ->when(
                    $req->has('AddressBookId') && $req->AddressBookId == null,
                    fn($q) => $q->whereNull('AddressBookParentId')
                );

            if ($req->has('AddressBookId') && $req->AddressBookId != null) {
                $locationName = AddressBookModel::where('AddressBookId', $req->AddressBookId)
                    ->leftJoin(LOCATIONTYPE_ALIAS, 'lt.LocationTypeId', '=', 'AddressBook.LocationTypeId')
                    ->select(['lt.LocationTypeName', 'AddressBook.AddressBookId'])
                    ->value('lt.LocationTypeName');

                $locationIdsQuery->where('AddressBookParentId', $req->AddressBookId)
                    ->select('AddressBookChildId as AddressBookId');
            } else {
                $locationIdsQuery->selectRaw('COALESCE(AddressBookParentId, AddressBookChildId) as AddressBookId');
            }

            // Get distinct AddressBookIds
            $locationIds = $locationIdsQuery->distinct()->pluck('AddressBookId');

            // Fetch related AddressBook records
            $locationQuery = AddressBookModel::whereIn('AddressBookId', $locationIds)
                ->leftJoin(LOCATIONTYPE_ALIAS, 'lt.LocationTypeId', '=', 'AddressBook.LocationTypeId')
                ->select(['lt.LocationTypeName', 'AddressBook.AddressBookId'])
                ->orderBy('lt.LocationTypeName', 'asc');

            // When there is AddressBookId, we are fetching child locations, so pagination is not used
            if ($req->has('AddressBookId') && $req->AddressBookId != null) {
                $locations = $locationQuery->get();
                return [$locationName => $locations];
            }

            return $locationQuery->paginate($perPage);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }
}
