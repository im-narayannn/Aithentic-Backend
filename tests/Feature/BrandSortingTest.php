<?php

namespace Tests\Feature;

use App\Models\Brand;
use GuzzleHttp\Client;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BrandSortingTest extends TestCase
{
    /**
     * A basic feature test example.
     *
     * @return void
     */

    public function getAccessToken()
    {
        // Make an HTTP request using Guzzle to the external API
        $client = new Client();
        $response = $client->post('https://access.aithentic.com/auth/realms/' . config('services.keycloak.realm_id') . '/protocol/openid-connect/token', [
            'form_params' => [
                'client_id' => config('keycloak.allowed_resources'),
                'grant_type' => 'password',
                'username' => 'sahil.saini@noyp.fr.nf',
                'password' => 'Test@123'
            ]
        ]);
        // Decode the JSON response
        $loginSuccess = json_decode($response->getBody()->getContents(), true);

        // Assert the response status
        $this->assertEquals(200, $response->getStatusCode());

         // Ensure the response contains the necessary data (e.g., token)
        $this->assertArrayHasKey('access_token', $loginSuccess);
        $token = $loginSuccess['access_token'];
        $response = $this->get('/api/v1/get-authenticated-user', ['Authorization' => 'Bearer '.$token]);
        $response->assertStatus(200);
        // return the token for subsequent requests
        return $token;
    }

    public function testAllBrandsData()
    {
        $token = self::getAccessToken();

        $response = $this->get('/api/v1/brands?SearchInput=&BrandId=&TechTypesId=&TechGroupId=&OCS=false', ['Authorization' => 'Bearer '.$token]);
        $jsonData = $response->decodeResponseJson();
        $this->assertTrue(count($jsonData['data']) > 0);
        $response->assertStatus(200);
    }

    public function searchBrandsData($searchInput)
    {
        $token = self::getAccessToken();
        $brandCountInDb = DB::table('Brand')->join('BrandProductMaster as bpm', 'bpm.BrandId', '=', 'Brand.BrandId')
                            ->where('BrandName', 'like', "%{$searchInput}%")->where('BrandStatus', ACTIVE)
                            ->distinct('Brand.BrandId')->count();
        $response = $this->get('/api/v1/brands?SearchInput=' . $searchInput . '&BrandId=&TechTypesId=&TechGroupId=&OCS=false', ['Authorization' => 'Bearer '.$token]);
        $jsonData = $response->decodeResponseJson();
        $this->assertTrue(count($jsonData['data']) == $brandCountInDb);
        $response->assertStatus(200);
    }

    public function testMicrosoftBrand() {
        self::searchBrandsData('Microsoft');
    }

    public function testMicrosoftCorporationBrand() {
        self::searchBrandsData('Microsoft Corporation');
    }

    public function testAppleBrand() {
        self::searchBrandsData('Apple');
    }

    public function testLenovoBrand() {
        self::searchBrandsData('Lenovo');
    }

    public function testPanasonicBrand() {
        self::searchBrandsData('Panasonic');
    }

    public function testSamsungBrand() {
        self::searchBrandsData('Samsung');
    }
}
