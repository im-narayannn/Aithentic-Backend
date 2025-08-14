<?php

namespace App\Services\Traits\v7;

use App\Jobs\v7\UpdateUserRedisV7 as UpdateUserRedis;
use App\Events\v7\ExportFilesV7 as ExportFiles;
use App\Models\Address\AddressBook;
use App\Models\Clients\Client;
use App\Models\Clients\ClientDeptLink;
use App\Models\Clients\ClientDefaultRenewalYear;
use App\Models\User\UserClientLink;
use App\Models\Department;
use App\Models\DepartmentHierarchy;
use Illuminate\Support\Facades\DB;
use App\Models\Alerts\Alert;
use App\Models\ClientDefaultBehaviour;
use App\Models\Company\CompanyIndustry;
use App\Models\Industry;
use App\Models\Technology\ItemAssigned;
use App\Models\Technology\ItemTech;
use App\Models\Technology\TechCost;
use App\Models\User\User;
use App\Models\User\UserRole;
use Carbon\Carbon;
use Exception;
use stdClass;
use Illuminate\Support\Facades\Auth;
use app\Services\v7\OrganizationService;

/** php:S112 is Used to ignore the throw Generic exception sonar error
 * @SuppressWarnings("php:S112")
 */
trait DepartmentTrait
{
    /**
     * functions related to add department
     */
    private function isDepartmentExistWithAdmin($data)
    {
        try {
            $nonAdminCount = $data->where('ClientId', '!=', UserRole::ADMIN)->count();
            $adminCount = $data->where('ClientId', UserRole::ADMIN)->count();
            $totalCount = $data->count();

            return ($nonAdminCount && !$adminCount) || !$totalCount;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function handleAdminDepartment($data, $clientId, $request, $isBulkImport, $languageId, $status)
    {
        try {
            if (!$this->departmentExistsForClient($data, $clientId)) {
                return $this->createDepartment($request, $isBulkImport, $languageId, $status, $clientId);
            } else {
                return $this->updateDepartmentForClient($data, $clientId, $request, $isBulkImport);
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }
    private function departmentExistsForClient($data, $clientId)
    {
        try {
            return $data->where('ClientId', '=', $clientId)->count() ||
                $data->count();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function createDepartment($request, $isBulkImport, $languageId, $status, $clientId)
    {
        try {
            $organizationService = new OrganizationService();
            $user = Auth::user();
            $addDepartment = Department::create([
                'DepartmentName' => $request->department_name,
                'LanguageId' => $languageId,
                'ClientId' => $clientId,
                'DepartmentStatus' => $status
            ]);
            $lastDepartmentId = $addDepartment->DepartmentId;

            ClientDeptLink::create([
                'DepartmentId' => $lastDepartmentId,
                'ClientId' => $clientId,
                'CostCenter' => $request->costCenter
            ]);

            if (!$isBulkImport) {
                $organizationService
                    ->createOrUpdateDepartmentHierarchy($addDepartment->DepartmentId, $request, $user);
                // add this condition to bypass the testing for now
                if(!$request->has('testing')) {
                    ExportFiles::dispatch(
                        DEPARTMENT_LISTING,
                        [],
                        $user,
                        CREATE,
                        $user->UserId,
                        ''
                    );
                    updateUserRedis($user->UserId);
                }
                
            }

            return $addDepartment;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function updateDepartmentForClient($data, $clientId, $request, $isBulkImport)
    {
        try {
            $data = $data->where('ClientId', '=', $clientId)->first();
            $clientDeptData = ClientDeptLink::where([
                'DepartmentId' => $data->DepartmentId,
                'ClientId' => $clientId
            ])->withTrashed()->first();

            if ($clientDeptData && !is_null($clientDeptData->DeletedAt)) {
                return $this->restoreDepartmentForClient($data, $request, $isBulkImport);
            }

            if ($isBulkImport) {
                return ['errors' => __('message.already_exists', ['name' => 'Department'])];
            }

            return false;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }
    private function restoreDepartmentForClient($data, $request, $isBulkImport)
    {
        try {
            $user = Auth::user();
            $organizationService = new OrganizationService();
            Department::where('DepartmentId', $data->DepartmentId)
                ->update(['DepartmentStatus' => $request->status, 'DeletedAt' => null]);

            $restoreDept = ClientDeptLink::where([
                'DepartmentId' => $data->DepartmentId,
                'ClientId' => $request->clientId
            ])
                ->withTrashed()->update(['CostCenter' => $request->costCenter, 'DeletedAt' => null]);

            $organizationService->createOrUpdateDepartmentHierarchy($data->DepartmentId, $request, $user);
            if (!$isBulkImport && !$request->has('testing')) {
                ExportFiles::dispatch(DEPARTMENT_LISTING, [], $user, CREATE, $user->UserId, '');
                updateUserRedis($user->UserId);
            }

            return $restoreDept;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }
    private function handleClientDepartment($data, $clientId, $request, $isBulkImport, $languageId, $status)
    {
        try {
            $data = $data->where('ClientId', ADMIN_CLIENT_ID)->first();

            if (!$data || $data->DepartmentStatus !== $status) {
                $department = Department::create([
                    'DepartmentName' => $request->department_name,
                    'LanguageId' => $languageId,
                    'ClientId' => $clientId,
                    'DepartmentStatus' => $status
                ]);
            }
            // Check if department is exist in ClientDeptLink with this ClientId
            return $this->updateClientDepartmentLink($data, $clientId, $request, $isBulkImport, $department ?? null);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }
    private function updateClientDepartmentLink($data, $clientId, $request, $isBulkImport, $department)
    {
        try {
            $user = Auth::user();
            $organizationService = new OrganizationService();
            $getClientLinkDept = ClientDeptLink::where('DepartmentId', $data->DepartmentId)
                ->where('ClientId', $clientId)->withTrashed()->first();

            if (($getClientLinkDept && !is_null($getClientLinkDept->DeletedAt)) || is_null($getClientLinkDept)) {
                $addDepartment = ClientDeptLink::withTrashed()->updateOrCreate([
                    'DepartmentId' => $data->DepartmentId,
                    'ClientId' => $clientId
                ], [
                    'DepartmentId' => isset($department) ? $department->DepartmentId : $data->DepartmentId,
                    'CostCenter' => $request->costCenter,
                    'DeletedAt' => null
                ]);

                $organizationService->createOrUpdateDepartmentHierarchy($addDepartment->DepartmentId, $request, $user);

                if (!$isBulkImport && !$request->has('testing')) {
                    ExportFiles::dispatch(DEPARTMENT_LISTING, [], $user, CREATE, $user->UserId, '');
                    updateUserRedis($user->UserId);
                }
                return $addDepartment;
            } else {
                // Department already exist in ClientDeptLink table with this ClientId
                // Return error-only message if bulk import
                if ($isBulkImport) {
                    return ['errors' => __('message.already_exists', ['name' => 'Department'])];
                }
                return false;
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function updateNonAdminDepartment($request, $isBulkImport, $user)
    {
        try {
            $organizationService = new OrganizationService();
            Department::where('DepartmentId', $request->departmentId)->update(array(
                'DepartmentName' => $request->department_name,
                'DepartmentStatus' => $request->status
            ));
            ClientDeptLink::where([
                'DepartmentId' => $request->departmentId,
                'ClientId' => $request->clientId
            ])->update([
                'CostCenter' => $request->costCenter,
            ]);
            if (!$isBulkImport) {
                $organizationService
                    ->createOrUpdateDepartmentHierarchy($request->departmentId, $request, $user);
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    /**
     * functions related to departement heirarchy
     */

    private function getExistingChildHierarchies($departmentId, $clientId)
    {
        try {
            return DepartmentHierarchy::where('DepartmentParentId', $departmentId)
                ->where('ClientId', $clientId)
                ->where('Status', '<>', ItemTech::DELETED)
                ->pluck('DepartmentChildId')
                ->toArray();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function processParentRelationships($request, $departmentId, $userId)
    {
        try {
            $newParentId = (
                isset($request->DepartmentParents) &&
                is_array($request->DepartmentParents) &&
                count($request->DepartmentParents) > 0
            ) ? $request->DepartmentParents[0] : null;
            DepartmentHierarchy::updateOrCreate(
                [
                    'DepartmentChildId' => $departmentId,
                    'ClientId' => $request->clientId,
                ],
                [
                    'DepartmentParentId' => $newParentId,
                    'Status' => ItemTech::ACTIVE,
                    'CreatedBy' => $userId,
                    'UpdatedBy' => $userId
                ]
            );
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function processChildRelationships($departmentId, $request, $user, $existingChildHierarchies)
    {
        try {
            if (isset($request->DepartmentChilds) && is_array($request->DepartmentChilds) && count($request->DepartmentChilds) > 0) {

                // Get the new child IDs from the request
                $newChildIds = $request->DepartmentChilds;

                // Find the children that need to be removed (present in DB but not in the request)
                $childrenToRemove = array_diff($existingChildHierarchies, $newChildIds);

                // Find the children that need to be added (present in the request but not in DB)
                $childrenToAdd = array_diff($newChildIds, $existingChildHierarchies);

                // Delete old child relationships that are not in the new request
                if ($childrenToRemove > 0) {
                    $this->removeChildRelationships($childrenToRemove, $request->clientId, $user->UserId);
                }

                // Insert new child relationships that were added in the request
                if (count($childrenToAdd) > 0) {
                    $this->addChildRelationships($childrenToAdd, $departmentId, $request->clientId, $user->UserId);
                }
            } else {
                $this->removeAllChildRelationships($existingChildHierarchies, $request->clientId, $user->UserId);
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function removeChildRelationships($childrenToRemove, $clientId, $userId)
    {
        try {
            foreach ($childrenToRemove as $childId) {
                DepartmentHierarchy::updateOrCreate(
                    [
                        'DepartmentChildId' => $childId,
                        'ClientId' => $clientId,
                    ],
                    [
                        'DepartmentParentId' => null,
                        'Status' => ItemTech::ACTIVE,
                        'CreatedBy' => $userId,
                        'UpdatedBy' => $userId
                    ]
                );
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function addChildRelationships($childrenToAdd, $departmentId, $clientId, $userId)
    {
        try {
            foreach ($childrenToAdd as $childId) {
                DepartmentHierarchy::updateOrCreate(
                    [
                        'DepartmentChildId' => $childId,
                        'ClientId' => $clientId,
                    ],
                    [
                        'DepartmentParentId' => $departmentId,
                        'Status' => ItemTech::ACTIVE,
                        'CreatedBy' => $userId,
                        'UpdatedBy' => $userId
                    ]
                );
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function removeAllChildRelationships($existingChildHierarchies, $clientId, $userId)
    {
        try {
            foreach ($existingChildHierarchies as $childId) {
                DepartmentHierarchy::updateOrCreate(
                    [
                        'DepartmentChildId' => $childId,
                        'ClientId' => $clientId,
                    ],
                    [
                        'DepartmentParentId' => null,
                        'Status' => ItemTech::ACTIVE,
                        'CreatedBy' => $userId,
                        'UpdatedBy' => $userId
                    ]
                );
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public static function getChildDepartmentIds($departmentName, $clientId)
    {
        try {
            // Fetch the DepartmentId of the requested department by its name
            $department = DB::table(CLIENTDEPTLINK_ALIAS)
                ->leftJoin(DEPARTMENT_ALIAS, 'd.DepartmentId', '=', 'cd.DepartmentId')
                ->where('cd.ClientId', '=', $clientId)
                ->where('d.DepartmentName', $departmentName)->first();

            $departmentId = $department->DepartmentId;

            // Recursive query to fetch child department IDs
            $childDepartments = DB::select("
        WITH RECURSIVE department_tree AS (
            SELECT dh.DepartmentChildId
            FROM DepartmentHierarchy dh
            WHERE dh.DepartmentParentId = :departmentId
            AND dh.ClientId = :clientId
            AND dh.Status <> 'DELETED'

            UNION ALL

            SELECT dh2.DepartmentChildId
            FROM DepartmentHierarchy dh2
            INNER JOIN department_tree dt ON dt.DepartmentChildId = dh2.DepartmentParentId
            WHERE dh2.Status <> 'DELETED'
            AND dh2.ClientId = :clientId2
        )
        SELECT DepartmentChildId
        FROM department_tree
    ", [
                'departmentId' => $departmentId,
                'clientId' => $clientId,
                'clientId2' => $clientId
            ]);

            // Extract the child department IDs into an array
            $childDepartmentIds = array_map(function ($row) {
                return $row->DepartmentChildId;
            }, $childDepartments);

            // Include the requested department's ID in the array
            array_unshift($childDepartmentIds, $departmentId);

            return $childDepartmentIds;
        } catch (\Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    public static function getParentDepartmentIds($departmentName, $clientId)
    {
        try {
            // Fetch the DepartmentId of the requested department by its name
            $department = DB::table(CLIENTDEPTLINK_ALIAS)
                ->leftJoin(DEPARTMENT_ALIAS, 'd.DepartmentId', '=', 'cd.DepartmentId')
                ->where('cd.ClientId', '=', $clientId)
                ->where('d.DepartmentName', $departmentName)->first();

            $departmentId = $department->DepartmentId;

            // Recursive query to fetch child department IDs
            $parentDepartments = DB::select("
        WITH RECURSIVE department_tree AS (
            SELECT dh.DepartmentParentId
            FROM DepartmentHierarchy dh
            WHERE dh.DepartmentChildId = :departmentId
            AND dh.ClientId = :clientId
            AND dh.Status <> 'DELETED'

            UNION ALL

            SELECT dh2.DepartmentParentId
            FROM DepartmentHierarchy dh2
            INNER JOIN department_tree dt ON dt.DepartmentParentId = dh2.DepartmentChildId
            WHERE dh2.Status <> 'DELETED'
            AND dh2.ClientId = :clientId2
        )
        SELECT DepartmentParentId
        FROM department_tree
    ", [
                'departmentId' => $departmentId,
                'clientId' => $clientId,
                'clientId2' => $clientId
            ]);

            // Extract the child department IDs into an array
            $parentDepartmentIds = array_map(function ($row) {
                return $row->DepartmentParentId;
            }, $parentDepartments);

            return array_filter($parentDepartmentIds);
        } catch (\Exception $e) {
            throw new Exception($e->getMessage());
        }
    }


    public function initializeValidateDepartmentDefaults(&$department)
    {
        try {
            $department->department_name ??= null;
            $department->costCenter ??= null;
            $department->status ??= null;
            $department->departmentId ??= null;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    public function validateDepartmentData($department, $clientId)
    {
        try {
            $errors = [];
            $warnings = [];
            $this->validateWarningFields($department, $warnings);
            $this->validateDepartmentName($department, $clientId, $errors);
            $this->validateDepartmentStatus($department, $errors);
            return [
                'errors' => $errors,
                'warnings' => $warnings
            ];
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function validateWarningFields($department, &$warnings)
    {
        try {
            $requiredWarning = [
                'costCenter' => 'Cost Center'
            ];

            foreach ($requiredWarning as $field => $label) {
                if (!$department->$field) {
                    $warnings['requiredWarnings'][] = $label;
                }
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function validateDepartmentName($department, $clientId, &$errors)
    {
        try {
            $clientLinkExists = '';
            if (!$department->department_name) {
                // If department name is empty
                $errors['missingErr'][] = 'Department Name';
            } else {
                // Check if department is already exists in the department table with client or not
                $isDepartmentExists = Department::where([
                    'DepartmentName' => $department->department_name,
                    'ClientId' => $clientId,
                    'DeletedAt' => null
                ])->when(
                    $department->departmentId,
                    fn($q) => $q->where('DepartmentId', '<>', $department->departmentId)
                )->first();
                // Check if department already exists in the ClientDeptLink table,
                // meaning it was previously created by an administrator and linked
                // with the currently logged-in client
                $clientDeptLink = Department::where([
                    'DepartmentName' => $department->department_name,
                    'ClientId' => UserRole::ADMIN
                ])->when(
                    $department->departmentId,
                    fn($q) => $q->where('DepartmentId', '<>', $department->departmentId)
                )
                    ->first();
                if ($clientDeptLink != null) {
                    $clientLinkExists = ClientDeptLink::where([
                        'DepartmentId' => $clientDeptLink->departmentId,
                        'ClientId' => $clientId,
                        'DeletedAt' => null
                    ])->first();
                }
                if ($isDepartmentExists || $clientLinkExists) {
                    $errors['duplicateErr'][] = 'Department';
                }
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }

    private function validateDepartmentStatus($department, &$errors)
    {
        try {
            $statusMap = ['0', '1', 'Active', 'Inactive'];
            if ($department->status != '') {
                if (!in_array($department->status, $statusMap)) {
                    $errors["valueMustBeErr"]["name"][] = 'Status';
                    $errors["valueMustBeErr"]["value"][] = 'Active or Inactive';
                }
            } else {
                $errors['missingErr'][] = 'Status';
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }
}
