<?php

namespace Tests\Feature;

use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class PreviousSubscriptionTest extends TestCase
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
    protected $endPoint = '/account/previous-subscription';

    /**
     * authorized token
     *
     * @var string
     */
    protected $token = ''; //REPLACE_WITH_TOKEN

    /**
     * @var array
     */
    protected $header;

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
     * test case to get response
     */
    public function testAccountPreviousSubscription()
    {
        $response = $this->get($this->baseUrl, $this->header);
        $response->assert(Response::HTTP_OK);
    }
}
