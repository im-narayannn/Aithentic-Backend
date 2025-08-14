<?php

namespace Tests\Feature;

use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class AccountSuspendTest extends TestCase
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
    protected $endPoint = '/account/account-suspend';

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
     * @var string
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
     * @return
     */
    public function testforInvalidStatusKeyArgument()
    {
        $this->formData = [ "status" => false, "startDate" =>  "2021-12-09", "endDate" =>  "2021-12-10",
            "description" =>  "Dont like the platform","requestFor" =>  "suspend"
        ];
        $response = $this->post($this->baseUrl, $this->formData, $this->header);
        $response->assertStatus(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /**
     * @return
     */
    public function testforInvalidRequestForKeyArgument()
    {
        $this->formData = [ "status" => true, "startDate" =>  "2021-12-09", "endDate" =>  "2021-12-10",
            "description" =>  "Dont like the platform","requestFor" =>  "manish"
        ];
        $response = $this->post($this->baseUrl, $this->formData, $this->header);
        $response->assertStatus(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /**
     * Suspend  valid request.
     * @return
     */
    public function testValidArgument()
    {
        $this->formData = [ "status" => true, "startDate" =>  "2021-12-09", "endDate" =>  "2021-12-10",
            "description" =>  "Dont like the platform","requestFor" =>  "suspend"
        ];
        $response = $this->post($this->baseUrl, $this->formData, $this->header);
        $response->assertStatus(Response::HTTP_OK);
    }
}
