<?php

namespace App\Services\Traits\v8;

use App\Models\Address\IPSubnet;
use App\Models\Address\AddressBookIPSubnetLink;
use Exception;
use App\Models\Technology\ItemTech;
use Illuminate\Support\Facades\DB;
use App\Models\User\User;
use App\Models\LocationType as LocationModel;
use app\Services\v8\Location;
use App\Models\Location\LocationHierarchy;
use App\Models\Company\CompanyAddress;
use App\Models\Address\AddressBook as AddressBookModel;
use App\Models\User\UserRole;
use App\Models\User\UserRoleLink;
use Illuminate\Support\Facades\Storage;

/** php:S112 is Used to ignore the throw Generic exception sonar error
* @SuppressWarnings("php:S112")
*/
trait LocationTrait {
    /**
     * Creates a new location Or Update a existing Location in the database.
     */
    private function createLocation($request, $locationExist, $authClientId) {
        try {
            if (
                $locationExist
                && $locationExist->LocationTypeStatus == User::INACTIVE
                && $locationExist->ClientId == $authClientId
            ) {
                return LocationModel::updateOrCreate(
                    ['LocationTypeId' => $locationExist->LocationTypeId],
                    ['LocationTypeStatus' => User::ACTIVE],
                );
            } else {
                return LocationModel::create([
                    'LocationTypeName' => $request->LocationTypeName
                ]);
            }
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    /**
     * Creates IP subnets and links them to the linked table "AddressBookIPSubnetLink"
     */
    private function createIPSubnet($addressBookId, $ipSubnets, $userId, $clientId) {
        $createdSubnets = [];

        try {
            foreach ($ipSubnets as $ipSubnet) {
                $subnet = $this->checkIPSubnetExist($ipSubnet, $clientId) ??
                    $this->createNewSubnet($ipSubnet, $clientId, $userId);

                if ($subnet) {
                    $res = $this->updateIPSubnetStatus($addressBookId, User::ACTIVE, null, $ipSubnet, $subnet);
                    if (!$res) {
                        $createdSubnets[] = $this->createAddressBookLink(
                            $addressBookId,
                            $subnet->SubnetId,
                            $userId
                        );
                    }
                }
            }

            return !empty($createdSubnets);
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    /**
     * Checks if a specific IP subnet already exists for the given client.
     */
    private function checkIPSubnetExist($ipSubnet, $clientId) {
        try {
            return IPSubnet::where('Subnet', $ipSubnet)
                ->where('ClientId', $clientId)
                ->first();
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    /**
     * Creates a new IP subnet in the database.
     */
    private function createNewSubnet($ipSubnet, $clientId, $userId) {
        try {
            $this->uploadIPSubnetToS3($clientId, $ipSubnet);
            return IPSubnet::updateOrCreate([
                'Subnet'   => $ipSubnet,
                'ClientId' => $clientId,
                'CreatedBy' => $userId,
                'Status' => USER::ACTIVE,
            ]);
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    /**
     * Creates a link between an address book and a subnet.
     */
    private function createAddressBookLink($addressBookId, $subnetId, $userId) {
        try {
            return AddressBookIPSubnetLink::updateOrCreate([
                'AddressBookId' => $addressBookId,
                'SubnetId'      => $subnetId,
                'CreatedBy'     => $userId,
                'Status' => USER::ACTIVE,
            ]);
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    /**
     * function to delete and Active or Inactive the IPSubnet in the AddressBookIPSubnetLink table
     * It do following things:-
     * it will add the userid in the deletedby if we are doing calling this function from delete location function and update the status to delete
     * it will update the status to active or inactive if we are calling this function from active decative location function
     * if we are calling this function from createIPSubnet() function then it will check that our incoming IPSUBNET is already exist in the database with the deleted status
     * if it does then it will update the status to active and remove the deletedby (we are doing this to avoid the duplicate entry in the database for the same IPSubnet)
     */
    private function updateIPSubnetStatus($addressBookId, $status, $userId = null, $ipSubnet = null, $subnet = null) {
        try {
            $data = ['Status' => $status];
            if ($status === LocationModel::DELETED) {
                $data['DeletedBy'] = $userId;
            } else {
                $data['DeletedBy'] = null;
            }

            if ($subnet && $ipSubnet) {
                if ($ipSubnet === $subnet->Subnet) {
                    return AddressBookIPSubnetLink::where([
                        ['AddressBookId', '=', $addressBookId],
                        ['SubnetId', '=', $subnet->SubnetId],
                        ['Status', '=', LocationModel::DELETED]
                    ])->update($data);
                } else {
                    return false;
                }
            } else {
                $ipSubnetCount = AddressBookIPSubnetLink::where('AddressBookId', $addressBookId)->count();
                return $ipSubnetCount > 0 ?
                     AddressBookIPSubnetLink::where('AddressBookId', $addressBookId)
                    ->update($data) : true;
            }
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    private function getOldSubnet($addressBookId) {
        try {
            return AddressBookIPSubnetLink::join('IPSubnet', 'AddressBookIPSubnetLink.SubnetId', '=', 'IPSubnet.SubnetId')
                ->where('AddressBookIPSubnetLink.AddressBookId', $addressBookId)
                ->where('AddressBookIPSubnetLink.Status', User::ACTIVE)
                ->select('AddressBookIPSubnetLink.Id', 'IPSubnet.Subnet')
                ->get()
                //doing that because we need associative array
                ->pluck('Subnet', 'Id')
                ->toArray();
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    /**
     * update the IPSubnet during the update of the location
     */
    private function updateIPSubnet($addressBookId, $ipSubnets) {
        try {
            $location = new Location();
            $oldIPSubnets = $this->getOldSubnet($addressBookId);
            $oldSubnetValues = array_values($oldIPSubnets);
            $newIPSubnets = $ipSubnets;
            $filteredNewIPSubnet = array_diff($newIPSubnets, $oldSubnetValues);
            $filteredOldIPSubnet = array_diff($oldSubnetValues, $newIPSubnets);
            if (!empty($filteredNewIPSubnet)) {
                $this->createIPSubnet(
                    $addressBookId,
                    $filteredNewIPSubnet,
                    $this->authenticateUserId,
                    $this->authenticateClientId
                );
            }
            if (!empty($filteredOldIPSubnet)) {
                foreach ($filteredOldIPSubnet as $ipSubnet) {
                    $subnetId = array_search($ipSubnet, $oldIPSubnets);
                    $location->deleteIPSubnet($subnetId);
                }
            }
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    /**
     -> Location Hierarchy code start
     * tables included in this functionilty
     -> Location Type
     -> LocationHierarchy
     -> AddressBook
     */

     private function createOrUpdateLocationHierarchy($request, $addressBookId, $user) {
        try {
            $existingChildHierarchies = $this->getExistingChildHierarchies($addressBookId, $user->ClientId);

            // Process parent relationships
            $this->processParentLocation($request, $addressBookId, $user);

            // Process child relationships
            $this->processChildLocations($request, $addressBookId, $user, $existingChildHierarchies);

        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function getExistingChildHierarchies($addressBookId, $clientId) {
        try {
            return LocationHierarchy::where('AddressBookParentId', $addressBookId)
            ->where('ClientId', $clientId)
            ->where('Status', '<>', ItemTech::DELETED)
            ->pluck('AddressBookChildId')
            ->toArray();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function processParentLocation($request, $addressBookId, $user) {
        try {
            $parentId = count($request->ParentLocation) > 0 ? $request->ParentLocation[0] : null;

            LocationHierarchy::updateOrCreate(
                [
                    'AddressBookChildId' => $addressBookId,
                    'ClientId' => $user->ClientId,
                ],
                [
                    'AddressBookParentId' => $parentId,
                    'Status' => ItemTech::ACTIVE,
                    'CreatedBy' => $user->UserId,
                    'UpdatedBy' => $user->UserId
                ]
            );
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function processChildLocations($request, $addressBookId, $user, $existingChildHierarchies) {
        try {
            $newChildIds = $request->ChildLocations ?? [];
            $childrenToRemove = array_diff($existingChildHierarchies, $newChildIds);
            $childrenToAdd = array_diff($newChildIds, $existingChildHierarchies);

            $this->removeOldChildren($childrenToRemove, $user);
            $this->addNewChildren($childrenToAdd, $addressBookId, $user);

            if (empty($newChildIds)) {
                $this->removeOldChildren($existingChildHierarchies, $user);
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function removeOldChildren($childrenToRemove, $user) {
        try {
            $clientId = $user->ClientId ?? $user->userClientLink->ClientId;
            foreach ($childrenToRemove as $childId) {
                LocationHierarchy::updateOrCreate(
                    [
                        'AddressBookChildId' => $childId,
                        'ClientId' => $clientId,
                    ],
                    [
                        'AddressBookParentId' => null,
                        'Status' => ItemTech::ACTIVE,
                        'CreatedBy' => $user->UserId,
                        'UpdatedBy' => $user->UserId
                    ]
                );
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function addNewChildren($childrenToAdd, $addressBookId, $user) {
        try {
            foreach ($childrenToAdd as $childId) {
                LocationHierarchy::updateOrCreate(
                    [
                        'AddressBookChildId' => $childId,
                        'ClientId' => $user->ClientId,
                    ],
                    [
                        'AddressBookParentId' => $addressBookId,
                        'Status' => ItemTech::ACTIVE,
                        'CreatedBy' => $user->UserId,
                        'UpdatedBy' => $user->UserId
                    ]
                );
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function getChildLocationIds($addressBookId) {
        try {
            // Recursive query to fetch child department IDs
            $childLocations = DB::select("
                WITH RECURSIVE location_tree AS (
                    SELECT lh.AddressBookChildId
                    FROM LocationHierarchy lh
                    WHERE lh.AddressBookParentId = :addressBookId
                    AND lh.Status <> 'DELETED'

                    UNION ALL

                    SELECT lh2.AddressBookChildId
                    FROM LocationHierarchy lh2
                    INNER JOIN location_tree dt ON dt.AddressBookChildId = lh2.AddressBookParentId
                    WHERE lh2.Status <> 'DELETED'
                )
                SELECT AddressBookChildId
                FROM location_tree
            ", ['addressBookId' => $addressBookId]);

            // Extract the child department IDs into an array
            $childLocationIds = array_map(function ($row) {
                return $row->AddressBookChildId;
            }, $childLocations);

            // Include the requested department's ID in the array
            array_unshift($childLocationIds, $addressBookId);

            return $childLocationIds;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function checkParentLocation(&$request, $clientId) {
        try {
            if (!is_array($request->ParentLocation)) {
                $addressBookId = DB::table('LocationType as lt')
                ->leftjoin('AddressBook as ab', 'ab.LocationTypeId','=','lt.LocationTypeId')
                ->join('LocationHierarchy as lh','lh.AddressBookChildId', '=', 'ab.AddressBookId')
                ->where('lt.LocationTypeName',$request->ParentLocation)
                ->join('UserClientLink as ucl', 'ucl.UserId', 'ab.UserId')
                ->where('lt.LocationTypeStatus','<>',User::DELETED)
                ->where('ucl.clientId', '=', $clientId)
                ->value('ab.AddressBookId');
                $request->ParentLocation= [$addressBookId];
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function getParentLocationIds($addressBookId) {
        try {
            // Recursive query to fetch child department IDs
            $parentLocations = DB::select("
                WITH RECURSIVE location_tree AS (
                    SELECT lh.AddressBookParentId
                    FROM LocationHierarchy lh
                    WHERE lh.AddressBookChildId = :addressBookId
                    AND lh.Status <> 'DELETED'

                    UNION ALL

                    SELECT lh2.AddressBookParentId
                    FROM LocationHierarchy lh2
                    INNER JOIN location_tree dt ON dt.AddressBookParentId = lh2.AddressBookChildId
                    WHERE lh2.Status <> 'DELETED'
                )
                SELECT AddressBookParentId
                FROM location_tree
            ", ['addressBookId' => $addressBookId]);

            // Extract the child department IDs into an array
            $parentLocationIds = array_map(function ($row) {
                return $row->AddressBookParentId;
            }, $parentLocations);

            // Include the requested department's ID in the array
            array_unshift($parentLocations, $addressBookId);

            return array_filter($parentLocationIds);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * ! all the below functions are for the location validation
     * for bulk location edit and import
     */

    /**
     * function to initialize the location defaults value
     * @param $location
     * @return void
     * @throws \Exception
     */
    public function initializeValidateLocationDefaults(&$location) {
        try {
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
            $location->ParentLocation ??= null;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * function to validate location data
     * @param $location
     * @param $userId
     * @param $clientId
     * @return array
     * @throws \Exception
     */
    public function validateLocationData($location, $clientId, $duplicateLocation) {
        try {
            $errors = [];
            $warnings = [];
            $this->validateWarningFields($location, $warnings);
            $this->validateLocationType($location, $clientId, $errors, $duplicateLocation);
            $this->validateCountry($location, $errors);
            $this->validateState($location, $errors);
            $this->validateCity($location, $errors);
            $this->validateIPSubnets($location, $errors);
            $this->validateCostCenter($location, $errors);
            $this->validateParentLocation($location, $clientId, $errors);
            $this->validationZipCodeLength($location, $errors);
            return [
                'errors' => $errors,
                'warnings' => $warnings
            ];

        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * function to validate warning fields
     * @param $location
     * @param $warnings
     * @return void
     * @throws \Exception
     */
    private function validateWarningFields($location, &$warnings)
    {
        try {

            $requiredWarning = [
                'Zip' => 'Zip code',
                'StreetAddress1' => 'Address line 1',
                'StreetAddress2' => 'Address line 2',
                'Floor' => 'Floor',
                'BuildingName' => 'Building name',
                'Room' => 'Room',
                'City' => 'City',
                'State' => 'State',
                'IPSubnets' => 'IP Subnets',
                'CostCenter' => 'Cost Center',
            ] + (
                !empty($location->AddressBookId)
                ? ['ParentLocation' => 'Parent Location']
                : []
            );

            foreach ($requiredWarning as $field => $label) {
                if (!$location->$field) {
                    $warnings['requiredWarnings'][] = $label;
                }
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * function to validate location type
     * @param $location
     * @param $clientId
     * @param $error
     * @return void
     * @throws \Exception
     */
    public function validateLocationType($location, $clientId, &$errors, &$duplicateLocation) {
        try {
            if (!$location->LocationTypeName) {
                $errors['missingErr'][] = 'location';
            } else {
                $locationExists = checkLocationExists(
                    $clientId,
                    $location->LocationTypeName,
                    $location->LocationTypeId
                        ? $location->LocationTypeId
                        : null
                );
                if ($locationExists || in_array($location->LocationTypeName, $duplicateLocation)) {
                    $errors['duplicateErr'][] = 'location';
                } else {
                    array_push($duplicateLocation, $location->LocationTypeName);
                }
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * function to validate country
     * @param $location
     * @param $error
     * @return void
     * @throws \Exception
     */
    public function validateCountry($location, &$errors) {
        try {
            if (!$location->Country) {
                $errors['missingErr'][] = 'Country';

                $dependentErrors = [
                    'State' => 'cannotInsertStateWithoutErr',
                    'City' => 'cannotInsertCityWithoutErr',
                ];

                foreach ($dependentErrors as $dependentField => $errorKey) {
                    if ($location->{$dependentField}) {
                        $errors[$errorKey]["name"][] = $dependentField;
                        $errors[$errorKey]["name1"][] = 'Country';
                    }
                }
            } else {
                $countryExists = DB::table('Country')
                                ->where('CountryName', $location->Country)
                                ->exists();
                if (!$countryExists) {
                    $errors['notExistErr'][] = 'Country';
                }
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * function to validate state
     * @param $location
     * @param $error
     * @param $warnings
     * @return void
     * @throws \Exception
     */
    private function validateState($location, &$errors) {
        try {
            if ($location->State) {
                $stateExists = DB::table('Country as c')
                ->join('States as s', 's.CountryId', '=', 'c.CountryId')
                ->where('StateName', $location->State)
                    ->where('CountryName', $location->Country)->exists();
                if (!$stateExists) {
                    $errors['notExistErr'][] = 'State';
                }
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * function to validate city
     * @param $location
     * @param $error
     * @param $warnings
     * @return void
     * @throws \Exception
     */
    private function validateCity($location, &$errors) {
        try {
            if ($location->City) {
                $cityExists = DB::table('Country as c')
                    ->join('States as s', 's.CountryId', '=', 'c.CountryId')
                    ->join('City as ci', 'ci.StatesId', '=', 's.StatesId')
                    ->where('CityName', $location->City)
                    ->where('StateName', $location->State)
                    ->where('CountryName', $location->Country)->exists();
                if (!$cityExists) {
                    $errors['notExistErr'][] = 'City';
                }
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * FUNCTION TO VALIDATE IP SUBNETS
     * @param $location
     * @param $error
     * @return void
     * @throws \Exception
     */
    private function validateIPSubnets($location, &$errors) {
        try {
            if ($location->IPSubnets) {
                $ipsubnets = array_map('trim', explode(',', $location->IPSubnets));

                if (count($ipsubnets) > 50) {
                    $errors["maxIPSubnetErr"][] = __('message.max_ipsubnets');
                }

                if (!checkIPSubnet($ipsubnets)) {
                    $errors["invalidIPSubnetErr"][] = __('message.ipsubnet_invalid');
                }
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * FUNCTION TO VALIDATE COST CENTER
     * @param $location
     * @param $error
     * @return void
     * @throws \Exception
     */
    private function validateCostCenter($location, &$errors) {
        if (strlen($location->CostCenter) > 100) {
            $errors["notMoreThanErr"]["name"][] = 'Cost Center';
            $errors["notMoreThanErr"]["limit"][] = 100;
        }
    }

    /**
     * function to validate parent location
     * @param $location
     * @param $userId
     * @param $error
     * @return void
     * @throws \Exception
     */
    private function validateParentLocation($location, $clientId, &$errors) {
        try {
            if ($location->ParentLocation === null || $location->ParentLocation === '') {
                $location->ParentLocation = [];
            }
            if ($location->ParentLocation) {
                $parentLocation = $location->ParentLocation;

                // Check if parent location exists
                $parentLocationExists = DB::table(LOCATIONTYPE_ALIAS)
                ->leftJoin(ADDRESSBOOK_ALIAS, 'ab.LocationTypeId', '=', 'lt.LocationTypeId')
                ->join(LOCATIONHIERARCHY_ALIAS, 'lh.AddressBookChildId', '=', 'ab.AddressBookId')
                ->join('UserClientLink as ucl', 'ucl.UserId', 'ab.UserId')
                ->where('lt.LocationTypeName', $parentLocation)
                ->where('lt.LocationTypeStatus', '<>', User::DELETED)
                ->where('ucl.ClientId', $clientId)
                ->exists();

                if (!$parentLocationExists) {
                    $errors['notExistErr'][] = 'Parent Location';
                } else {
                    if (!empty($location->AddressBookId)) {
                        // Check if ParentLocation matches Address Location Type Name
                        $addressLocationTypeName = DB::table(ADDRESSBOOK_ALIAS)
                            ->leftJoin(LOCATIONTYPE_ALIAS, 'ab.LocationTypeId', '=', 'lt.LocationTypeId')
                            ->where('ab.AddressBookId', $location->AddressBookId)
                            ->value('lt.LocationTypeName');

                        $this->doesParentLocationExist(
                            $parentLocation,
                            $addressLocationTypeName,
                            $location,
                            $clientId,
                            $errors
                        );

                        // Restore original ParentLocation value
                        $location->ParentLocation = $parentLocation;
                    }
                }
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

     /**
     * function to check parent location
     * @param $location
     * @param $userId
     * @return void
     * @throws \Exception
     */
    private function doesParentLocationExist($parentLocation, $addressLocationTypeName, $location, $clientId, &$errors) {
        try {
            if ($parentLocation === $addressLocationTypeName ||$parentLocation === $location->LocationTypeName) {
                $errors["invalidParentChildRelationErr"][] = __('message.invalid_parent_child_relationship');
            } else {
                $this->checkParentLocation($location, $clientId);

                $allChildIds = $this->getChildLocationIds($location->AddressBookId);

                if (
                    count($allChildIds) > 1 &&
                    !empty($location->ParentLocation) &&
                    in_array($location->ParentLocation[0],
                        $allChildIds
                    )
                ) {
                    $errors["invalidParentChildRelationErr"][] = __('message.invalid_parent_child_relationship');
                }
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function validationZipCodeLength($location, &$errors) {
        try {
            if ($location->Zip && strlen($location->Zip) > 10) {
                $errors["notMoreThanErr"]["name"][] = 'Zip Code';
                $errors["notMoreThanErr"]["limit"][] = 10;
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }
    private function getLocationCompanyDetails($request) {
        try {
            if (property_exists($request, 'UI')) {
                $company = User::with(['userClientLink', 'userClientLink.userClient'])
                    ->find($request->UserId);
                return $company->userClientLink;
            }
            return auth('api')->user() ? auth('api')->user()->userClientLink : null;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function getFilterDetails($request, $company) {
        if (property_exists($request, 'Export') && $request->Export) {
            return [
                'CompanyId' => $request->CompanyId,
                'ClientRoleId' => $request->ClientRoleId,
                'ClientId' => $request->ClientId,
            ];
        }

        return [
            'CompanyId' => $company->CompanyId,
            'ClientRoleId' => $company->userClient->RoleId,
            'ClientId' => $company->ClientId,
        ];
    }

    private function getLocationIdsForLocationListing($request, $filterDetails, $childAddressBookIds, $locationNames)
    {
        try {
            return CompanyAddress::join(ADDRESSBOOK_ALIAS, 'CompanyAddress.AddressBookId', '=', 'ab.AddressBookId')
                ->join(LOCATIONTYPE_ALIAS, 'lt.LocationTypeId', '=', 'ab.LocationTypeId')
                ->join('Client as c', 'c.ClientId', '=', 'CompanyAddress.ClientIdAddedBy')
                ->where(['AddressTypeId' => AddressBookModel::OFFICE_ADR])
                ->when(
                    isset($locationNames) && !empty($locationNames),
                    fn($q) => $q->whereIn('lt.LocationTypeName', $locationNames)
                )
                ->when(
                    $filterDetails['ClientId'] != ADMIN_CLIENT_ID,
                    fn($q) => $q->where([
                        'CompanyId' => $filterDetails['CompanyId'],
                        'c.RoleId' => $filterDetails['ClientRoleId'],
                        'CompanyAddress.ClientIdAddedBy' => $filterDetails['ClientId'],
                    ])
                )
                ->when(
                    !empty($request->AddressBookId) && !empty($childAddressBookIds),
                    fn($q) => $q->whereIn('ab.AddressBookId', $childAddressBookIds)
                )
                ->where('ab.LocationTypeId', '<>', null)
                ->pluck('lt.LocationTypeId')
                ->toArray();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function getLocations($request, $filterDetails, $childAddressBookIds, $orderByColumn, $orderByValue) {
        try {
            $query = LocationModel::join(ADDRESSBOOK_ALIAS, 'LocationType.LocationTypeId', '=', 'ab.LocationTypeId')
                ->join('CompanyAddress as ca', 'ca.AddressBookId', '=', 'ab.AddressBookId')
                ->join('Client as c', 'c.ClientId', '=', 'ca.ClientIdAddedBy')
                ->leftJoin('AddressBookIPSubnetLink as abis', function ($join) {
                    $join->on('ab.AddressBookId', '=', 'abis.AddressBookId')
                        ->where('abis.Status', '=', 'Active');
                })
                ->leftJoin($this->getActiveSubnetLinkQuery(), 'abisMin.Id', '=', 'abis.Id')
                ->leftJoin('IPSubnet as ip', 'abisMin.SubnetId', '=', 'ip.SubnetId')
                ->leftJoin(LOCATIONHIERARCHY_ALIAS, 'ab.AddressBookId', '=', 'lh.AddressBookChildId')
                ->leftJoin('AddressBook as ab1', 'ab1.AddressBookId', '=', 'lh.AddressBookParentId')
                ->leftJoin('LocationType as lt1', 'lt1.LocationTypeId', '=', 'ab1.LocationTypeId')
                ->leftJoin('ItemTech', function ($q) use ($request) {
                    $this->joinItemTech($q, $request);
                })
                ->where(['AddressTypeId' => AddressBookModel::OFFICE_ADR])
                ->when(
                    $filterDetails['ClientId'] != ADMIN_CLIENT_ID,
                    fn($q) => $q->where([
                        'CompanyId' => $filterDetails['CompanyId'],
                        'c.RoleId' => $filterDetails['ClientRoleId'],
                        'ca.ClientIdAddedBy' => $filterDetails['ClientId'],
                    ])
                )
                ->when(
                    !empty($request->AddressBookId) && !empty($childAddressBookIds),
                    fn($q) => $q->whereIn('ab.AddressBookId', $childAddressBookIds)
                )
                ->where('ab.LocationTypeId', '<>', null)
                ->where('LocationType.LocationTypeStatus', '<>', LocationModel::DELETED);

            $this->applyFilters($query, $request);
            $this->applySearch($query, $request);
            $this->applyEmptyFilters($query, $request);
            $this->applySortAndGrouping($query, $request, $orderByColumn, $orderByValue);
            $query->whereHas('address', function ($query) use ($request) {
                $this->applyAddressFilters($query, $request);
            });
            return $query->selectRaw(
                'LocationType.LocationTypeName, LocationType.LocationTypeStatus, ab.*,
                count(distinct ItemTech.ItemTechId) as TechnologyCount,
                min(ip.SubnetId) as IPSubnetId,
                lt1.LocationTypeName as ParentLocation'
            );
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function getActiveSubnetLinkQuery() {
        try {
            return DB::raw(
                "(SELECT AddressBookIPSubnetLink.Id, SubnetId, AddressBookId
            FROM AddressBookIPSubnetLink WHERE Status = 'Active') as abisMin"
            );
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function joinItemTech($query, $request) {
        try {
            $query->on('ItemTech.AddressBookId', '=', 'ab.AddressBookId')
            ->where('ItemTechStatus', ACTIVE)
                ->when(
                    UserRoleLink::where(
                        'UserId',
                        property_exists($request, 'Export') && $request->Export
                            ? $request->UserId : auth('api')->user()->UserId
                    )->first()->RoleId === UserRole::ASSET_USER,
                    function ($q) use ($request) {
                        $q->join('ItemAssigned as ia', 'ia.ItemAssignedId', '=', 'ItemTech.ItemAssignedId')
                        ->where('ia.UserId', property_exists($request, 'Export') && $request->Export
                            ? $request->UserId : auth('api')->user()->UserId);
                    }
                )
                ->whereNotIn('ItemTech.LifeCycleStatusId', [ItemTech::DISPOSED, ItemTech::CANCELLED]);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function applyFilters($query, $request) {
        try {
            if (property_exists($request, 'Status') && count($request->Status)) {
                $query->whereIn('LocationType.LocationTypeStatus', $request->Status);
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function applySearch($query, $request) {
        try {
            if (property_exists($request, 'SearchInput')) {
                $searchInput = $request->SearchInput ?? '';
                $query->where(function ($q) use ($searchInput) {
                    $q->where('LocationType.LocationTypeName', 'like', "%$searchInput%")
                    ->orWhereHas('address', function ($query) use ($searchInput) {
                        $query->where('City', 'like', "%$searchInput%")
                        ->orWhere('State', 'like', "%$searchInput%");
                    });
                });
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function applyEmptyFilters($query, $request) {
        try {
            if (property_exists($request, 'EmptyFilters')) {
                $emptyFilters = $request->EmptyFilters;

                if (in_array('IncompleteAddress', $emptyFilters)) {
                    $query->whereNull(['ab.Zip', 'ab.City', 'ab.State', 'ab.StreetAddress1'], 'or');
                }
                if (in_array('NoZip', $emptyFilters)) {
                    $query->whereNull('ab.Zip');
                }
                if (in_array('NoState', $emptyFilters)) {
                    $query->whereNull('ab.State');
                }
                if (in_array('NoCity', $emptyFilters)) {
                    $query->whereNull('ab.City');
                }
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }


    private function applySortAndGrouping($query, $request, $orderByColumn, $orderByValue) {
        try {
            $query->groupByRaw('LocationType.LocationTypeId, ab.AddressBookId, lt1.LocationTypeName')
        ->when(
            property_exists($request, 'Sort'),
            fn($q) => $q->orderBy($orderByColumn, $orderByValue),
            fn($q) => $q->orderBy('CreatedAt', 'desc')
        )
            ->when(
                property_exists($request, 'locationAssetAssigned')
                && in_array('NoAssignedAsset', $request->locationAssetAssigned),
                fn($q) => $q->having('TechnologyCount', '<', 1)
            );
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function applyAddressFilters($query, $request) {
        try {
            $query->when(
                property_exists($request, 'Filters') && count($request->Filters),
                fn($q) => $q->where(function ($q) use ($request) {
                    foreach ($request->Filters as $country) {
                        $country = (array)$country; // To handle export file
                        $q->orWhere('Country', $country['Country'])->when(
                            array_key_exists('States', $country)
                                && count($country['States']) > 0,
                            fn($q) => $q->where(function ($q) use ($country) {
                                foreach ($country['States'] as $state) {
                                    $state = (array)$state; // To handle export file
                                    $q->orWhere('State', $state['State'])->when(
                                        array_key_exists('Cities', $state)
                                            && count($state['Cities']) > 0,
                                        fn($q) => $q->where(function ($q) use ($state) {
                                            $q->whereIn('City', $state['Cities']);
                                        })
                                    );
                                }
                            })
                        );
                    }
                })
            );
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    protected function uploadIPSubnetToS3($clientId, $newIPsubnet)
    {
        try {
            $fileName = $clientId . '.txt';
            $filePath = IPSUBNET_S3_FILEPATH . $fileName;
            $subnets = [];

            if (Storage::disk(S3_PRIVATE_BUCKET)->exists($filePath)) {
                // Get current subnets from the file
                $existingContent = Storage::disk('s3')->get($filePath);
                $subnets = array_filter(array_map('trim', explode("\n", $existingContent)));
            } else {
                // File does not exist: get subnets from the DB
                $subnets = DB::table('IPSubnet')
                    ->where('ClientId', $clientId)
                    ->pluck('Subnet')
                    ->toArray();
            }

            // Add the new subnet
            $subnets[] = $newIPsubnet;

            // Remove duplicates
            $subnets = array_unique($subnets);

            // Filter valid subnets
            $subnets = array_filter($subnets, function ($subnet) {
                return checkInternalIPSubnet($subnet);
            });

            // Prepare file content
            $content = implode("\n", $subnets);

            // Upload or update the file
            Storage::disk(S3_PRIVATE_BUCKET)->put($filePath, $content);
        } catch (\Exception $e) {
            throw new \Exception("Unable to update IP subnet list.");
        }
    }
}
