<?php

namespace App\Services\v1;

use App\Models\Contract\ContractLocation;
use Illuminate\Support\Facades\DB;
use App\Models\LocationType as LocationModel;
use App\Models\Address\AddressBook as AddressBookModel;
use App\Models\Company\CompanyAddress;
use App\Models\Partner\PartnerContactLocation;
use App\Models\Technology\ItemTech;
use App\Models\User\UserClientLink;
use App\Models\User\UserRole;
use App\Models\User\UserRoleLink;
use App\Models\User\User;
use Exception;
use stdClass;

class Location
{
    protected $response = [];

    public function getAction($request, $action)
    {
        switch ($action) {
            case "store":
                $this->response = $this->store($request);
                break;
            case "update":
                $this->response = $this->update($request);
                break;
            case "delete":
                $this->response = $this->delete($request);
                break;
            case "getLocation":
                $this->response = $this->getLocation($request);
                break;
            case "find":
                $this->response =  $this->findLocation($request);
                break;
            case "getLocationGroupedByName":
                $this->response = $this->getLocationGroupedByName($request);
                break;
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
        }
        return $this->response;
    }
    /**
     * store location
     *
     */
    private function store($request, $userDetailsFromBulkRequest = null)
    {
        DB::beginTransaction();

        // Retrieve details of the currently logged-in user.
        $userDetails = $userDetailsFromBulkRequest ?? getLoggedInUserDetails();

        $location = LocationModel::create(['LocationTypeName' => $request->LocationTypeName]);

        if ($location) {
            $this->createAddress($request, $location, $userDetails);
            DB::commit();
            return true;
        } else {
            DB::rollBack();
            return false;
        }
    }

