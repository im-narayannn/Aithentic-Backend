<?php

namespace Tests\Unit;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Database\Seeders\DatabaseSeeder;
use App\Services\v8\OrganizationService;
use Illuminate\Http\Request;
use app\Models\Department;
use app\Models\Clients\Client;

class DepartmentTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = DatabaseSeeder::class;
    protected $organizationService;
    protected $user;
    protected $adminUser;
    protected const DEPARTMENT_NAMES = [
        'TEST' => 'Test Department',
        'INVALID' => 'Invalid Department',
        'DELETED' => 'Deleted Department'
    ];


    /**
     * set up basic organization service
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        $user = getUserAndAdminUser();
        $this->user = $user['user'];
        $this->adminUser = $user['adminUser'];
        $this->organizationService = app(OrganizationService::class);
    }

    /**
     * test case for authenticated user
     */
    public function testOrganizationServiceInitializesWithSeededUser()
    {
        mockAuthUser($this->user);
        $this->organizationService = new OrganizationService();

        $this->assertEquals($this->user, $this->organizationService->getAuthenticateUser());
        $this->assertEquals($this->user->UserId, $this->organizationService->getAuthenticateUserId());
        $this->assertEquals($this->user->userClientLink->ClientId, $this->organizationService->getAuthenticateClientId());
    }

    /**
     * test case for unauthenticated user
     */
    public function testOrganizationServiceHandlesUnauthenticatedUser()
    {
        mockAuthUser();

        $this->assertNull($this->organizationService->getAuthenticateUser());
        $this->assertNull($this->organizationService->getAuthenticateUserId());
        $this->assertNull($this->organizationService->getAuthenticateClientId());
    }

    /**
     * test case for invalid method case
     */
    public function testInvalidMethodAction()
    {
        mockAuthUser($this->user);
        $result = $this->organizationService->getAction(new Request(), 'invalidAction');

        $this->assertEquals('Invalid method name', $result);
    }

    /**
     * test case for add new department
     */
    public function testAddDepartment($status = 'Active')
    {
        mockAuthUser($this->user);

        $request = new Request([
            'clientId' => $this->user->userClientLink->ClientId,
            'department_name' => self::DEPARTMENT_NAMES['TEST'],
            'status' => $status,
            'costCenter' => null,
            'testing' => true,
        ]);

        $result = $this->organizationService->getAction($request, 'addDepartment', false);

        $this->assertInstanceOf(Department::class, $result);
        $this->assertDatabaseHas('Department', [
            'DepartmentName' => self::DEPARTMENT_NAMES['TEST'],
            'DepartmentStatus' => $status === 'Active' ? '1' : '0',
            'ClientId' => $request->clientId,
        ]);
        $this->assertDatabaseHas('DepartmentHierarchy', [
            'DepartmentChildId' => $result->DepartmentId,
            'ClientId' => $request->clientId,
            'Status' => 'Active'
        ]);
    }

    /**
     * Test case for adding a department with Inactive status.
     */
    public function testAddDepartmentWithInactiveStatus()
    {
        mockAuthUser($this->user);

        $request = new Request([
            'clientId' => $this->user->userClientLink->ClientId,
            'department_name' => self::DEPARTMENT_NAMES['INVALID'],
            'status' => 'Inactive',
            'costCenter' => null,
            'testing' => true,
        ]);

        $result = $this->organizationService->getAction($request, 'addDepartment', false);

        $this->assertInstanceOf(\App\Models\Department::class, $result);
        $this->assertEquals([
            'DepartmentName' => self::DEPARTMENT_NAMES['INVALID'],
            'ClientId' => $request->clientId,
            'DepartmentStatus' => '0',
        ], $result->only(['DepartmentName', 'ClientId', 'DepartmentStatus']));

        $this->assertDatabaseHas('Department', [
            'DepartmentName' => self::DEPARTMENT_NAMES['INVALID'],
            'DepartmentStatus' => '0',
            'ClientId' => $request->clientId
        ]);

        $this->assertDatabaseHas('DepartmentHierarchy', [
            'DepartmentChildId' => $result->DepartmentId,
            'DepartmentParentId' => null,
            'ClientId' => $request->clientId,
            'Status' => 'Active'
        ]);
    }

    /**
     * Test case for department with duplicate name for different client.
     */
    public function testAddDepartmentWithDuplicateNameForDifferentClient()
    {
        // Get a different client than the user's client
        $differentClient = Client::where('ClientId', '<>', $this->user->userClientLink->ClientId)
            ->where('ClientStatus', 'Active')
            ->firstOrFail();

        $department = Department::factory()->make([
            'ClientId' => $differentClient->ClientId
        ]);
        $department->save();
        mockAuthUser($this->user);

        $request = new Request([
            'clientId' => $this->user->userClientLink->ClientId,
            'department_name' => $department->DepartmentName,
            'status' => 'Active',
            'costCenter' => null,
            'testing' => true,
        ]);

        $result = $this->organizationService->getAction($request, 'addDepartment', false);

        $this->assertDatabaseHas('Department', [
            'DepartmentName' => $department->DepartmentName,
            'DepartmentStatus' => '1',
            'ClientId' => $this->user->userClientLink->ClientId
        ]);

        $this->assertDatabaseHas('Department', [
            'DepartmentName' => $department->DepartmentName,
            'DepartmentStatus' => '1',
            'ClientId' => $differentClient->ClientId
        ]);

        $this->assertDatabaseHas('DepartmentHierarchy', [
            'DepartmentChildId' => $result->DepartmentId,
            'DepartmentParentId' => null,
            'ClientId' => $this->user->userClientLink->ClientId,
            'Status' => 'Active'
        ]);
    }

    /**
     * Test restoring a deleted department for a client.
     */
    public function testRestoreDeletedDepartment()
    {
        mockAuthUser($this->user);
        $clientId = $this->user->userClientLink->ClientId;
        $department = Department::factory()->withClientId($clientId)->withClientDepartment(now(), 'CC123')->create();
        $request = new Request([
            'clientId' => $clientId,
            'department_name' => $department->DepartmentName,
            'status' => Department::ACTIVE,
            'costCenter' => 'CC123',
            'testing' => true,
        ]);

        $result = $this->organizationService->getAction($request, 'addDepartment', false);

        $this->assertSame(1, $result);
        $this->assertDatabaseHas('ClientDeptLink', [
            'DepartmentId' => $department->DepartmentId,
            'DeletedAt' => null
        ]);
    }

    /**
     * Test getting preset and custom departments list
     */
    public function testGetPreSetAndCustomDepartmentsList()
    {
        // Mock Auth::user() to return the seeded user
        mockAuthUser($this->user);

        // Initialize the organization service
        $this->organizationService = app(OrganizationService::class);
        // Retrieve the ClientId associated with the authenticated user
        $clientId = $this->user->userClientLink->ClientId;

        // create Departments
        Department::factory()->count(3)->withClientId($clientId)->withClientDepartment()->create();
        // Call the service method to fetch preset and custom departments
        $result = $this->organizationService->getAction(null, 'getPreSetAndCustomDepartmentsList');

        $expectedTotalCount = Department::whereIn('ClientId', [$clientId, 1])
            ->where('DepartmentStatus', Department::ACTIVE)
            ->count();
        // Assert that the retrieved result matches the expected count
        $this->assertCount($expectedTotalCount, $result);
    }

    /**
     * Test case for getting a department by ID.
     */
    public function testGetDepartmentById()
    {
        mockAuthUser($this->user);
        $clientId = $this->user->userClientLink->ClientId;
        $departmentId = Department::factory()->withClientId($clientId)->create()->DepartmentId;

        $request = new Request(['departmentId' => $departmentId]);
        $result = $this->organizationService->getAction($request, 'getDepartmetById');

        $this->assertCount(1, $result);
        $this->assertEquals($departmentId, $result->first()->DepartmentId);
    }

    /**
     * Test case for Edit Department
     */
    public function testEditDepartmentForAdminCreatesNewDepartment()
    {
        mockAuthUser($this->adminUser);

        $this->organizationService = app(OrganizationService::class);

        $userId = $this->adminUser->UserId;

        $adminClientId = getAdminClientId($userId);

        $department = Department::factory()->withClientId($adminClientId)->withClientDepartment()
            ->withDepartmentHierarchy($userId)->create();

        $request = new Request([
            'departmentId' => $department->DepartmentId,
            'department_name' => 'New Department',
            'status' => 0,
            'clientId' => $adminClientId,
            'costCenter' => null,
            'testing' => true,
        ]);
        $result = $this->organizationService->getAction($request, 'editDepartment', 'false');
        $this->assertEquals('true', $result);
    }
}
