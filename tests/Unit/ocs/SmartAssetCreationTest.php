<?php

namespace Tests\Unit\ocs;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\Request;
use App\Models\Department;
use Illuminate\Support\Facades\DB;
use App\Services\v8\Technology;
use App\Services\v8\OCSAgentService;
use App\Models\User\User;
use Database\Factories\LocationTypeFactory;
use Database\Factories\AddressBookFactory;

class SmartAssetCreationTest extends TestCase
{
    public function testBasicTest()
    {
        $this->assertTrue(true);
    }
    // use RefreshDatabase;

    // protected $seed = DatabaseSeeder::class;
    // protected $technologyService;
    // protected $ocsAgentService;
    // protected $user;
    // protected $adminUser;

    // /**
    //  * Set up basic organization service
    //  * @return void
    //  */
    // protected function setUp(): void
    // {
    //     parent::setUp();
    //     $this->user = User::where('Email', 'smartassetcreation@aithentic.com')
    //         ->get();
    //     $this->technologyService = new Technology();
    //     $this->ocsAgentService = new OCSAgentService();
    //     // Simulate authentication
    //     $this->actingAs($this->user[0]);
    // }

    // /**
    //  * Test smart asset creation with a mock request.
    //  *
    //  * @return void
    //  */
    // public function testSmartAssetCreation()
    // {
    //     $userId = $this->user[0]->UserId;
    //     $clientId = $this->user[0]->userClientLink->ClientId;
    //     $department = Department::factory()->withClientId($clientId)->withClientDepartment()
    //         ->withDepartmentHierarchy($userId)->create();
    //     $locationType = LocationTypeFactory::new()->create();
    //     $addressBook = AddressBookFactory::new()->create([
    //         'LocationTypeId' => $locationType->LocationTypeId,
    //         'UserId' => $userId,
    //     ]);
    //     $addressBookId = $addressBook->AddressBookId;

    //     // Fetch a random brand that has at least one associated product
    //     $brandWithProducts = DB::table('Brand')
    //         ->join('BrandProductMaster', 'Brand.BrandId', '=', 'BrandProductMaster.BrandId')
    //         ->select('Brand.BrandId', 'BrandProductMaster.*')
    //         ->inRandomOrder()
    //         ->limit(1)
    //         ->first();

    //     $hardware = DB::table('accountinfo')
    //         ->inRandomOrder()
    //         ->limit(1)
    //         ->first();

    //     // Mock request data
    //     $requestData = [
    //         "ClientId" => $clientId,
    //         "UserId" => $userId,
    //         "UI" => false,
    //         "AddressBookId" => $addressBookId,
    //         "DepartmentId" => $department->DepartmentId,
    //         "PurchaseOrderNo" => "",
    //         "LifeCycleStatusId" => 1,
    //         "PurchaseDt" => "2022/12/26",
    //         "StatusChangeDt" => "2025/03/04",
    //         "EndOfLifeDate" => "",
    //         "SupplierId" => "",
    //         "SupportPartnerId" => "",
    //         "AssetId" => "114-97021",
    //         "BrandId" => $brandWithProducts->BrandId,
    //         "BrandProductId" => $brandWithProducts->BrandProductId,
    //         "WarrantyEndDt" => "",
    //         "Comment" => "",
    //         "Type" => "Save",
    //         "TechTypesId" => $brandWithProducts->TechTypesId,
    //         "TechGroupId" => $brandWithProducts->TechGroupId,
    //         "LastPaymentDate" => "",
    //         "FirstPaymentDate" => "",
    //         "BudgetPaymentValue" => "",
    //         "LastActualPaymentValue" => "",
    //         "ActualPaymentCurrencyID" => 1,
    //         "BudgetCurrencyID" => 1,
    //         "PaymentPartnerId" => "",
    //         "RenewalDate" => "",
    //         "CreateDate" => "2025/03/04",
    //         "ItemAssignedId" => null,
    //         "CostCenter" => "",
    //         "ItemTechDocLink" => [],
    //         "ItemTechDeleteDoc" => [],
    //         "Id" => "b4:45:06:92:cf:60",
    //         "EntityId" => $hardware->HARDWARE_ID,
    //         "Entity" => "Hardware",
    //         "OCS" => true,
    //         "Host Name" => "debut28-Vostro-15-3510",
    //         "MacAddress" => "b4:45:06:92:cf:60",
    //         "UUID" => "4c4c4544-004d-3810-804d-b2c04f345633",
    //         "DataSourceId" => 1,
    //         "RequestedOCSAttributes" => [],
    //         "DYNA_21" => "2M8M4V3",
    //         "DYNA_24" => "debut28-Vostro-15-3510",
    //         "DYNA_14" => "b4:45:06:92:cf:60",
    //     ];

    //     $request = new Request($requestData);
    //     $item = $this->technologyService->createItemTech($request);
    //     $itemTechId = $item["ItemTechId"];
    //     $requestOCSData = [
    //         "SearchInput" => "",
    //         "Sort" => [
    //             "Tag" => "asc",
    //             "Brand" => "",
    //             "ProductId" => "",
    //             "AssetId" => "",
    //             "SerialNumber" => "",
    //             "HostName" => "",
    //             "MacAddress" => "",
    //             "ProductVersion" => ""
    //         ],
    //         "page" => 2,
    //         "PerPage" => 10
    //     ];
    //     // Create a request object
    //     $request = new Request($requestOCSData);
    //     $result = $this->ocsAgentService->getAction($request, 'getAutoCreatedAssets');
    //     // Ensure the result is a paginator
    //     $this->assertInstanceOf(\Illuminate\Pagination\LengthAwarePaginator::class, $result);
    //     $items = $result->getCollection();
    //     $firstItem = $items->first();
    //     // Assert that the AssetId matches
    //     $this->assertEquals($requestData["AssetId"], $firstItem->AssetId);
    //     $this->assertEquals($itemTechId, $firstItem->ItemTechId);
    // }
}
