<?php

namespace Tests\Feature;

use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class AccountRestoreTest extends TestCase
{
    /**
     *
     * @var string
     */
    protected $baseUrl;

    /**
     *
     * @var string
     */
    protected $apiPrifix = '/api/v1';

    /**
     *
     * @var string
     */
    protected $endPoint = '/account/account-restore';

    /**
     * @var string
     */
    protected $header;

    /**
     * @var array
     */
    protected $formData;
    /**
     * authorized token
     *
     * @var token
     */
    protected $token = ''; //REPLACE_WITH_TOKEN

    /**
     * set baseUrl
     */
    public function __construct()
    {
        $this->baseUrl = $this->apiPrifix . $this->endPoint;
        $this->header = [
            'Authorization' => 'Bearer ' . $this->token,
            'accept' => 'application/json'
        ];
        parent::__construct();
    }

    /**
     * @return void
     */
    public function testAccountWithoutToken()
    {
        if (empty($this->token)) {
            $response = $this->get($this->baseUrl, $this->header);
            $response->assertStatus(Response::HTTP_UNAUTHORIZED);
        }
        $response->assertStatus(true);
    }
    /**
     * This used to check if status equal false
     * @expected status validation
     * @return void
     */
    public function testforInvalidStatusKeyArgument()
    {
        $this->formData = [ "status" => false, "requestFor" =>  "restore" ];
        $response = $this->put($this->baseUrl, $this->formData, $this->header);
        $response->assertStatus(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /**
     * This used to check invalid requestFor Key.
     * @expected validation error 422
     * @return
     */
    public function testforInvalidRequestForKeyArgument()
    {
        $this->formData = [ "status" => false, "requestFor" =>  "manish" ];
        $response = $this->put($this->baseUrl, $this->formData, $this->header);
        $response->assertStatus(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /**
     * This used to check invalid requestFor Key.
     * @expected validation error 422
     * @return
     */
    public function testValidCaseArgument()
    {
        $this->formData = [ "status" => true, "requestFor" =>  "restore" ];
        $response = $this->put($this->baseUrl, $this->formData, $this->header);
        $response->assertStatus(Response::HTTP_OK);
    }
}
