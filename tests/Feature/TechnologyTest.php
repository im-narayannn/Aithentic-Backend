<?php

namespace Tests\Feature;

use App\Models\Alerts\Alert;
use App\Models\Technology\ItemTech;
use App\Models\User\UserClientLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class TechnologyTest extends TestCase
{
    /**
     * Test for creating technology
     *
     * @return void
     */
    public function testCreateNotificationTechnology()
    {
        $response = $this->post('/api/v1/login', ['Email' => 'heyyo@yopmail.com', 'Password' => '11111111a@A']);
        $loginSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        $response = $this->get('/api/v1/get-authenticated-user', ['Authorization' => 'bearer '.$loginSuccess['data']['access_token']]);
        $authSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        //delete previous alerts
        Alert:: where('AlertId', '>', 0)->delete();

        $response = $this->postJson('/api/v1/create-item-tech' , [
            "LocationName" => 1396,
            "AddressBookId" => 1396,
            "DepartmentName" => 715,
            "DepartmentId" => 715,
            "EmployeeId" => "755841",
            "PurchaseOrderNo" =>"",
            "AssetId" => 454,
            "LifeCycleStatusId"=>12,
            "PurchaseDt"=> null,
            "StatusChangeDt"=> "12/30/2022",
            "BrandName"=> "Fujitsu",
            "ProductId"=> "hello",
            "ProductDescription"=> "dsdf",
            "ProductFeatures"=> "sdfs",
            "SupplierId"=> null,
            "SupportPartnerId"=> null,
            "ClientId"=> 623,
            "BrandId"=> 3,
            "BrandProductId"=> 35092,
            "WarrantyEndDt"=> "",
            "Comment"=> "",
            "Type"=> "Save",
            "TechTypesId"=> 3,
            "TechGroupId"=> 2,
            "LastPaymentDate"=> "",
            "FirstPaymentDate"=> "",
            "CostTypeId"=> null,
            "PaymentTypeId"=> null,
            "PaymentPeriodId"=> null,
            "BudgetPaymentValue"=> "",
            "LastActualPaymentValue"=> "",
            "ActualPaymentCurrencyID"=> 1,
            "BudgetCurrencyID"=> 1,
            "PaymentPartnerId"=> null,
            "RenewalDate"=> "",
            "UserId"=> 841,
            "ItemAssignedId"=> "119",
            "CostCenter"=> "server",
            "ItemTechDocLink"=> [],
            "ItemTechDeleteDoc"=> [],
            "DYNA_7"=> "2022-12-01",
            "DYNA_17"=> "2022-12-31"
        ]);

        $response->assertStatus(200);
        $users = UserClientLink::where('ClientId',  623)->pluck('UserId')->count();

        $alerts = Alert::count();
        $this->assertTrue($users === $alerts);
    }

     /**
     * Test for Updating technology
     *
     * @return void
     */
    public function testUpdateNotificationTechnology()
    {
        $response = $this->post('/api/v1/login', ['Email' => 'heyyo@yopmail.com', 'Password' => '11111111a@A']);
        $loginSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        $response = $this->get('/api/v1/get-authenticated-user', ['Authorization' => 'bearer '.$loginSuccess['data']['access_token']]);
        $authSuccess = $response->decodeResponseJson();
        $response->assertStatus(200);

        //delete previous alerts
        Alert:: where('AlertId', '>', 0)->delete();

        $response = $this->postJson('/api/v1/create-item-tech' , [
            "AddressBookId" => 1400,
            "DepartmentId"=> 25,
            "EmployeeId"=> "755841",
            "PurchaseOrderNo"=> null,
            "LifeCycleStatusId"=> 12,
            "PurchaseDt"=> null,
            "StatusChangeDt"=> "12/27/2022",
            "SupplierId"=> null,
            "SupportPartnerId"=> null,
            "ClientId"=> 623,
            "BrandId"=> 3,
            "AssetId" => 454,
            "BrandProductId"=> 35092,
            "WarrantyEndDt"=> "",
            "Comment"=> null,
            "Type"=> "Update",
            "TechTypesId"=> 3,
            "TechGroupId"=> 2,
            "LastPaymentDate"=> "",
            "FirstPaymentDate"=> "",
            "CostTypeId"=> null,
            "PaymentTypeId"=> null,
            "PaymentPeriodId"=> null,
            "BudgetPaymentValue"=> null,
            "LastActualPaymentValue"=> null,
            "ActualPaymentCurrencyID"=> 1,
            "BudgetCurrencyID"=> 1,
            "PaymentPartnerId"=> null,
            "RenewalDate"=> "",
            "UserId"=> 841,
            "ItemAssignedId"=> "119",
            "CostCenter"=> null,
            "ItemTechDocLink"=> [],
            "ItemTechDeleteDoc"=> [],
            "DYNA_7"=> "2022-12-13",
            "DYNA_17"=> "2022-12-26",
            "ItemTechId"=> 509
        ]);

        $response->assertStatus(200);
        $ClientIdTo = ItemTech::leftJoin('ContractItemTech as cit', 'cit.ItemTechId' , 'ItemTech.ItemTechId')
        ->leftJoin('Contract as c' , 'c.ContractId' , 'cit.ContractId')
        ->where('ItemTech.ItemTechId', 509)
        ->pluck('c.ClientIdTo')->toArray();
        $users = UserClientLink::whereIn('ClientId', [$ClientIdTo , 623])->pluck('UserId')->count();

        $alerts = Alert::count();
        $this->assertTrue($users === $alerts);
    }
}
