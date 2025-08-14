<?php

namespace Tests\Unit\Connector;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Database\Seeders\DatabaseSeeder;
use App\Services\Traits\v8\SystemUserTrait as TestSystemUserTrait;
use App\Services\v8\SubscriptionConnectors;
use App\Services\v8\ConnectorReport;
use stdClass;
use Mockery;

class SchedularUserTest extends TestCase
{
    use RefreshDatabase, TestSystemUserTrait;

    private SubscriptionConnectors $subscriptionConnector;
    protected $user;
    protected $seed = DatabaseSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = getUserAndAdminUser()['user'];
        $this->actingAs($this->user);
        
        $mockConnectorReport = Mockery::mock(ConnectorReport::class)
            ->shouldAllowMockingProtectedMethods()
            ->makePartial();

        $mockConnectorReport->shouldReceive('getAuthenticatedUser')->andReturn($this->user);
        $mockConnectorReport->shouldReceive('getClientId')->andReturn($this->user->ClientId ?? 1);

        $this->app->instance(ConnectorReport::class, $mockConnectorReport);

        $this->subscriptionConnector = new SubscriptionConnectors();
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function testSchedulerDataWithSchedulerUserId(): void
    {
        // Arrange: Prepare mock connector data
        $mockConnector = $this->createMockConnector();

        // Arrange: Mock SubscriptionConnectors with productDetails expectations
        $this->app->instance(
            SubscriptionConnectors::class,
            Mockery::mock(SubscriptionConnectors::class, function ($mock) {
                $mock->makePartial();
                $this->mockProductDetails($mock, 'RegularSchedule', ['type' => 'regular']);
                $this->mockProductDetails($mock, 'OnDemandSchedule', ['type' => 'on-demand']);
            })
        );

        // Act: Call schedulerData with mocked instance
        $subscriptionConnector = app(SubscriptionConnectors::class);
        $schedulerUserId = $this->getSchedularUser('UserId');
        $result = $subscriptionConnector->schedulerData($mockConnector);

        // Assert: Verify SchedulerUserId matches
        $this->assertEquals($schedulerUserId, $result->SchedulerUserId);
    }

    private function createMockConnector(): stdClass
    {
        $connector = new stdClass();
        $connector->ScheduleName = 'RegularSchedule';
        $connector->SchedulerGroup = 'GroupA';
        $connector->OnDemandScheduleName = 'OnDemandSchedule';
        return $connector;
    }

    private function mockProductDetails($mock, string $scheduleName, array $returnValue): void
    {
        $mock->shouldReceive('productDetails')
            ->once()
            ->with(Mockery::on(fn($data) => $data->Name === $scheduleName))
            ->andReturn($returnValue);
    }
}
