<?php

namespace Tests\Feature;

use App\Models\Partner\Partner;
use App\Models\User\User;
use App\Models\User\UserClientLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class PartnerTest extends TestCase
{
    /**
     * Create partner test.
     *
     * @return void
     */
    public function testCreatePartnerForTeamMembers()
    {
        $response = $this->post('/api/v1/login', ['Email' => 'heyyo@yopmail.com', 'Password' => '11111111a@A']);
        $loginSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        $response = $this->get('/api/v1/get-authenticated-user', ['Authorization' => 'bearer '.$loginSuccess['data']['access_token']]);
        $authSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        $companyId = 4215;
        $clientRoleId = 3;
        //Delete Partner with same company id and client role id
        Partner::where(['CompanyId' => $companyId, 'RoleId' => $clientRoleId])->delete();

        //create partner
        $response = $this->post('/api/v1/partner/save-update', [
                "ClientRoleId" => $clientRoleId,
                "CompanyName" => "",
                "CompanyId" => $companyId,
                "BusinessUrl" => [
                    6526
                ],
                "Country" => "India",
                "BusinessUrls" => [],
                "AddressAction" => "Add",
                "Action" => "Add",
                "RemovePartnerCompanyAddressId" => [],
                "Addresses" => [],
                "Contacts" => [],
                "RemovePartnerContactId" => [],
                "RemoveDomainId" => []
        ]);

        $partnerId = $response['data']['Partner']['PartnerId'];

        //checking whether same partner is created for my team member or not?
        $response = $this->post('/api/v1/login', ['Email' => 'nahufgy@yopmail.com', 'Password' => '11111111a@A']);
        $loginSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        $response = $this->get('/api/v1/get-authenticated-user', ['Authorization' => 'bearer '.$loginSuccess['data']['access_token']]);
        $authSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        $response = $this->post('/api/v1/partner/get-partner-list', [
                "page" => 1,
                "Status" => [
                    "Active",
                    "Inactive"
                ],
                "SearchInput" => "",
                "Role" => [
                    "Manufacturer",
                    "Supplier",
                    "Support Partner"
                ],
                "LocationId" => [
                ],
                "PerPage" => 10,
                "IncompleteAddress" => false,
                "Nocontact" => false,
                "Missingphone" => false,
                "Sort" => [
                    "BusinessName" => "",
                    "Type" => "",
                    "Technology" => "",
                    "AddedOn" => "",
                    "Status" => ""
                ]
        ]);
        $partnerIds = array_column($response['data']['data'], 'PartnerId');
        $this->assertTrue(in_array($partnerId, $partnerIds));

        //checking whether same partner is created for my team member or not?
        $response = $this->post('/api/v1/login', ['Email' => 'harsimranjit@yopmail.com', 'Password' => '11111111a@A']);
        $loginSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        $response = $this->get('/api/v1/get-authenticated-user', ['Authorization' => 'bearer '.$loginSuccess['data']['access_token']]);
        $authSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        $response = $this->post('/api/v1/partner/get-partner-list', [
            "page" => 1,
            "Status" => [
                "Active",
                "Inactive"
            ],
            "SearchInput" => "",
            "Role" => [
                "Manufacturer",
                "Supplier",
                "Support Partner"
            ],
            "LocationId" => [
            ],
            "PerPage" => 10,
            "IncompleteAddress" => false,
            "Nocontact" => false,
            "Missingphone" => false,
            "Sort" => [
                "BusinessName" => "",
                "Type" => "",
                "Technology" => "",
                "AddedOn" => "",
                "Status" => ""
            ]
        ]);
        $partnerIds = array_column($response['data']['data'], 'PartnerId');
        $this->assertTrue(in_array($partnerId, $partnerIds));
    }

    /**
     * Update partner status test.
     *
     * @return void
     */
    public function testUpdatePartnerStatusToInactiveForTeamMembers()
    {
        $response = $this->post('/api/v1/login', ['Email' => 'heyyo@yopmail.com', 'Password' => '11111111a@A']);
        $loginSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        $response = $this->get('/api/v1/get-authenticated-user', ['Authorization' => 'bearer '.$loginSuccess['data']['access_token']]);
        $authSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        $companyId = 4215;
        $clientRoleId = 3;
        //Get last created partner id
        $partnerId = Partner::where(['CompanyId' => $companyId, 'RoleId' => $clientRoleId])->first()->PartnerId;
        $response = $this->post('/api/v1/partner/delete-activate-deactivate', [
            "PartnerId"=> $partnerId,
            "Type" => "Inactive"
        ]);

        //checking whether partner status is updated for my team member also or not
        $response = $this->post('/api/v1/login', ['Email' => 'nahufgy@yopmail.com', 'Password' => '11111111a@A']);
        $loginSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        $response = $this->get('/api/v1/get-authenticated-user', ['Authorization' => 'bearer '.$loginSuccess['data']['access_token']]);
        $authSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        $response = $this->post('/api/v1/partner/get-partner-list', [
                "page" => 1,
                "Status" => [
                    "Inactive"
                ],
                "SearchInput" => "",
                "Role" => [
                    "Manufacturer",
                    "Supplier",
                    "Support Partner"
                ],
                "LocationId" => [
                ],
                "PerPage" => 10,
                "IncompleteAddress" => false,
                "Nocontact" => false,
                "Missingphone" => false,
                "Sort" => [
                    "BusinessName" => "",
                    "Type" => "",
                    "Technology" => "",
                    "AddedOn" => "",
                    "Status" => ""
                ]
        ]);
        $partnerIds = array_column($response['data']['data'], 'PartnerId');
        $this->assertTrue(in_array($partnerId, $partnerIds));

        //checking whether partner status is updated for my team member also or not
        $response = $this->post('/api/v1/login', ['Email' => 'harsimranjit@yopmail.com', 'Password' => '11111111a@A']);
        $loginSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        $response = $this->get('/api/v1/get-authenticated-user', ['Authorization' => 'bearer '.$loginSuccess['data']['access_token']]);
        $authSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        $response = $this->post('/api/v1/partner/get-partner-list', [
            "page" => 1,
            "Status" => [
                "Inactive"
            ],
            "SearchInput" => "",
            "Role" => [
                "Manufacturer",
                "Supplier",
                "Support Partner"
            ],
            "LocationId" => [
            ],
            "PerPage" => 10,
            "IncompleteAddress" => false,
            "Nocontact" => false,
            "Missingphone" => false,
            "Sort" => [
                "BusinessName" => "",
                "Type" => "",
                "Technology" => "",
                "AddedOn" => "",
                "Status" => ""
            ]
        ]);
        $partnerIds = array_column($response['data']['data'], 'PartnerId');
        $this->assertTrue(in_array($partnerId, $partnerIds));
    }

    /**
     * Update partner status test.
     *
     * @return void
     */
    public function testUpdatePartnerStatusToActiveForTeamMembers()
    {
        $response = $this->post('/api/v1/login', ['Email' => 'heyyo@yopmail.com', 'Password' => '11111111a@A']);
        $loginSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        $response = $this->get('/api/v1/get-authenticated-user', ['Authorization' => 'bearer '.$loginSuccess['data']['access_token']]);
        $authSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        $companyId = 4215;
        $clientRoleId = 3;
        //Get last created partner id
        $partnerId = Partner::where(['CompanyId' => $companyId, 'RoleId' => $clientRoleId])->first()->PartnerId;
        $response = $this->post('/api/v1/partner/delete-activate-deactivate', [
            "PartnerId"=> $partnerId,
            "Type" => "Active"
        ]);

        //checking whether partner status is updated for my team member also or not
        $response = $this->post('/api/v1/login', ['Email' => 'nahufgy@yopmail.com', 'Password' => '11111111a@A']);
        $loginSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        $response = $this->get('/api/v1/get-authenticated-user', ['Authorization' => 'bearer '.$loginSuccess['data']['access_token']]);
        $authSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        $response = $this->post('/api/v1/partner/get-partner-list', [
                "page" => 1,
                "Status" => [
                    "Active"
                ],
                "SearchInput" => "",
                "Role" => [
                    "Manufacturer",
                    "Supplier",
                    "Support Partner"
                ],
                "LocationId" => [
                ],
                "PerPage" => 10,
                "IncompleteAddress" => false,
                "Nocontact" => false,
                "Missingphone" => false,
                "Sort" => [
                    "BusinessName" => "",
                    "Type" => "",
                    "Technology" => "",
                    "AddedOn" => "",
                    "Status" => ""
                ]
        ]);
        $partnerIds = array_column($response['data']['data'], 'PartnerId');
        $this->assertTrue(in_array($partnerId, $partnerIds));

        //checking whether partner status is updated for my team member also or not
        $response = $this->post('/api/v1/login', ['Email' => 'harsimranjit@yopmail.com', 'Password' => '11111111a@A']);
        $loginSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        $response = $this->get('/api/v1/get-authenticated-user', ['Authorization' => 'bearer '.$loginSuccess['data']['access_token']]);
        $authSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        $response = $this->post('/api/v1/partner/get-partner-list', [
            "page" => 1,
            "Status" => [
                "Active"
            ],
            "SearchInput" => "",
            "Role" => [
                "Manufacturer",
                "Supplier",
                "Support Partner"
            ],
            "LocationId" => [
            ],
            "PerPage" => 10,
            "IncompleteAddress" => false,
            "Nocontact" => false,
            "Missingphone" => false,
            "Sort" => [
                "BusinessName" => "",
                "Type" => "",
                "Technology" => "",
                "AddedOn" => "",
                "Status" => ""
            ]
        ]);
        $partnerIds = array_column($response['data']['data'], 'PartnerId');
        $this->assertTrue(in_array($partnerId, $partnerIds));
    }

    /**
     * Delete partner test.
     *
     * @return void
     */
    public function testDeletePartnerForTeamMembers()
    {
        $response = $this->post('/api/v1/login', ['Email' => 'heyyo@yopmail.com', 'Password' => '11111111a@A']);
        $loginSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        $response = $this->get('/api/v1/get-authenticated-user', ['Authorization' => 'bearer '.$loginSuccess['data']['access_token']]);
        $authSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        $companyId = 4215;
        $clientRoleId = 3;
        $partnerId = Partner::where(['CompanyId' => $companyId, 'RoleId' => $clientRoleId])->first()->PartnerId;
        $response = $this->post('/api/v1/partner/delete-activate-deactivate', [
            "PartnerId"=> $partnerId,
            "Type" => "Deleted"
        ]);

        //checking whether partner status is deleted for my team member also or not
        $response = $this->post('/api/v1/login', ['Email' => 'nahufgy@yopmail.com', 'Password' => '11111111a@A']);
        $loginSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        $response = $this->get('/api/v1/get-authenticated-user', ['Authorization' => 'bearer '.$loginSuccess['data']['access_token']]);
        $authSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        $response = $this->post('/api/v1/partner/get-partner-list', [
                "page" => 1,
                "Status" => [
                    "Active",
                    "Inactive"
                ],
                "SearchInput" => "",
                "Role" => [
                    "Manufacturer",
                    "Supplier",
                    "Support Partner"
                ],
                "LocationId" => [
                ],
                "PerPage" => 10,
                "IncompleteAddress" => false,
                "Nocontact" => false,
                "Missingphone" => false,
                "Sort" => [
                    "BusinessName" => "",
                    "Type" => "",
                    "Technology" => "",
                    "AddedOn" => "",
                    "Status" => ""
                ]
        ]);
        $partnerIds = array_column($response['data']['data'], 'PartnerId');
        $this->assertTrue(!in_array($partnerId, $partnerIds));

         //checking whether partner status is deleted for my team member also or not
        $response = $this->post('/api/v1/login', ['Email' => 'harsimranjit@yopmail.com', 'Password' => '11111111a@A']);
        $loginSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        $response = $this->get('/api/v1/get-authenticated-user', ['Authorization' => 'bearer '.$loginSuccess['data']['access_token']]);
        $authSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        $response = $this->post('/api/v1/partner/get-partner-list', [
            "page" => 1,
            "Status" => [
                "Active",
                "Inactive"
            ],
            "SearchInput" => "",
            "Role" => [
                "Manufacturer",
                "Supplier",
                "Support Partner"
            ],
            "LocationId" => [
            ],
            "PerPage" => 10,
            "IncompleteAddress" => false,
            "Nocontact" => false,
            "Missingphone" => false,
            "Sort" => [
                "BusinessName" => "",
                "Type" => "",
                "Technology" => "",
                "AddedOn" => "",
                "Status" => ""
            ]
        ]);
        $partnerIds = array_column($response['data']['data'], 'PartnerId');
        $this->assertTrue(!in_array($partnerId, $partnerIds));
    }
}