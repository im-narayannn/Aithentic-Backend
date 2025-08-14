<?php

namespace Tests\Unit\Connector;

use Tests\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Database\Seeders\DatabaseSeeder;
use App\Services\Traits\v8\ConnectorReportTrait;
use Mockery;

class CheckEncryptionTest extends TestCase
{
    use RefreshDatabase, ConnectorReportTrait;

    protected $seed = DatabaseSeeder::class;
    protected $user;
    protected $clientId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sipConnection = 'sqlite';
        $this->user = getUserAndAdminUser()['user'];
        $this->clientId = $this->user->userClientLink->ClientId;
        $this->actingAs($this->user);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    private function createConnectorTestData($encryptionStatusValue, $clientId)
    {
        // Insert test data for SipIntegrationClient table
        $integrationClientId = DB::table('SipIntegrationClient')->insertGetId([
            'ClientId' => $clientId,
            'BrandProductId' => 201,
            'ProductTenantName' => 'Test Tenant 1',
            'ProductTenantId' => 'tenant-001',
            'Status' => 'Active',
            'StatusUpdatedOn' => Carbon::now(),
            'ScheduleName' => 'Daily',
            'OnDemandSchedule' => 'Hourly',
            'CreatedBy' => 'Seeder',
            'CreatedAt' => Carbon::now(),
            'ModifiedBy' => 'Seeder',
            'ModifiedAt' => Carbon::now(),
            'OrganisationName' => 'Test Org 1'
        ]);

        DB::table('SipConnectorSettings')->insert([
            'sipIntegrationClientId' => $integrationClientId,
            'settingKey' => 'encryptionStatus',
            'settingValue' => $encryptionStatusValue,
            'createdAt' => Carbon::now(),
            'createdBy' => 'Seeder',
            'updatedAt' => Carbon::now(),
            'updatedBy' => 'Seeder'
        ]);
    }

    public function testEncryptionStatusEnabled(){
        $this->createConnectorTestData('true', $this->clientId);
        $result = $this->isConnectorDataEncryptionEnabled($this->clientId, 201);
        $this->assertTrue($result);
    }

    public function testEncryptionStatusDisable(){
        $this->createConnectorTestData('false', $this->clientId);
        $result = $this->isConnectorDataEncryptionEnabled($this->clientId, 201);
        $this->assertFalse($result);
    }
}
