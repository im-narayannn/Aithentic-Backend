<?php

namespace Tests\Feature;

use App\Models\Alerts\Alert;
use App\Models\User\User;
use App\Models\User\UserInviteEmail;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Illuminate\Support\Str;

class RegistrationNotificationTest extends TestCase
{
    /**
     * @var string
     */
    protected $email = "vish@llm.com"; // change each time

    /**
     * @var string
     */
    protected $token; 

    /**
     * @var int
     */
    protected $companyName = "LLM";

    /**
     * @var int
     */
    protected $userId;

    /**
     * Test register user
     */
    public function testRegisterUser() 
    {
        $response = $this->post('/api/v1/register', [
            "FirstName" => "Vish",
            "LastName" => "Mallan",
            "CompanyName" => $this->companyName,
            "RoleId"=> "2",
            "Email" => $this->email,
            "MobileNo" => "+1 23455 55555",
            "AcceptTermsAndPolicies" => true,
            "Token" => "",
            "CountryCode" => "+91",
            "CountryIso" => "IN",
            "Type" => "Save",
            "ContractId" => "",
            "OldRoleId" => ""
        ]);
        $this->userId = $response->decodeResponseJson()['data']['UserId'];
        // $this->email = User::find($this->userId)['Email'];
        // $this->token = UserInviteEmail::where('Email', $this->email)->first()['Token'];
        $response->assertStatus(200);
    }

    /**
     * Test create account
     */
    public function testCreateAccount() 
    {
        $token = UserInviteEmail::where('Email', $this->email)->first()->Token;
        $response = $this->post('/api/v1/create-account', [
            "Email" => $this->email,
            "Password" => "11111111a@A",
            "Password_confirmation" => "11111111a@A",
            "Token" => $token,
            "terms" => true
        ]);
        UserInviteEmail::where('Email', $this->email)->update(['Status' => 'Deleted']);
        $response->assertStatus(200);
    }

    /**
     * Test welcome alert received after create account
     *
     * @return void
     */
    public function testSendWelcomeNotification()
    {
        $userId = User::where('Email', $this->email)->first()->UserId;
        $alert = DB::table('Alert')->where(['AlertSourceTypeId' => Alert::WELCOME, 'UserId' => $userId])->count();
        $this->assertTrue($alert == 1);
    }

    /**
     * Test complete your account setup received after registration
     *
     * @return void
     */
    public function testSendCompleteAccountNotification()
    {
        $userId = User::where('Email', $this->email)->first()->UserId;
        $alert = DB::table('Alert')->where(['AlertSourceTypeId' => Alert::SETUP, 'UserId' => $userId])->count();
        $this->assertTrue($alert == 1);
    }
}
