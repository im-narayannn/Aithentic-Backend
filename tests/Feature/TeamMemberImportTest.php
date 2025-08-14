<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class TeamMemberImportTest extends TestCase
{
    /**
     * Test with missing employee id.
     *
     * @return void
     */
    public function testImportWithMissingEmployeeId()
    {
        $response = $this->post('/api/v1/login', ['Email' => 'heyyo@yopmail.com', 'Password' => '11111111a@A']);
        $loginSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        // get authenticated user
        $response = $this->get('/api/v1/get-authenticated-user', ['Authorization' => 'bearer '.$loginSuccess['data']['access_token']]);
        $authSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        // pass required data from auth user to team member import API
        $response = $this->postJson('/api/v1/team-member/validate-bulk', ['Members' => [
            [
                "FirstName" => "Thomas",
                "LastName" => "Shelby-01",
                "EmployeeId" => "",
                "CountryCode" => "+598",
                "MobileNo" => "9876162402",
                "BusinessEmail" => "aps15272@hello.com",
                "DepartmentName" => "CSE",
                "Position" => "Peaky F Blinders",
                "MemberLocation" => "India",
                "MemberRole" => "Admin",
                "CountryISO" => "UY"
            ]
        ]]);

        $response->assertStatus(200);
        $response->assertJsonPath('data.*.validationErrors', ['']);
    }

    /**
     * Test with wrong location and missing employee id
     * 
     * @return void
     */
    public function testImportWithWrongLocationAndMissingEmployeeId()
    {
        // start with login
        $response = $this->post('/api/v1/login', ['Email' => 'heyyo@yopmail.com', 'Password' => '11111111a@A']);
        $loginSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        // get authenticated user
        $response = $this->get('/api/v1/get-authenticated-user', ['Authorization' => 'bearer '.$loginSuccess['data']['access_token']]);
        $authSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        // pass required data from auth user to team member import API
        $response = $this->postJson('/api/v1/team-member/validate-bulk', ['Members' => [
            [
                "FirstName" => "Thomas",
                "LastName" => "Shelby-01",
                "EmployeeId" => "",
                "CountryCode" => "+598",
                "MobileNo" => "9876162402",
                "BusinessEmail" => "aps15272@hello.com",
                "DepartmentName" => "CSE",
                "Position" => "Peaky F Blinders",
                "MemberLocation" => "*Main Office",
                "MemberRole" => "Admin",
                "CountryISO" => "UY"
            ]
        ]]);

        $response->assertStatus(200);
        $response->assertJsonPath('data.*.validationErrors', ['Location is invalid']);
    }

    /**
     * Test with wrong location and wrong employee id
     * 
     * @return void
     */
    public function testImportWithWrongLocationAndWrongEmployeeId()
    {
        // start with login
        $response = $this->post('/api/v1/login', ['Email' => 'heyyo@yopmail.com', 'Password' => '11111111a@A']);
        $loginSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        // get authenticated user
        $response = $this->get('/api/v1/get-authenticated-user', ['Authorization' => 'bearer '.$loginSuccess['data']['access_token']]);
        $authSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        // pass required data from auth user to team member import API
        $response = $this->postJson('/api/v1/team-member/validate-bulk', ['Members' => [
            [
                "FirstName" => "Thomas",
                "LastName" => "Shelby-01",
                "EmployeeId" => "123",
                "CountryCode" => "+598",
                "MobileNo" => "9876162402",
                "BusinessEmail" => "aps15272@hello.com",
                "DepartmentName" => "CSE",
                "Position" => "Peaky F Blinders",
                "MemberLocation" => "*Main Office",
                "MemberRole" => "Admin",
                "CountryISO" => "UY"
            ]
        ]]);

        $response->assertStatus(200);
        $response->assertJsonPath('data.*.validationErrors', ['Employee ID already exists,Location is invalid']);
    }

    /**
     * Test with wrong role
     * 
     * @return void
     */
    public function testImportWithWrongRole()
    {
        // start with login
        $response = $this->post('/api/v1/login', ['Email' => 'heyyo@yopmail.com', 'Password' => '11111111a@A']);
        $loginSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        // get authenticated user
        $response = $this->get('/api/v1/get-authenticated-user', ['Authorization' => 'bearer '.$loginSuccess['data']['access_token']]);
        $authSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        // pass required data from auth user to team member import API
        $response = $this->postJson('/api/v1/team-member/validate-bulk', ['Members' => [
            [
                "FirstName" => "Thomas",
                "LastName" => "Shelby-01",
                "EmployeeId" => "1234",
                "CountryCode" => "+598",
                "MobileNo" => "9876162402",
                "BusinessEmail" => "heyyo@hello.com",
                "DepartmentName" => "CSE",
                "Position" => "Peaky F Blinders",
                "MemberLocation" => "India",
                "MemberRole" => "Subscriber",
                "CountryISO" => "UY"
            ]
        ]]);

        $response->assertStatus(200);
        $response->assertJsonPath('data.*.validationErrors', ['Member Role is invalid']);
    }

    /**
     * Test with wrong email id
     * 
     * @return void
     */
    public function testImportWithWrongBusinessEmail()
    {
        // start with login
        $response = $this->post('/api/v1/login', ['Email' => 'heyyo@yopmail.com', 'Password' => '11111111a@A']);
        $loginSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        // get authenticated user
        $response = $this->get('/api/v1/get-authenticated-user', ['Authorization' => 'bearer '.$loginSuccess['data']['access_token']]);
        $authSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        // pass required data from auth user to team member import API
        $response = $this->postJson('/api/v1/team-member/validate-bulk', ['Members' => [
            [
                "FirstName" => "Thomas",
                "LastName" => "Shelby-01",
                "EmployeeId" => "1234",
                "CountryCode" => "+598",
                "MobileNo" => "9876162402",
                "BusinessEmail" => "heyyoo@yopmail.com",
                "DepartmentName" => "CSE",
                "Position" => "Peaky F Blinders",
                "MemberLocation" => "India",
                "MemberRole" => "Admin",
                "CountryISO" => "UY"
            ]
        ]]);

        $response->assertStatus(200);
        $response->assertJsonPath('data.*.validationErrors', ['The Business Domain must end with one of the following: newd.com,hello.com,www.newdnomain.com,www.gmailkp.com,www.mailkp.com,www.mailkop.com,www.remail.cm,www.newmailwithbew.com,www.yopmail.comomo,www.www.com,www.wwww.com,www.forexnews.bg,www.ijjjjlliiioooo.com,bijlee.com,kpmg.com,thulla.pk,kpmg.pk,ajit.co,wwww.kpmg.co.']);
    }


    /**
     * Test with wrong email suffix
     * 
     * @return void
     */
    public function testImportWithWrongBusinessEmailSuffix()
    {
        // start with login
        $response = $this->post('/api/v1/login', ['Email' => 'heyyo@yopmail.com', 'Password' => '11111111a@A']);
        $loginSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        // get authenticated user
        $response = $this->get('/api/v1/get-authenticated-user', ['Authorization' => 'bearer '.$loginSuccess['data']['access_token']]);
        $authSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        // pass required data from auth user to team member import API
        $response = $this->postJson('/api/v1/team-member/validate-bulk', ['Members' => [
            [
                "FirstName" => "Thomas",
                "LastName" => "Shelby-01",
                "EmployeeId" => "1234",
                "CountryCode" => "+598",
                "MobileNo" => "9876162402",
                "BusinessEmail" => "heyyo@yopmail.pf",
                "DepartmentName" => "CSE",
                "Position" => "Peaky F Blinders",
                "MemberLocation" => "India",
                "MemberRole" => "Admin",
                "CountryISO" => "UY"
            ]
        ]]);

        $response->assertStatus(200);
        $response->assertJsonPath('data.*.validationErrors', ['The Business Domain must end with one of the following: newd.com,hello.com,www.newdnomain.com,www.gmailkp.com,www.mailkp.com,www.mailkop.com,www.remail.cm,www.newmailwithbew.com,www.yopmail.comomo,www.www.com,www.wwww.com,www.forexnews.bg,www.ijjjjlliiioooo.com,bijlee.com,kpmg.com,thulla.pk,kpmg.pk,ajit.co,wwww.kpmg.co.,heyyo@yopmail.pf does not have valid business domain']);
    }

    /**
     * Test with correct department
     * 
     * @return void
     */
    public function testImportWithCorrectDepartment()
    {
        // start with login
        $response = $this->post('/api/v1/login', ['Email' => 'heyyo@yopmail.com', 'Password' => '11111111a@A']);
        $loginSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        // get authenticated user
        $response = $this->get('/api/v1/get-authenticated-user', ['Authorization' => 'bearer '.$loginSuccess['data']['access_token']]);
        $authSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        // pass required data from auth user to team member import API
        $response = $this->postJson('/api/v1/team-member/validate-bulk', ['Members' => [
            [
                "FirstName" => "Thomas",
                "LastName" => "Shelby-01",
                "EmployeeId" => "1234",
                "CountryCode" => "+598",
                "MobileNo" => "9876162402",
                "BusinessEmail" => "heyyo@bijlee.com",
                "DepartmentName" => "cse",
                "Position" => "Peaky F Blinders",
                "MemberLocation" => "india",
                "MemberRole" => "dmin",
                "CountryISO" => "UY"
            ]
        ]]);

        $response->assertStatus(200);
        $response->assertJsonPath('data.*.validationErrors', ['Member Role is invalid']);
    }

    /**
     * Test with duplicate email and duplicate employee id 
     * 
     * @return void
     */
    public function testImportWithDuplicateEmailAndDuplicateEmployeeId()
    {
        // start with login
        $response = $this->post('/api/v1/login', ['Email' => 'heyyo@yopmail.com', 'Password' => '11111111a@A']);
        $loginSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        // get authenticated user
        $response = $this->get('/api/v1/get-authenticated-user', ['Authorization' => 'bearer '.$loginSuccess['data']['access_token']]);
        $authSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        // pass required data from auth user to team member import API
        $response = $this->postJson('/api/v1/team-member/validate-bulk', ['Members' => [
            [
                "FirstName" => "Thomas",
                "LastName" => "Shelby-01",
                "EmployeeId" => "1234",
                "CountryCode" => "+598",
                "MobileNo" => "9876162402",
                "BusinessEmail" => "heyyo@bijlee.com",
                "DepartmentName" => "cse",
                "Position" => "Peaky F Blinders",
                "MemberLocation" => "india",
                "MemberRole" => "dmin",
                "CountryISO" => "UY"
            ],
            [
                "FirstName" => "Thomas",
                "LastName" => "Shelby-01",
                "EmployeeId" => "1234",
                "CountryCode" => "+598",
                "MobileNo" => "9876162402",
                "BusinessEmail" => "heyyo@bijlee.com",
                "DepartmentName" => "cse",
                "Position" => "Peaky F Blinders",
                "MemberLocation" => "",
                "MemberRole" => "admin",
                "CountryISO" => "UY"
            ]
        ]]);

        $response->assertStatus(200);
        $response->assertJsonPath('data.*.validationErrors', ['Member Role is invalid', 'Employee ID already exists,Business Email already exists,Location is missing']);
    }

    /**
     * Test with wrong member role 
     * 
     * @return void
     */
    public function testImportWithWrongCountryCodeAndMobile()
    {
        // start with login
        $response = $this->post('/api/v1/login', ['Email' => 'heyyo@yopmail.com', 'Password' => '11111111a@A']);
        $loginSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        // get authenticated user
        $response = $this->get('/api/v1/get-authenticated-user', ['Authorization' => 'bearer '.$loginSuccess['data']['access_token']]);
        $authSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        // pass required data from auth user to team member import API
        $response = $this->postJson('/api/v1/team-member/validate-bulk', ['Members' => [
            [
                "FirstName" => "Thomas",
                "LastName" => "Shelby-01",
                "EmployeeId" => "1234",
                "CountryCode" => "+yu",
                "MobileNo" => "9876162402",
                "BusinessEmail" => "heyyo@bijlee.com",
                "DepartmentName" => "cse",
                "Position" => "Peaky F Blinders",
                "MemberLocation" => "india",
                "MemberRole" => "admin",
                "CountryISO" => "UY"
            ],
            [
                "FirstName" => "Thomas",
                "LastName" => "Shelby-01",
                "EmployeeId" => "1234gg",
                "CountryCode" => "po",
                "MobileNo" => "9876k62402",
                "BusinessEmail" => "heyyo@bijlee.com",
                "DepartmentName" => "cse",
                "Position" => "Peaky F Blinders",
                "MemberLocation" => "India",
                "MemberRole" => "admin",
                "CountryISO" => "UY"
            ]
        ]]);

        $response->assertStatus(200);
        $response->assertJsonPath('data.*.validationErrors', ['Country Code is invalid','Country Code is invalid,Mobile Number is invalid,Business Email already exists']);
    }
}
