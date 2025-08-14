<?php

namespace Tests\Unit\Technology;

use App\Models\Clients\Client;
use App\Models\Technology\ItemTech;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\User\User;
use Illuminate\Http\Request;
use App\Services\Traits\v8\CreateAssetTraits\CreateAssetTrait;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;

class GenerateAssetIdTest extends TestCase {

    use RefreshDatabase, CreateAssetTrait;

    protected $user;
    protected $userId;
    protected $clientId;
    protected $seed = DatabaseSeeder::class;

    protected function setUp(): void {
        parent::setUp();

        $this->user = User::where('UserId', '<>', 1)->with('userClientLink')->first();

        // Simulate authentication
        $this->actingAs($this->user);

        $this->userId = $this->user->UserId;
        $this->clientId = $this->user->userClientLink->ClientId;
    }

    /**
     * Test: Asset ID should be required when manual setting is enabled and AssetId is missing
     */
    public function testIfManuallyEnteredAndAssetIdIsMissing() {

        $request = new Request([
            'ClientId' => $this->clientId,
            'UserId' => $this->userId,
        ]);

        // Mock the client to have manual entry enabled
        $this->updateAssetIdConfig(0);

        $response = $this->getAssetId($request, $this->user, $this->clientId, 0);

        $this->assertIsArray($response);
        $this->assertArrayHasKey('error', $response);
        $this->assertEquals(
            __('message.required_field_validation', ['name' => 'Asset ID']),
            $response['error']
        );
    }

    /**
     * Test: Asset ID should be accepted when manual setting is enabled and AssetId is present
     */
    public function testIfManuallyEnteredAndAssetIdIsProvided() {
        $assetId = now()->timestamp;
        $request = new Request([
            'ClientId' => $this->clientId,
            'UserId' => $this->userId,
            'AssetId' => $assetId,
        ]);

        // Mock the client to have manual entry enabled
        $this->updateAssetIdConfig(0);

        $response = $this->getAssetId($request, $this->user, $this->clientId, 0);

        $this->assertSame($assetId, $response);
    }

    public function updateAssetIdConfig($value) {
        Client::where('ClientId', $this->clientId)
            ->update([
                'AssetIdConfig' => $value
            ]);
    }
}
