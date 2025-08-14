<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\ClientDeptLink;
use App\Models\Company\CompanyClientLink;
use App\Models\Company\CompanyAddress;
use Database\Factories\CompanyFactory;
use Database\Factories\UserFactory;
use Database\Factories\LocationTypeFactory;
use Database\Factories\ClientFactory;
use Illuminate\Support\Facades\DB;
use Faker\Factory as FakerFactory;
use App\Models\User\UserClientLink;
use App\Models\User\UserRoleLink;
use App\Models\User\UserMetaData;
use Database\Factories\AddressBookFactory;

class InitialDataSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $faker = FakerFactory::create();
        $clientData = $this->createClient();
        $companyData = $this->createCompany($clientData['clientId'], $faker);
        $location = $this->createLocation();
        $userData = $this->createUser(
            $clientData,
            $companyData,
            $location['LocationTypeId']
        );
        $this->createAddress(
            $userData['userData']->UserId,
            $location['LocationTypeId'],
            $clientData['clientId'],
            $companyData['companyId']
        );
    }

    public function createLocation()
    {
        $location = LocationTypeFactory::new()->create();

        return [
            'LocationTypeId' => $location->LocationTypeId,
        ];
    }

    public function createClient()
    {
        $client = ClientFactory::new()->create();
        $departmentId = DB::table('Department')
            ->inRandomOrder()
            ->value('DepartmentId');

        $clientDeptLink = ClientDeptLink::create([
            'DepartmentId' => $departmentId,
            'CostCenter' => null,
            'ClientID' => $client->ClientId,
        ]);
        return [
            'clientId' => $client->ClientId,
            'clientDeptLinkId' => $clientDeptLink->ClientDeptLinkId
        ];
    }

    public function createCompany($clientId)
    {
        $company = CompanyFactory::new()->withClientID($clientId)->create();

        $companyClientLink = CompanyClientLink::create([
            'ClientId' => $clientId,
            'CompanyId' => $company->CompanyId,
        ]);

        return [
            'companyId' => $company->CompanyId,
            'companyClientLinkId' => $companyClientLink->id
        ];
    }

    public function createUser($clientData, $companyData, $locationTypeId)
    {
        $user = UserFactory::new()
            ->withClientDeptLinkId($clientData['clientDeptLinkId'])
            ->withLocationTypeId($locationTypeId)
            ->create();

        $userClientLink = UserClientLink::create([
            'UserId' => $user->UserId,
            'ClientId' => $clientData['clientId'],
            'CompanyId' => $companyData['companyId']
        ]);

        $roleId = DB::table('UserRole')
            ->where('ClientRoleId', 1)
            ->inRandomOrder()
            ->value('UserRoleId');

        $userRoleLink = UserRoleLink::create([
            'UserId' => $user->UserId,
            'RoleId' => $roleId,
        ]);

        $userMetaData = UserMetaData::create([
            'UserId' => $user->UserId,
            'EnableMobile' => 0,
            'EnableEmail' => 0
        ]);

        return [
            "userData" => $user,
            "userClientData" => $userClientLink,
            "userRoleLinkData" => $userRoleLink,
            "userMetaData" => $userMetaData
        ];
    }

    public function createAddress($userId, $locationTypeId, $clientId, $companyId)
    {
        $officeAddress = AddressBookFactory::new()
            ->withLocationTypeId($locationTypeId)
            ->withUserId($userId)
            ->withLocationReference('*Main Office')
            ->create();

        CompanyAddress::create([
            'CompanyId' => $companyId,
            'AddressBookId' => $officeAddress->AddressBookId,
            'AddressTypeId' => 2,
            'ClientIdAddedBy' => $clientId,
            'CreatedAt' => now(),
            'UpdatedAt' => now(),
            'CreatedBy' => $userId,
            'UpdatedBy' => $userId
        ]);

        $billingAddress = AddressBookFactory::new()
            ->withUserId($userId)
            ->create();
        CompanyAddress::create([
            'CompanyId' => $companyId,
            'AddressBookId' => $billingAddress->AddressBookId,
            'AddressTypeId' => 2,
            'ClientIdAddedBy' => $clientId,
            'CreatedAt' => now(),
            'UpdatedAt' => now(),
            'CreatedBy' => $userId,
            'UpdatedBy' => $userId
        ]);

        return DB::table('AddressBook')
            ->where('UserId', $userId)
            ->get();
    }
}
