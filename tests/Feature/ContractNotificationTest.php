<?php

namespace Tests\Feature;

use App\Models\Alerts\Alert;
use App\Models\Company\CompanyClientLink;
use App\Models\Contract\Contract;
use App\Models\User\UserClientLink;
use Tests\TestCase;

class ContractNotificationTest extends TestCase
{

    /**
     * Test Contract notification for create contract.
     *
     * @return void
     */
    public function testSendCreateContractNotification()
    {
        $response = $this->post('/api/v1/login', ['Email' => 'heyyo@yopmail.com', 'Password' => '11111111a@A']);
        $loginSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        $response = $this->get('/api/v1/get-authenticated-user', ['Authorization' => 'bearer '.$loginSuccess['data']['access_token']]);
        $authSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        //delete all previous alerts
        Alert::where('AlertId', '>', 0)->delete();

        $companyIdTo = 3920;
        $brandTo = 7966;
        $response = $this->post('/api/v1/contract/create-contract', [
            "ClientFromAuthorized" => "1",
            "ClientFromAcknowledged" => "1",
            "ContractTypeId" => 1,
            "CompanyIdTo" => $companyIdTo,
            "Brand" => [
                $brandTo
            ],
            "ContractPermissionId" => 1,
            "StartDate" => "2022-09-10 00:00:00",
            "EndDate" => "2022-09-12 00:00:00",
            "LocationTypeId" => [],
            "Technology" => [],
            "ContractDescription" => null,
            "EmailInviteContactId" => 552,
            "ContactEmail" => "nofexac127@hhmel.com",
            "AllLocation" => [
                339,
                340
            ],
            "IsDynamic" => "Dynamic",
            "ClientToAcknowledged" => "0",
            "ClientToAuthorized" => "0",
            "PdfContact" => [],
            "ClientRoleIdTo" => 2,
            "ContractTermId" => 1,
            "IsStatic" => false
        ]);
        $response->assertStatus(200);

        $company = CompanyClientLink::with('clientRole')
                        ->where('CompanyId', $companyIdTo)
                        ->whereHas('clientRole', fn ($q) => $q->where('RoleId', 2))->first();
        $clientIdTo = null;
        if($company && $company->ClientId) {
            $clientIdTo = $company->ClientId;
        }
        $clientIdFrom = $authSuccess['ClientId'];
        $users = UserClientLink::whereIn('ClientId', [$clientIdTo, $clientIdFrom])->pluck('UserId')->count();

        $alerts = Alert::count();
        $this->assertTrue($users === $alerts);

    }

     /**
     * Test Contract notification for accept contract.
     *
     * @return void
     */
    public function testSendAcceptContractNotification(){
        $response = $this->post('/api/v1/login', ['Email' => 'hh@yopmail.com', 'Password' => '11111111a@A']);
        $loginSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        $response = $this->get('/api/v1/get-authenticated-user', ['Authorization' => 'bearer '.$loginSuccess['data']['access_token']]);
        $authSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        //delete all previous alerts
        Alert::where('AlertId', '>', 0)->delete();

        $contract = Contract::where('ContractStatusId',Contract::PENDING)->orderBy('ContractId','desc')->first();
        $contractId = $contract->ContractId;
        $clientIdFrom = $contract->ClientIdFrom;
        $response = $this->post('/api/v1/contract/update-contract-status', [
            "contractWith"=> "PeakyBlinders",
            "contendDate"=> "10/09/2022",
            "contstartDate" => "10/09/2022",
            "contractType" => "SmartShare_Manufacturer",
            "authorizedTransaction_checkbox" => true,
            "partnerContract_checkbox" => true,
            "Status" => "Accept",
            "ClientIdFrom" => $clientIdFrom,
            "ContractId" => $contractId
        ]);
        $response->assertStatus(200);

        $contract = Contract::find($contractId);
        $users = UserClientLink::whereIn('ClientId', [$contract->ClientIdTo, $contract->ClientIdFrom])->pluck('UserId')->count();
        $alerts = Alert::count();

        $this->assertTrue($users === $alerts);

    }

    /**
     * Test Contract notification for accept contract.
     *
     * @return void
     */
    public function testSendDeclineContractNotification(){
        $response = $this->post('/api/v1/login', ['Email' => 'hh@yopmail.com', 'Password' => '11111111a@A']);
        $loginSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        $response = $this->get('/api/v1/get-authenticated-user', ['Authorization' => 'bearer '.$loginSuccess['data']['access_token']]);
        $authSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        //delete all previous alerts
        Alert::where('AlertId', '>', 0)->delete();

        $contract = Contract::where('ContractStatusId',Contract::PENDING)->orderBy('ContractId','desc')->first();
        $contractId = $contract->ContractId;
        $clientIdFrom = $contract->ClientIdFrom;
        $response = $this->post('/api/v1/contract/update-contract-status', [
            "contractWith"=> "PeakyBlinders",
            "contendDate"=> "10/09/2022",
            "contstartDate" => "10/09/2022",
            "contractType" => "SmartShare_Manufacturer",
            "authorizedTransaction_checkbox" => true,
            "partnerContract_checkbox" => true,
            "Status" => "Accept",
            "ClientIdFrom" => $clientIdFrom,
            "ContractId" => $contractId
        ]);
        $response->assertStatus(200);

        $contract = Contract::find($contractId);
        $users = UserClientLink::whereIn('ClientId', [$contract->ClientIdTo, $contract->ClientIdFrom])->pluck('UserId')->count();
        $alerts = Alert::count();

        $this->assertTrue($users === $alerts);

    }

