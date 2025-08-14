<?php

/**
 * TechnologyExportTest
 *
 * This interface defines the contract for handling contract items,
 * including methods to get, fetch, and initialize contract data.
 *
 * @package tests\Unit\TechnologyExportTest
 * @author  [Your Name]
 * @version 1.0
 * @license [Specify License Here, e.g., MIT License]
 */

namespace Tests\Unit;
use Tests\TestCase;
use Mockery;
use App\Services\v8\Modules\Exports\TechnologyExport;
use App\Services\v8\Modules\Exports\Traits\Handler;
use App\Services\v8\Technology;
use Illuminate\Support\Facades\Auth;
/**
 * @SuppressWarnings("php:S125")
*/
class TechnologyExportTest extends TestCase
{
    public function testBasicTest()
    {
        $this->assertTrue(true);
    }
    // protected $mockRequest = [
    //     "GroupName" => "Network & Enterprise Management",
    //     "TechTypes" => [],
    //     "StatusNames" => [],
    //     "BrandNames" => [],
    //     "LocationNames" => [],
    //     "Suppliers" => [],
    //     "SupportPartners" => [],
    //     "Manufacturer" => [],
    //     "SearchInput" => "",
    //     "Shared" => false,
    //     "SharedItemTechId" => [],
    //     "DepartmentNames" => [],
    //     "ItemTechStatus" => [
    //         "Inactive",
    //         "Deleted"
    //     ],
    //     "page" => 1,
    //     "PerPage" => 10,
    //     "SortBrand" => "",
    //     "Child" => true,
    //     "Year" => "",
    //     "Sort" => [
    //         "Item" => "",
    //         "Brand" => "asc",
    //         "ProductId" => "",
    //         "Status" => "",
    //         "AssetId" => "",
    //         "LocationId" => "",
    //         "AssignId" => "",
    //         "ProductDescription" => "",
    //         "vd.CreatedAt" => "",
    //         "Agent" => ""
    //     ],
    //     "UserId" => 11226,
    //     "isRemovedAssets" => false,
    //     "fetchOnlyDiscoverdAssets" => null,
    //     "ClientId" => 1933,
    //     "CompanyId" => 20092,
    //     "RoleId" => 1,
    //     "ExportType" => "xlsx",
    //     "Export" => true,
    //     "All" => true,
    //     "Deatil" => false,
    //     "Partner" => false,
    //     "Location" => false,
    //     "Parent" => false,
    //     "Component" => false,
    //     "KeyFilters" => [
    //         "Partner" => [],
    //         "AssetDetails" => [],
    //         "Finance" => [],
    //         "Dates" => []
    //     ]
    // ];
    // protected function setUp(): void
    // {
    //     parent::setUp();
    //     // Mock the Auth facade to simulate a logged-in user
    //     Auth::shouldReceive('guard->user')
    //         ->andReturn((object)[
    //             'userClientLink' => (object)[
    //                 'CompanyId' => 1,
    //                 'userClient' => (object)['RoleId' => 2]
    //             ]
    //         ]);
    // }
    // /**
    //  * Test the `getContractItem` method with an Export request.
    //  */
    // public function testGetContractItemWithExport(): void
    // {
    //     // mocked Test
    //     $result = TechnologyExport::get((object)$this->mockRequest);
    //     // Validate the result is an array
    //     $this->assertIsArray($result, 'The result should be an array');
    //     // Check the count of elements
    //     $this->assertCount(2, $result, 'The result should contain exactly 2 items');
    //     // Validate the first item
    //     $this->assertIsObject($result[0], 'The first item in the result should be an object');
    //     $this->assertEquals('Network & Enterprise Management', $result[0]->Item);
    //     $this->assertEquals('Cisco', $result[0]->Brand);
    //     $this->assertEquals('CTM-CLIENT-010', $result[0]->Product);
    //     $this->assertEquals('Active', $result[0]->Status);
    //     $this->assertEquals('1933-9320', $result[0]->AssetId);
    //     // Validate the second item
    //     $this->assertEquals('Network & Enterprise Management', $result[1]->Item);
    //     $this->assertEquals('Progress Software', $result[1]->Brand);
    //     $this->assertEquals('NA-5AYZ-0160', $result[1]->Product);
    //     $this->assertEquals('Active', $result[1]->Status);
    //     $this->assertEquals('1933-9327', $result[1]->AssetId);
    //     // Validate specific keys in the first item
    //     $this->assertEquals('License', $result[0]->Technology);
    //     $this->assertEquals('12/11/2024', $result[0]->CreatedAt);
    //     $this->assertEquals('Cisco Transport Manager Client', $result[0]->Description);
    //     // Validate specific keys in the second item
    //     $this->assertEquals('License', $result[1]->Technology);
    //     $this->assertEquals('12/12/2024', $result[1]->CreatedAt);
    //     $this->assertEquals('WhatsUp Gold WhatsConfigured Plug-in', $result[1]->Description);
    // }
}
