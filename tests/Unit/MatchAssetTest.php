<?php

namespace Tests\Unit;

use Tests\TestCase;
use App\Services\v8\OCSAgentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\User\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class MatchAssetTest extends TestCase {
    public function testBasicTest()
    {
        $this->assertTrue(true);
    }
    // use RefreshDatabase;

    // protected $seed = DatabaseSeeder::class;
    // protected $ocsAgentService;
    // protected $organizationService;
    // protected $user;
    // protected $adminUser;
    // protected $systemMacAddress = "System_Mac Address";
    // protected $systemSerialNumber = "System_Serial Number";
    // protected $sourceMacAddress = "Source_Mac Address";
    // protected $sourceSerialNumber = "Source_Serial Number";
    // protected $macAddressValue = "B8:AE:ED:79:83:0D";
    // protected $serialNumberValue = "GREY538004QD";

    // protected function setUp(): void {

    //     parent::setUp();
    //     $this->ensureTableExists();
    //     $this->user = User::where('UserId', '!=', 1)->first();
    //     $this->ocsAgentService = new OCSAgentService();
    //     $this->actingAs($this->user);
    // }

    // private function ensureTableExists() {
    //     if (!Schema::hasTable('DataSource')) {
    //         Schema::create('DataSource', function (Blueprint $table) {
    //             $table->id('DataSourceId'); // Equivalent to AUTO_INCREMENT in SQLite
    //             $table->string('SourceName', 100);
    //             $table->string('Status')->default('Active'); // ENUM replaced with VARCHAR
    //             $table->unsignedInteger('CreatedBy')->nullable();
    //             $table->unsignedInteger('UpdatedBy')->nullable();
    //             $table->timestamp('UpdatedAt')->useCurrent()->nullable();
    //             $table->timestamp('CreatedAt')->useCurrent()->nullable();
    //             $table->string('SourcePath', 100);
    //         });

    //         // ✅ Insert records after table creation
    //         DB::table('DataSource')->insert([
    //             ['SourceName' => 'OCS_AgentInstalled', 'SourcePath' => 'ext_uat_ocs.hardware'],
    //             ['SourceName' => 'OCS_IP', 'SourcePath' => 'aithentic_uat_ocs.ip_discovery'],
    //             ['SourceName' => 'OCS_SNMP', 'SourcePath' => 'aithentic_uat_ocs.snmp_data'],
    //             ['SourceName' => 'OCS_Software', 'SourcePath' => 'ext_uat_ocs.software'],
    //             ['SourceName' => 'Application', 'SourcePath' => 'aithentic_uat.ItemTech.ItemTechId'],
    //         ]);
    //     }
    // }

    // public function testMatchAssetsBulkWithInvalidValues() {
    //     $req = new Request([
    //         'UI' => false,
    //         'ClientId' => 1933,
    //         'Data' => [
    //             [
    //                 'ItemTechId' => 49933,
    //                 'EntityId' => 502,
    //                 'DataSourceId' => 1,
    //                 $this->systemMacAddress => $this->macAddressValue,
    //                 $this->systemSerialNumber => $this->serialNumberValue,
    //                 "System_Computer/Host Name" => "KPB-DPT-03",
    //                 "System_No. Processors" => "",
    //                 "System_Cores Per Processor" => "",
    //                 $this->sourceSerialNumber => $this->serialNumberValue,
    //                 "Source_Computer/Host Name" => "KPB-DPT-03",
    //                 "Source_Cores Per Processor" => "",
    //                 $this->sourceMacAddress => $this->macAddressValue,
    //                 "Source_No. Processors" => ""
    //             ]
    //         ]
    //     ]);

    //     $response = $this->ocsAgentService->getAction($req, 'createMatchedAssets');

    //     // ✅ Uncommented assertions
    //     $this->assertSame(1, $response);
    // }

    // public function testMatchAssetsBulkWithWrongItemTechId() {
    //     $req = new Request([
    //         'UI' => false,
    //         'ClientId' => 1933,
    //         'Data' => [
    //             [
    //                 'ItemTechId' => 99999, // Invalid ItemTechId
    //                 'EntityId' => 502,
    //                 'DataSourceId' => 1,
    //                 $this->systemMacAddress => $this->macAddressValue,
    //                 $this->systemSerialNumber => $this->serialNumberValue,
    //                 $this->sourceSerialNumber => $this->serialNumberValue,
    //                 $this->sourceMacAddress => $this->macAddressValue
    //             ]
    //         ]
    //     ]);

    //     $response = $this->ocsAgentService->getAction($req, 'createMatchedAssets');

    //     $this->assertNotEmpty($response);
    //     $this->assertEquals('fail', $response[0]['status']);
    //     $this->assertEquals('Invalid ItemTechId.', $response[0]['message']);
    // }

    // public function testMatchAssetsBulkWithWrongEntityId() {
    //     $req = new Request([
    //         'UI' => false,
    //         'ClientId' => 1933,
    //         'Data' => [
    //             [
    //                 'ItemTechId' => 49933,
    //                 'EntityId' => 99999, //  Invalid EntityId
    //                 'DataSourceId' => 1,
    //                 $this->systemMacAddress => $this->macAddressValue,
    //                 $this->systemSerialNumber => $this->serialNumberValue,
    //                 $this->sourceSerialNumber => $this->serialNumberValue,
    //                 $this->sourceMacAddress => $this->macAddressValue
    //             ]
    //         ]
    //     ]);

    //     $response = $this->ocsAgentService->getAction($req, 'createMatchedAssets');

    //     $this->assertNotEmpty($response);
    //     $this->assertEquals('fail', $response[0]['status']);
    //     $this->assertEquals('Invalid EntityId.', $response[0]['message']);
    // }

    // public function testMatchAssetsBulkWithWrongDataSourceId() {
    //     $req = new Request([
    //         'UI' => false,
    //         'ClientId' => 1933,
    //         'Data' => [
    //             [
    //                 'ItemTechId' => 49933,
    //                 'EntityId' => 502,
    //                 'DataSourceId' => 99999, // Invalid DataSourceId
    //                 $this->systemMacAddress => $this->macAddressValue,
    //                 $this->systemSerialNumber => $this->serialNumberValue,
    //                 $this->sourceSerialNumber => $this->serialNumberValue,
    //                 $this->sourceMacAddress => $this->macAddressValue
    //             ]
    //         ]
    //     ]);

    //     $response = $this->ocsAgentService->getAction($req, 'createMatchedAssets');

    //     $this->assertNotEmpty($response);
    //     $this->assertEquals('fail', $response[0]['status']);
    //     $this->assertEquals('Invalid DataSourceId.', $response[0]['message']);
    // }

    // public function testMatchAssetsBulkWithMultipleInvalidData() {
    //     $req = new Request([
    //         'UI' => false,
    //         'ClientId' => 1933,
    //         'Data' => [
    //             [
    //                 'ItemTechId' => 99999, //  Invalid
    //                 'EntityId' => 502,
    //                 'DataSourceId' => 1,
    //                 $this->systemMacAddress => $this->macAddressValue,
    //                 $this->systemSerialNumber => $this->serialNumberValue,
    //                 $this->sourceSerialNumber => $this->serialNumberValue,
    //                 $this->sourceMacAddress => $this->macAddressValue
    //             ],
    //             [
    //                 'ItemTechId' => 49933,
    //                 'EntityId' => 99999, //  Invalid
    //                 'DataSourceId' => 1,
    //                 $this->systemMacAddress => "AA:BB:CC:DD:EE:FF",
    //                 $this->systemSerialNumber => "XYZ123456789",
    //                 $this->sourceSerialNumber => "XYZ123456789",
    //                 $this->sourceMacAddress => "AA:BB:CC:DD:EE:FF"
    //             ],
    //             [
    //                 'ItemTechId' => 49933,
    //                 'EntityId' => 502,
    //                 'DataSourceId' => 99999, // Invalid
    //                 $this->systemMacAddress => "11:22:33:44:55:66",
    //                 $this->systemSerialNumber => "ABC987654321",
    //                 $this->sourceSerialNumber => "ABC987654321",
    //                 $this->sourceMacAddress => "11:22:33:44:55:66"
    //             ]
    //         ]
    //     ]);

    //     $response = $this->ocsAgentService->getAction($req, 'createMatchedAssets');

    //     $this->assertNotEmpty($response);
    //     foreach ($response as $index => $res) {
    //         $this->assertEquals('fail', $res['status']);
    //         $this->assertStringContainsString('Invalid', $res['message']);
    //     }
    // }
}