     /**
     * Test Contract notification for cancel contract.
     *
     * @return void
     */
    public function testSendCancelContractNotification(){
        $response = $this->post('/api/v1/login', ['Email' => 'heyyo@yopmail.com', 'Password' => '11111111a@A']);
        $loginSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        $response = $this->get('/api/v1/get-authenticated-user', ['Authorization' => 'bearer '.$loginSuccess['data']['access_token']]);
        $authSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        //delete all previous alerts
        Alert::where('AlertId', '>', 0)->delete();

        $contract = Contract::orderBy('ContractId','desc')->first();
        $contractId = $contract->ContractId;
        $users = Contract::where('ContractId', $contractId)
        ->join('Partner as p', 'p.CompanyId', '=', 'Contract.CompanyIdTo')
        ->join('ContractType as ct', 'ct.ClientRoleIdTo', '=', 'p.RoleId')
        ->join('PartnerContact as pc', 'pc.PartnerId', '=', 'p.PartnerId')
        ->join('CompanyContact as cc', 'cc.CompanyContactId', '=', 'pc.CompanyContactId')
        ->join('Company as c', 'c.CompanyId', '=', 'Contract.CompanyIdTo')
        ->join('User as u', 'u.Email', '=', 'cc.ContactEmail')
        ->join('UserRoleLink as url', 'url.UserId', '=', 'u.UserId')
        ->where('p.ClientId', $authSuccess['ClientId'])
        // ->whereIn('url.RoleId', [UserRole::ADMIN, UserRole::SUBSCRIBER, UserRole::ASSET_MANAGER])
        ->selectRaw('u.Email, u.UserId, c.CompanyName')->distinct()->first();
        $to = $users->UserId;
        $companyId = $contract->CompanyIdTo;
        $response = $this->put('/api/v1/contract/cancel-contract', [
            "To" => $to,
            "Description" => "do cancel",
            "CancelContract" => true,
            "Status" => "Active",
            "ContractId" => $contractId,
            "CompanyId" => $companyId,
            "RequestAction" => "CancelContract"
        ]);
        $response->assertStatus(200);

        $alerts = Alert::where(['EntityId' => $contractId,'AlertSourceTypeId' => Alert::CONTRACT_CANCEL_REQUEST])->first();
        $this->assertTrue($to === $alerts->UserId);
    }

    /**
     * Test Contract notification for cancel pending contract.
     *
     * @return void
     */
    public function testSendCancelPendingContractNotification(){
        $response = $this->post('/api/v1/login', ['Email' => 'heyyo@yopmail.com', 'Password' => '11111111a@A']);
        $loginSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        $response = $this->get('/api/v1/get-authenticated-user', ['Authorization' => 'bearer '.$loginSuccess['data']['access_token']]);
        $authSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        //delete all previous alerts
        Alert::where('AlertId', '>', 0)->delete();

        $contract = Contract::orderBy('ContractId','desc')->first();
        $contractId = $contract->ContractId;
        $response = $this->put('/api/v1/contract/cancel-pending-contract', [
            "ContractId" => $contractId,
        ]);
        $response->assertStatus(200);

        $contract = Contract::find($contractId);
        $alerts = Alert::where(['EntityId' => $contractId,'AlertSourceTypeId' => Alert::CONTRACT_WITHDRAW])->first();
        $this->assertTrue($contract->ReceivingUserIdTo === $alerts->UserId);
    }

    /**
     * Test Contract notification for witdraw cancel request.
     *
     * @return void
     */
    public function testSendWithdrawCancelRequestContractNotification(){
        $response = $this->post('/api/v1/login', ['Email' => 'heyyo@yopmail.com', 'Password' => '11111111a@A']);
        $loginSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        $response = $this->get('/api/v1/get-authenticated-user', ['Authorization' => 'bearer '.$loginSuccess['data']['access_token']]);
        $authSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        //delete all previous alerts
        Alert::where('AlertId', '>', 0)->delete();

        $contract = Contract::whereNotNull('AcceptingUserIdTo')->orderBy('ContractId','desc')->first();
        $contractId = $contract->ContractId;
        $response = $this->put('/api/v1/contract/withdraw-cancel-request', [
            "ContractId" => $contractId,
            "ContractDescription" => "do cancel",
        ]);
        $response->assertStatus(200);

        $contract = Contract::find($contractId);
        if($authSuccess['UserId'] == $contract->CreatedBy){
            $userId = $contract->AcceptingUserIdTo;
            $alertSourceId = Alert::CONTRACT_CANCEL_WITHDRAW;
        }
        else{
            $userId = $contract->CreatedBy;
            $alertSourceId = Alert::DECLINE_CANCEL_REQUEST;
        }
        $alerts = Alert::where(['EntityId' => $contractId,'AlertSourceTypeId' => $alertSourceId])->first();
        $this->assertTrue($userId === $alerts->UserId);
    }
}
