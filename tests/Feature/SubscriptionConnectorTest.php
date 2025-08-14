<?php

namespace Tests\Feature;

use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class SubscriptionConnectorTest extends TestCase
{
    /**
     * @var string
     */
    protected $baseUrl;

    /**
     * @var string
     */
    protected $apiPrefix = '/api/v1';

    /**
     * @var string
     */
    protected $endPoint = '/connector-alerts';

    /**
     * Authorized token
     *
     * @var string
     */
    protected $token = 'A7c!fG3h@R8xT9u#E2jK6l%N1mP4bW5q';

    /**
     * @var array
     */
    protected $header;

    /**
     * Constructor to set baseUrl and header
     */
    public function __construct()
    {
        $this->baseUrl = $this->apiPrefix . $this->endPoint;
        $this->header = [
            'Secret-Key' => $this->token,
            'Accept' => 'application/json'
        ];
        parent::__construct();
    }

    /**
     * Test account with wrong token
     *
     * @return void
     */
    public function testAccountWithWrongToken()
    {
        // Use an incorrect token
        $wrongToken = 'WrongTokenValue';
        $this->header['Secret-Key'] = $wrongToken;

        // Test case where token is not provided
        $response = $this->postJson($this->baseUrl, [], $this->header);
        $response->assertStatus(Response::HTTP_UNAUTHORIZED);
    }

    /**
     * Test account without token
     *
     * @return void
     */
    public function testAccountWithoutToken()
    {
        // Test case where token is not provided
        $response = $this->postJson($this->baseUrl);
        $response->assertStatus(Response::HTTP_UNAUTHORIZED);
    }

    /**
     * Test account with correct token
     *
     * @return void
     */
    public function testAccountWithToken()
    {
        // Use a correct token
        $this->header['Secret-Key'] = $this->token;

        // Test case where token is provided
        $response = $this->postJson($this->baseUrl, [], $this->header);
        $response->assertStatus(Response::HTTP_INTERNAL_SERVER_ERROR);
    }

    /**
     * Test account with wrong data
     *
     * @return void
     */
    public function testAccountWithWrongData()
    {
        // Use a correct token
        $this->header['Secret-Key'] = $this->token;
        $payload = [
            "data" => [
                [
                    "ClientId" => "",
                    "BrandProductId" => "7152118",
                    "ItemTechId" => "ABC123"
                ],
                [
                    "ClientId" => "ppp",
                    "BrandProductId" => "klo",
                    "ItemTechId" => "XYZ789"
                ],
                [
                    "ClientId" => "105",
                    "BrandProductId" => "44556",
                    "ItemTechId" => "LMN456"
                ]
            ]
        ];
        // Test case where token is provided
        $response = $this->postJson($this->baseUrl, $payload, $this->header);
            $responseArray = $response->json();
            $response->assertStatus(Response::HTTP_UNPROCESSABLE_ENTITY);
            $this->assertEquals("Data is invalid", $responseArray['message']);
    }
     /**
     * Test account with correct data
     *
     * @return void
     */
    public function testAccountWithCorrectData()
    {
        // Use a correct token
        $this->header['Secret-Key'] = $this->token;
        $payload = [
            "data" => [
                [
                    "ClientId" => "114",
                    "BrandProductId" => "7152117",
                    "ItemTechId" => "ABC123"
                ],
                [
                    "ClientId" => "112",
                    "BrandProductId" => "7152117",
                    "ItemTechId" => "XYZ789"
                ]
            ]
        ];
        // Test case where token is provided
        $response = $this->postJson($this->baseUrl, $payload, $this->header);
        $response->assertStatus(Response::HTTP_OK);
    }
}