    /**
     * update location
     *
     */
    private function update($request, $userDetailsFromBulkRequest = null)
    {
        try {
            DB::beginTransaction();

            // Retrieve details of the currently logged-in user.
            $userDetails = $userDetailsFromBulkRequest ?? getLoggedInUserDetails();

            $location = $this->findLocation($request->Id);
            if ($location) {
                $location->where('LocationTypeId', $request->Id)->update(['LocationTypeName' => $request->LocationTypeName]);
                $addressIds = CompanyAddress::where('ClientIdAddedBy', $userDetails->ClientId)
                                ->pluck('AddressBookId')
                                ->toArray();
                $address = AddressBookModel::where('LocationTypeId', $location->LocationTypeId)->whereIn('AddressBookId', $addressIds)->first();
                if ($address) {
                    AddressBookModel::where(['AddressBookId' => $address->AddressBookId])->update([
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
                        "IPSubnets"=>$request->IPSubnets,
                        "LocationReference"=>$request->LocationTypeName
                    ]);
                } else {
                    $this->createAddress($request, $location, $userDetails);
                }
                DB::commit();

                /**
                 * Update Redis only if requested for a single update, not for bulk updates.
                 * For bulk updates, this same function is called within the parent function.
                 */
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
     * findLocation location
     *
     */
    private function findLocation($id)
    {
        $location = LocationModel::with(['address' => function ($query) {
            $query->withCount('technology');
        }, 'user'])->where('LocationTypeId', $id)->first();
        return $location;
    }

    /**
     * delete location
     * cannot delete location if it has team member or tech or it is main office
     */
    private function delete($request)
    {
        try {
            DB::beginTransaction();
            $location = $this->findLocation($request->get('Id'));
            $addressBook = AddressBookModel::where('LocationTypeId', $request->Id)->first();
            $companyAddress = CompanyAddress::where('AddressBookId', $addressBook->AddressBookId)->first();

            $activeContractCount = ContractLocation::with('contracts')->where('locationTypeId', $request->Id)->get()->count();
            $activePartners = PartnerContactLocation::with('activePartners')->where('LocationTypeId', $request->Id)->get()->count();

            #$activePartnerCount = PartnerContactLocation::where('locationTypeId',$request->Id)->get()->count();
            //check if to be deleted location present in contract, partner, team member, technology
            if (($companyAddress && $addressBook->LocationReference == '*Main Office') ||
                $activeContractCount > 0 ||
                ($location && $location->address && $location->address->technology_count > 0) ||
                ($location && count($location->user) > 0) ||
                $activePartners > 0
            ) {
                return;
            }

            if ($location && $location->address) {
                $addressBook  = AddressBookModel::where('LocationTypeId', $location->LocationTypeId)->delete();
            }
            // Observer has been added on delete action.
            $response = LocationModel::where('LocationTypeId', $location->LocationTypeId)->update(['LocationTypeStatus' => LocationModel::DELETED]);

            if ($response) {
                DB::commit();
                return true;
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
            DB::rollBack();
        }
    }

    //activiate Deactiviate location
    public function activateDeactivateLocation($request)
    {
        try {
            DB::beginTransaction();
            $location = $this->findLocation($request->get('Id'));
            $addressBook = AddressBookModel::where('LocationTypeId', $request->Id)->first();
            $companyAddress = CompanyAddress::where('AddressBookId', $addressBook->AddressBookId)->first();

            $activeContractCount = ContractLocation::with('contracts')->where('locationTypeId', $request->Id)->get()->count();
            $activePartners = PartnerContactLocation::with('activePartners')->where('LocationTypeId', $request->Id)->get()->count();

            //check if location present in contract, partner, team member, technology
            if (($companyAddress && $addressBook->LocationReference == '*Main Office') ||
                $activeContractCount > 0 ||
                ($location && $location->address && $location->address->technology_count > 0) ||
                ($location && count($location->user) > 0) ||
                $activePartners > 0
            ) {
                return;
            }

            // Observer has been added on delete action.
            $response = LocationModel::where('LocationTypeId', $location->LocationTypeId)->update(['LocationTypeStatus' => $request->Status]);

            if ($response) {
                DB::commit();
                return true;
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * get location
     *
     */
    private function getLocationGroupedByName($request)
    {
        $company = auth('api')->user()->userClientLink;
        $locationAddressBookIds = CompanyAddress::join('AddressBook as ab', 'CompanyAddress.AddressBookId', '=', 'ab.AddressBookId')
            ->join('Client as c', 'c.ClientId', '=', 'CompanyAddress.ClientIdAddedBy')
            ->where(['CompanyId' => $company->CompanyId, 'AddressTypeId' => AddressBookModel::OFFICE_ADR, 'CompanyAddress.ClientIdAddedBy' => $company->ClientId])
            ->where('ab.LocationTypeId', '<>', null)
            ->where('c.RoleId', $company->userClient->RoleId)
            ->pluck('ab.AddressBookId')->toArray();


        $countriesData = AddressBookModel::whereIn('AddressBookId', $locationAddressBookIds)
            ->select('Country', 'State', 'City')->orderBy('Country', 'ASC')
            ->get();
        $countriesData = $countriesData->reduce(function ($countries, $val) {
            // first element pushed in array
            if (empty($countries)) {
                $stdClass = new stdClass;
                $stdClass->name = $val->Country;
                $countryStateCity = new stdClass;
                if ($val->State) {
                    $countryStateCity->name = $val->State;
                    if ($val->City) {
                        $countryStateCity->children = [(object)['name' => $val->City]];
                    }
                }
                if (property_exists($countryStateCity, 'name')) $stdClass->children = [$countryStateCity];
                else $stdClass->children = null;
                $countries = array($stdClass);
            } else {
                $countryMatched = false;
                $stateMatched = false;
                foreach ($countries as $country) {
                    // if country already exists in carried over array
                    if ($country->name === $val->Country) {
                        $countryMatched = true;
                        // if country child is null and current country's state is present then create new State object with city (if present)
                        if (!$country->children && $val->State) {
                            $stateMatched = true;
                            $stateCity = new stdClass;
                            $stateCity->name = $val->State;
                            if ($val->City) {
                                $stateCity->children = [(object)['name' => $val->City]];
                            } else {
                                $stateCity->children = null;
                            }
                            $country->children = [$stateCity];
                            // if country array already has children array and current country's state is present
                        } else if ($country->children && $val->State) {
                            foreach ($country->children as $state) {
                                // if matched country,state has cities and matched country has state in current array element
                                // state equals current state
                                // then insert city
                                if ($state->children && $val->State && $state->name === $val->State) {
                                    $stateMatched = true;
                                    if ($val->City) {
                                        if (!in_array((object)['name' => $val->City], $state->children)) {
                                            array_push($state->children, (object)['name' => $val->City]);
                                        }
                                    }
                                }
                            }
                        }

                        if (!$stateMatched && $val->State && $country->children) {
                            if (!$val->City) {
                                array_push($country->children, (object)['name' => $val->State, 'children' => null]);
                            } else
                                array_push($country->children, (object)['name' => $val->State, 'children' => [(object)['name' => $val->City]]]);
                        }
                    }
                }
                if (!$countryMatched) {
                    $stdClass = new stdClass;
                    $stdClass->name = $val->Country;
                    $countryStateCity = new stdClass;
                    if ($val->State) {
                        $countryStateCity->name = $val->State;
                        if ($val->City) {
                            $countryStateCity->children = [(object)['name' => $val->City]];
                        } else {
                            $countryStateCity->children = null;
                        }
                    }
                    if (property_exists($countryStateCity, 'name')) $stdClass->children = [$countryStateCity];
                    else $stdClass->children = null;
                    array_push($countries, $stdClass);
                }
            }
            return $countries;
        }, []);

        return $countriesData;
    }

    /**
     * get grouped by location name
     *  @return mixed
     */
    public function getLocation($request, $params = null)
    {
        try {
            if (property_exists($request, 'UI')){
                $company = User::with(['userClientLink', 'userClientLink.userClient'])->find($request->UserId);
                $company = $company->userClientLink;
            } else {
                $company = auth('api')->user() ? auth('api')->user()->userClientLink : null;
            }
            

            //sorting according to given parameters
            if ($params !== LOCATION_WIZARD) {
                $sort = getSorting($request->Sort, 'LocationType.UpdatedAt', 'desc');
                $orderByColumn = $sort['Column'];
                $orderByValue = $sort['Value'];
            }

            if (property_exists($request, 'Export') && $request->Export) {
                $companyId = $request->CompanyId;
                $clientRoleId = $request->ClientRoleId;
                $clientId = $request->ClientId;
            } else {
                $companyId = $company->CompanyId;
                $clientRoleId = $company->userClient->RoleId;
                $clientId = $company->ClientId;
            }
            $locationIds = CompanyAddress::join('AddressBook as ab', 'CompanyAddress.AddressBookId', '=', 'ab.AddressBookId')
                ->join('LocationType as lt', 'lt.LocationTypeId', '=', 'ab.LocationTypeId')
                ->join('Client as c', 'c.ClientId', '=', 'CompanyAddress.ClientIdAddedBy')
                ->where(['AddressTypeId' => AddressBookModel::OFFICE_ADR])
                ->when($clientId != ADMIN_CLIENT_ID, fn($q) => $q->where(['CompanyId' =>  $companyId, 'c.RoleId' => $clientRoleId, 'CompanyAddress.ClientIdAddedBy' => $clientId]))
                ->where('ab.LocationTypeId', '<>', null)
                ->pluck('lt.LocationTypeId')->toArray();
            if ($params == LOCATION_WIZARD) {
                return $locationIds;
            } else {
                // to be moved in modal
                $locations = LocationModel::join('AddressBook as ab', 'LocationType.LocationTypeId', '=', 'ab.LocationTypeId')
                    ->leftjoin('ItemTech', function ($q) use ($request) {
                        $q->on('ItemTech.AddressBookId', '=', 'ab.AddressBookId')
                            ->where('ItemTechStatus', ACTIVE)
                            ->when(UserRoleLink::where('UserId', property_exists($request, 'Export') && $request->Export ? $request->UserId : auth('api')->user()->UserId)->first()->RoleId === UserRole::ASSET_USER, fn($q) => $q->join('ItemAssigned as ia', 'ia.ItemAssignedId', '=', 'ItemTech.ItemAssignedId')->where('ia.UserId', property_exists($request, 'Export') && $request->Export ? $request->UserId : auth('api')->user()->UserId))
                            ->whereNotIn('ItemTech.LifeCycleStatusId', [ItemTech::DISPOSED, ItemTech::CANCELLED]);
                    })
                    ->where(function ($q) use ($request) {
                        $q->where(fn ($q) => $q->where('LocationTypeName', 'like', '%' . (property_exists($request, 'SearchInput') ? $request->SearchInput ?? '' : '') . '%')
                            ->orWhereHas('address', function ($query) use ($request) {
                                $query->where(fn ($q) => $q->where('City', 'like', '%' . (property_exists($request, 'SearchInput') ? $request->SearchInput ?? '' : '') . '%')
                                    ->orWhere('State', 'like', '%' . (property_exists($request, 'SearchInput') ? $request->SearchInput ?? '' : '') . '%'));
                            }))
                            ->whereHas('address', function ($query) use ($request) {
                                $query->when(
                                    property_exists($request, 'Filters') && count($request->Filters),
                                    fn($q) => $q->where(function($q) use ($request) {
                                        foreach($request->Filters as $country) {
                                            $country = (array)$country; // to handle export file
                                            $q->orWhere('Country', $country['Country'])->when(array_key_exists('States', $country) && count($country['States']) > 0, fn($q) => $q->where(function($q) use ($country) {
                                                foreach($country['States'] as $state) {
                                                    $state = (array)$state; // to handle export file
                                                    $q->orWhere('State', $state['State'])->when(array_key_exists('Cities', $state) && count($state['Cities']) > 0, fn($q) => $q->where(function($q) use ($state) {
                                                        $q->whereIn('City', $state['Cities']);
                                                    }));
                                                }
                                            }));
                                        }
                                    })
                                )->when(property_exists($request, 'EmptyFilters') && in_array('IncompleteAddress', $request->EmptyFilters), fn ($q) => $q->where(fn ($q) => $q->whereNull(['Zip', 'City', 'State', 'StreetAddress1'], 'or')))
                                    ->when(property_exists($request, 'EmptyFilters') && in_array('NoZip', $request->EmptyFilters), fn ($q) => $q->where(fn ($q) => $q->whereNull('Zip')))
                                    ->when(property_exists($request, 'EmptyFilters') && in_array('NoState', $request->EmptyFilters), fn ($q) => $q->where(fn ($q) => $q->whereNull('State')))
                                    ->when(property_exists($request, 'EmptyFilters') && in_array('NoCity', $request->EmptyFilters), fn ($q) => $q->where(fn ($q) => $q->whereNull('City')));
                            });
                    })
                    ->when(property_exists($request, 'Status') && count($request->Status), fn ($q) => $q->whereIn('LocationType.LocationTypeStatus', $request->Status))
                    ->whereIn('LocationType.LocationTypeId', $locationIds)
                    ->where('LocationTypeStatus', '<>', LocationModel::DELETED)
                    ->selectRaw(' LocationType.LocationTypeName, LocationType.LocationTypeStatus, ab.*, count(ItemTech.ItemTechId) as TechnologyCount')->groupByRaw('LocationType.LocationTypeId, ab.AddressBookId')
                    ->when(property_exists($request, 'Sort'), fn ($q) => $q->orderBy($orderByColumn, $orderByValue), fn ($q) => $q->orderBy('CreatedAt', 'desc'))
                    ->when(property_exists($request, 'locationAssetAssigned') && in_array('NoAssignedAsset', $request->locationAssetAssigned), fn ($q) => $q->having('TechnologyCount', '<', 1 ));
                $locations = property_exists($request, 'Export') && $request->Export ? $locations->get()->toArray() : $locations->paginate($request->PerPage ? $request->PerPage : LocationModel::PAGE_COUNT_10);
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

    private function createAddress($request, $location, $userDetails)
    {
        $addressBook  = AddressBookModel::create([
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
            "LocationTypeId" => $location->id,
            "UserId" => $userDetails->UserId,
            "CostCenter" => $request->CostCenter,
            "IPSubnets" => $request->IPSubnets,
        ]);
        CompanyAddress::create([
            'AddressBookId' => $addressBook->AddressBookId,
            'AddressTypeId' => AddressBookModel::OFFICE_ADR,
            'CompanyId' => $userDetails->CompanyId,
            'ClientIdAddedBy' => $userDetails->ClientId,
            'CreatedBy' => $userDetails->UserId,
            'UpdatedBy' => $userDetails->UserId,
        ]);
        return $addressBook;
    }

    /**
     * get grouped by location name
     *
     */
    private function getLocationForDropdown($request)
    {
        if (isset($request->PartnerClientId) && $request->PartnerClientId) {
            $company = UserClientLink::where('ClientId', $request->PartnerClientId)->first();
        } else {
            $company = auth('api')->user()->userClientLink;
        }

        $locationIds = CompanyAddress::join('AddressBook as ab', 'CompanyAddress.AddressBookId', '=', 'ab.AddressBookId')
            ->join('Client as c', 'c.ClientId', '=', 'CompanyAddress.ClientIdAddedBy')
            ->join('LocationType as lt', 'lt.LocationTypeId', '=', 'ab.LocationTypeId')
            ->where(['CompanyId' => $company->CompanyId, 'AddressTypeId' => AddressBookModel::OFFICE_ADR, 'c.RoleId' => $company->userClient->RoleId, 'CompanyAddress.ClientIdAddedBy' => $company->ClientId])
            ->pluck('lt.LocationTypeId')->toArray();
        $locations = LocationModel::with('address')->whereIn('LocationTypeId', $locationIds)->where('LocationTypeStatus', LocationModel::ACTIVE)->orderBy('LocationTypeName', 'ASC')->get();
        return $locations;
    }


    /**
     * get getLocation Filter Country State City
     *
     */
    private function getLocationFilterCountryStateCity($request)
    {

        $company = property_exists($request, 'Export') && $request->Export ? null : auth('api')->user()->userClientLink;

        $locationAddressBookIds = CompanyAddress::join('AddressBook as ab', 'CompanyAddress.AddressBookId', '=', 'ab.AddressBookId')
            ->join('Client as c', 'c.ClientId', '=', 'CompanyAddress.ClientIdAddedBy')
            ->where(['CompanyId' => property_exists($request, 'Export') ? $request->CompanyId : $company->CompanyId, 'AddressTypeId' => AddressBookModel::OFFICE_ADR, 'c.RoleId' => property_exists($request, 'Export') ? $request->ClientRoleId : $company->userClient->RoleId, 'CompanyAddress.ClientIdAddedBy' => property_exists($request, 'Export') ? $request->ClientId : $company->ClientId])
            ->pluck('ab.AddressBookId')->toArray();

        $address = LocationModel::with(['address' => fn ($q) => $q->withCount('technology')])->where(function ($q) use ($request) {

            foreach ($request->data as $value) {

                $value = (array)$value;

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
            ->whereHas('address', fn ($q) => $q->whereIn("AddressBookId", $locationAddressBookIds))->orderBy('CreatedAt', "desc");
        $address = property_exists($request, 'Export') && $request->Export ? $address->get() : $address->paginate($request->PerPage ? $request->PerPage : LocationModel::PAGE_COUNT_10);
        return $address;
    }

    /**
     * get location
     *
     */
    private function getLocationNames($request)
    {
        $company = auth('api')->user()->userClientLink;
        $locationIds = CompanyAddress::join('AddressBook as ab', 'CompanyAddress.AddressBookId', '=', 'ab.AddressBookId')
            ->join('Client as c', 'c.ClientId', '=', 'CompanyAddress.ClientIdAddedBy')
            ->join('LocationType as lt', 'lt.LocationTypeId', '=', 'ab.LocationTypeId')
            ->where(['CompanyId' => $company->CompanyId, 'AddressTypeId' => AddressBookModel::OFFICE_ADR, 'c.RoleId' => $company->userClient->RoleId, 'CompanyAddress.ClientIdAddedBy' => $company->ClientId])
            ->pluck('lt.LocationTypeId')->toArray();
        $names = explode(',', $request->Name);
        $location = LocationModel::query();
        foreach ($names as $name) {
            $location->orWhere('LocationTypeName', 'LIKE', '%' . $name . '%');
        }

        $location = $location->with(['address' => function ($query) {
            $query->withCount('technology');
        }])->orderBy('LocationTypeName', "ASC")->get()->whereIn('LocationTypeId', $locationIds)->where('LocationTypeStatus', '<>', LocationModel::DELETED)->groupBy('LocationTypeName');
        return $location;
    }

    /**
     * validate bulk import locations
     */
    private function validateBulkLocations($req)
    {
        try {
            $locationDataWithValidation = [];
            $clientId = auth('api')->user()->userClientLink->ClientId;

            $locationDulpicateErr = [];
            foreach ($req->Locations as $location) {
                $location = (object)$location;
                $error = [];
                $warning = [];
                // Check if array key exist or not
                $location->LocationTypeName ??= null;
                $location->Country ??= null;
                $location->State ??= null;
                $location->City ??= null;
                $location->Zip ??= null;
                $location->StreetAddress1 ??= null;
                $location->StreetAddress2 ??= null;
                $location->BuildingName ??= null;
                $location->Floor ??= null;
                $location->Room ??= null;
                $location->LocationTypeId ??= null;
                $location->IPSubnets ??= null;
                $location->CostCenter ??= null;
                //Location Name validation
                if (!$location->LocationTypeName) {
                    array_push($error, __('message.is_missing', ['name' => 'Location']));
                } else {
                    $locationExists = checkLocationExists(
                                        $clientId, $location->LocationTypeName, $location->LocationTypeId
                                        ? $location->LocationTypeId
                                        : null
                                    );
                    if ($locationExists || in_array($location->LocationTypeName, $locationDulpicateErr)) {
                        array_push($error, __('message.already_exists', ['name' => 'Location']));
                    } else {
                        array_push($locationDulpicateErr, $location->LocationTypeName);
                    }
                }

                //Country validation
                if (!$location->Country) {
                    array_push($error, __('message.is_missing', ['name' => 'Country']));

                    if ($location->State) {
                        array_push($error, __('message.cannot_insert_without', ['name' => 'State', 'name1' => 'Country']));
                    }

                    if ($location->City) {
                        array_push($error, __('message.cannot_insert_without', ['name' => 'City', 'name1' => 'Country']));
                    }
                } else {
                    $countryExists = DB::table('Country')->where('CountryName', $location->Country)->exists();
                    if (!$countryExists) {
                        array_push($error, __('message.not_exists', ['name' => 'Country']));
                    }
                }

                //State validation
                if (!$location->State) {
                    array_push($warning, __('message.is_missing', ['name' => 'State']));
                    if ($location->City) {
                        array_push($error, __('message.cannot_insert_without', ['name' => 'City', 'name1' => 'State']));
                    }
                } else {
                    $stateExists = DB::table('Country as c')
                        ->join('States as s', 's.CountryId', '=', 'c.CountryId')
                        ->where('StateName', $location->State)
                        ->where('CountryName', $location->Country)->exists();
                    if (!$stateExists) {
                        array_push($error, __('message.not_exists', ['name' => 'State']));
                    }
                }

                //City validation
                if (!$location->City) {
                    array_push($warning, __('message.is_missing', ['name' => 'City']));
                } else {
                    $cityExists = DB::table('Country as c')
                        ->join('States as s', 's.CountryId', '=', 'c.CountryId')
                        ->join('City as ci', 'ci.StatesId', '=', 's.StatesId')
                        ->where('CityName', $location->City)
                        ->where('StateName', $location->State)
                        ->where('CountryName', $location->Country)->exists();
                    if (!$cityExists) {
                        array_push($error, __('message.not_exists', ['name' => 'City']));
                    }
                }

                //Zip code validation
                if (!$location->Zip) {
                    array_push($warning, __('message.is_missing', ['name' => 'Zip code']));
                }

                //Address Line 1 validation
                if (!$location->StreetAddress1) {
                    array_push($warning, __('message.is_missing', ['name' => 'Address line 1']));
                }

                //Address Line 2 validation
                if (!$location->StreetAddress2) {
                    array_push($warning, __('message.is_missing', ['name' => 'Address line 2']));
                }

                //Floor validation
                if (!$location->Floor) {
                    array_push($warning, __('message.is_missing', ['name' => 'Floor']));
                }

                //BulidingName validation
                if (!$location->BuildingName) {
                    array_push($warning, __('message.is_missing', ['name' => 'Building name']));
                }

                //Room number validation
                if (!$location->Room) {
                    array_push($warning, __('message.is_missing', ['name' => 'Room']));
                }

                //IPSubnets validation
                if (!$location->IPSubnets) {
                    array_push($warning, __('message.is_missing', ['name' => 'IP Subnets']));
                }
                //IPSubnets Format validation
                if (!checkIPSubnet($location->IPSubnets) && $location->IPSubnets != null) {
                    array_push($error, __('message.format_field_validation', ['name' => 'IP Subnets']));
                }
                //CostCenter validation
                if (!$location->CostCenter) {
                    array_push($warning, __('message.is_missing', ['name' => 'Cost Center']));
                }
                // Cost center length validation
                if (strlen($location->CostCenter) > 100) {
                    array_push($error,
                        __('message.should_not_be_more_than_characters',
                        ['name' => 'CostCenter', 'limit' => 100]
                        )
                    );
                }

                $location->validationWarnings = implode(', ', $warning);
                $location->validationErrors = implode(', ', $error);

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
    private function insertBulkLocations($req)
    {
        try {
            // Retrieve details of the currently logged-in user.
            $userDetails = getLoggedInUserDetails();
            
            $res = [];
            foreach ($req->Locations as $location) {
                $location = (object)$location;
                if (!$location->validationErrors) {
                    // ***** Check if request of bulk edit or not ***** //
                    if (isset($location->LocationTypeId) && $location->LocationTypeId != null) {
                        $location->Id = $location->LocationTypeId;
                        $this->update($location, $userDetails);
                        $location->Upload = __('message.upload_success');
                    } else {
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

    /**
     * This function is used to refresh the data in the redis database
     */
    private function updateRedisForLocationData($userId)
    {
        try {
            updateUserRedis($userId);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
}
