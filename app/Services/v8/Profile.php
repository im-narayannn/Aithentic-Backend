<?php

namespace App\Services\v8;

use App\Jobs\v8\SystemAlert;
use Illuminate\Support\Facades\DB;
use App\Models\{
    Brand,
    ClientDefaultBehaviour,
    User\User as UserModel,
	Company\Company as CompanyModel,
	Clients\Client as ClientModel,
	User\UserClientLink,
	TimeZone,
	Language,
	DateFormat,
	Currency,
    LocationType,
};
use App\Models\Address\AddressBook;
use App\Models\Brand\ClientBrandAddress;
use App\Models\Brand\ClientBrandDomain;
use App\Models\Clients\ClientDeptLink;
use App\Models\Clients\ClientRole;
use App\Models\Company\CompanyAddress;
use App\Models\Company\CompanyBrand;
use App\Models\Company\CompanyDomain;
use App\Models\Technology\ItemAssigned;
use Exception;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use stdClass;
use App\Services\Traits\v8\LocationTrait;

class Profile {
	use LocationTrait;
	protected $response = [];

	/**
	 * @var \stdClass
	 */
	protected $user;

    /**
     * @var \Stripe\StripeClient
     */
    protected $stripe;

    /**
	 * @var \App\Services\v8\KeycloakService
	 *
	 */
	protected $keycloakService;

	public function getAction($request, $action) {
		switch($action) {
			case "store": $this->response = $this->store($request, false);
			break;
			case "updateImage": $this->response = $this->updateImage($request);
			break;
			case "updatePassword": $this->response = $this->updatePassword($request);
			break;
			case "getCurrencies": $this->response = $this->getCurrencies();
			break;
			case "getDateFormats": $this->response = $this->getDateFormats();
			break;
			case "getLanguages": $this->response = $this->getLanguages();
			break;
			case "getTimeZones": $this->response = $this->getTimeZones();
			break;
			case "createDomains": $this->response = $this->createDomains($request);
			break;
			case "getDomains": $this->response = $this->getDomains($request);
			break;
			case "deleteOrUpdateDomain": $this->response = $this->deleteOrUpdateDomain($request);
			break;
            case "updateCleintDomains": $this->response = $this->updateCleintDomains($request);
			break;
			case "tzApplied": $this->response = $this->tzApplied();
		}

		return $this->response;
	}

	public function __construct()
	{
		$this->user = new UserModel();
        $this->keycloakService = new KeycloakService();
        $this->stripe = new \Stripe\StripeClient(config('app.STRIPE_SECRET'));
	}

	private function store($req, $flag)
	{
		DB::beginTransaction();
		$data = UserModel::where('UserId', $req->UserId)->first();
		$imgName = $this->updateImage($req, $data);
		$array = $req->only('FirstName', 'LastName', 'CountryCode', 'Email', 'Position', 'CountryIso', 'DateFormatId', 'LanguageId', 'CurrencyId', 'TimeZoneId', 'LocationTypeId');
		if($req->MobileNo) {
			$array['MobileNo'] = str_replace([' ', '-'], '', substr($req->MobileNo, strpos($req->MobileNo, ' ')+1, strlen($req->MobileNo)-1));
        }
		$array['ProfilePic'] = $imgName;
		$client = $this->storeClient($req);

		$user = $data->where('UserId', $req->UserId)->update($array);

        self::updateUserInStripe($req);
		// update user data in keycloak server
		$this->keycloakService->updateUserInKeycloak($req, $data);

		if ($client) {
			DB::commit();
			//user updated, send new user data to update in redis
			updateUserRedis($req->UserId);
			$flag = true;
			return $flag;
		} else {
			DB::rollBack();
			return $flag;
		}
	}

	private function updateImage($req)
	{
		$imgName = auth('api')->user()->ProfilePic;
		if ($req->has('ProfilePic')) {
			if (!empty($imgName)) {
				Storage::disk('s3')->delete('images/' . $imgName);
			}
			$imgName = auth('api')->user()->UserId . date('U') . '.' . $req->ProfilePic->getClientOriginalExtension();
			$req->ProfilePic->storeAs('images/', $imgName, 's3');
		}
		return $imgName;
	}

    public function updateUserInStripe($req) {
        $subscription = auth('api')->user()->userClientLink->subscription;
        if($subscription && $subscription->CustomerStripeId) {
            $this->stripe->customers->update(
                $subscription->CustomerStripeId,
                [
                    'name' => $req->FirstName . ' ' . $req->LastName,
                    'email' => $req->Email
                ]
            );
        }
    }

	private function storeClient($req)
	{
		DB::beginTransaction();
		$array = $req->only('ProfileComplete', 'RoleId');
		$clientId = UserClientLink::where('UserId', $req->UserId)->first()->ClientId;
		$client = ClientModel::where('ClientId', $clientId)->first();
		$array['TimeZoneId'] = $req->CompanyTimeZoneId ? $req->CompanyTimeZoneId : $client->TimeZoneId;

		$company = $this->storeCompany($clientId, $req);
		$department = null;
		// check if whether form has department field or not
		// this is happening in case company profile as it does not has department name column
		if($req->has('DepartmentId')) {
			$department = $this->storeDepartment($clientId, $req);
		}

		// create ItemAssignedId for subscriber if updating first time
		$defaults = ClientDefaultBehaviour::where('ClientId', $clientId)->first();
		// update only if its null, means first time creating
		if(!$defaults->ItemAssignedId) {
			$itemAssignedId = ItemAssigned::firstOrCreate(['UserId' => $req->UserId, 'ClientId' => $clientId]);
			ClientDefaultBehaviour::where('ClientId', $clientId)->update([
				'ItemAssignedId' => $itemAssignedId->ItemAssignedId
			]);
		}

		$client->update($array);

		if ((!empty($array) && $company && $client && $department) || (!$req->has('DepartmentId') && !$department) || ($department) ) { //checking empty array to update personal profile
			DB::commit();
			return true;
		} else {
			DB::rollBack();
			return false;
		}
	}

	private function storeCompany($clientId, $req)
	{
		DB::beginTransaction();
		$array = $req->only('CompanyName');
		$user = UserModel::find($req->UserId);
		$companyId = $user->userClientLink->CompanyId;

        // update groupname in keycloak server if company name is changed
		$this->keycloakService->updateGroupInKeycloak($req, $user);
		$companyAddress = $user->userClientLink->userCompany->companyAddressLink->where('ClientIdAddedBy', $clientId)->where('AddressTypeId', 2)->first();
		$address = $this->storeAddress($companyAddress ? $companyAddress->AddressBookId : null, $companyId, $req, $clientId, $user);
		$companyStatus = CompanyModel::where('CompanyId', $companyId)->update($array);
		if ($address) {
			DB::commit();
			return true;
		} else {
			DB::rollBack();
			return false;
		}
	}

	private function storeAddress($addressId, $companyId, $req, $clientId, $user) {//NOSONAR
		DB::beginTransaction();
		$userDetails = getLoggedInUserDetails();
		$array = $req->only('BuildingName',
			'BuildingNo',
			'Floor',
			'Room',
			'StreetAddress1',
			'StreetAddress2',
			'City',
			'State',
			'Zip',
			'Country'
		);
		$array['LocationReference'] = '*Main Office';
		$req->merge([
			'ParentLocation' => [],
			'ChildLocations' => []
		]);
		$array['UserId'] = $user->UserId;
		if (!$addressId) {
			$defaults = ClientDefaultBehaviour::where('ClientId', $clientId)->first();
			$location = LocationType::create(['LocationTypeName' => '*Main Office']);
			$array['LocationTypeId'] = $location->LocationTypeId;
			$address = AddressBook::create($array);
			if ($address) {
				$this->createOrUpdateLocationHierarchy($req, $address->AddressBookId, $userDetails);
				// update only if its null, means first time creating
				if(!$defaults->AddressBookId) {
					ClientDefaultBehaviour::where('ClientId', $clientId)->update([
						'AddressBookId' => $address->AddressBookId,
						'UpdatedBy' => $user->UserId
					]);
				}
				$addressBook = CompanyAddress::create([
					'ClientIdAddedBy'=> $clientId,
					'CompanyId'=> $companyId,
					'AddressBookId'=> $address->AddressBookId,
					'CreatedBy'=> $user->UserId,
					'UpdatedBy'=> $user->UserId,
					'AddressTypeId' => AddressBook::OFFICE_ADR
				]);
				if($user->UserClientLink->UserClient->RoleId === ClientRole::MANUFACTURER) {
					$domainId = CompanyDomain::where('CompanyId', $companyId)->first()->CompanyDomainId;
					$brand = Brand::where('BrandName', $req->CompanyName)->first();
					if(!$brand) {
						$this->createAndLinkBrand($companyId, $address, $domainId, $clientId, $req->CompanyName, $user);
					}
				}
				UserModel::where('UserId', $user->UserId)->update(['LocationTypeId' => $location->LocationTypeId]);
			}
		} else {
			$addressBook = AddressBook::where('AddressBookId', $addressId)->update($array);
			$this->createOrUpdateLocationHierarchy($req, $addressId, $userDetails);
		}
		if ($addressBook) {
			DB::commit();
			return true;
		} else {
			DB::rollBack();
			return false;
		}
	}

	/**
	 * create brand and link if client is manuacturer and profile is created during registration
	 */
	private function createAndLinkBrand($companyId, $address, $domainId, $clientId, $companyName, $user) {
		DB::beginTransaction();
		try {
			$brand = Brand::create(['BrandName' => $companyName, 'ClientId' => $clientId]);
			$address = AddressBook::create(['Country' => $address->Country, 'UserId' => $user->UserId]);
			$companyAddress = CompanyAddress::create(['ClientIdAddedBy'=> $clientId, 'CompanyId'=> $companyId, 'AddressBookId'=> $address->AddressBookId, 'CreatedBy'=> $user->UserId, 'UpdatedBy'=> $user->UserId, 'AddressTypeId' => AddressBook::OFFICE_ADR]);
			ClientBrandAddress::create(['BrandId' => $brand->BrandId, 'ClientId' => $clientId, 'CompanyAddressId' => $companyAddress->CompanyAddressId]);
			ClientBrandDomain::create(['BrandId' => $brand->BrandId, 'ClientId' => $clientId, 'CompanyDomainId' => $domainId]);
			CompanyBrand::create(['CompanyId' => $companyId, 'BrandId' => $brand->BrandId]);
			DB::commit();
			return true;
		} catch (\Exception $e) {
			DB::rollBack();
			return false;
		}

	}

	private function storeDepartment($clientId, $req)
	{
		DB::beginTransaction();
		$clientDeptLink = ClientDeptLink::updateOrCreate(['ClientId' => $clientId, 'DepartmentId' => $req->DepartmentId]);
		$deptLink = UserModel::where('UserId', $req->UserId)->update(['ClientDeptLinkId'=> $clientDeptLink->ClientDeptLinkId]);
		$defaults = ClientDefaultBehaviour::where('ClientId', $clientId)->first();
		// update only if its null, means first time creating
		if(!$defaults->DepartmentId) {
			ClientDefaultBehaviour::where('ClientId', $clientId)->update([
				'DepartmentId' => $req->DepartmentId
			]);
		}
		if ($deptLink) {
			DB::commit();
			return true;
		} else {
			DB::rollBack();
			return false;
		}
	}

	private function updatePassword($req)
	{
		try {
			$user = auth('api')->user();
			$userId = $user->UserId;
			$clientId = $user->userClientLink->ClientId;
			$res = UserModel::where('UserId', $userId)->update(['Password' => Hash::make($req->Password)]);

			//update user password in keycloak database
			$this->keycloakService->updatePassword($user->KeycloakId, $req);

			if ($res) {
				SystemAlert::dispatch($clientId, $userId, 'PasswordUpdated');
				getHelperFunctions()->logEmailSent('alertSourceType-updatePassword', $clientId, null);
				return true;
			} else {
				return false;
			}
		} catch (Exception $e) {
			throw new Exception($e->getMessage());
		}
	}

	private function getTimeZones()
	{
		return TimeZone::get();
	}

	private function getDateFormats()
	{
		return DateFormat::get();
	}

	private function getCurrencies()
	{
		return Currency::get();
	}

	private function getLanguages()
	{
		return Language::get();
	}

	private function createDomains($request) {
		try {
			$clientLink = auth('api')->user()->userClientLink;
			$clientId = $clientLink->ClientId;
			$companyId = $clientLink->userClient->companyClientLink->CompanyId;
			$data = array();
			$urls = trimDomain($request->BusinessUrl);
			foreach($urls as $url) {
				$domainExists = CompanyDomain::where(['CompanyId' => $companyId])->where('CompanyDomainName', $url)->first();
				if(!$domainExists) {
					$companyDomain['CompanyDomainName'] = $url;
					$companyDomain['ClientIdAddedBy'] = $clientId;
					$companyDomain['CompanyId'] = $companyId;
					array_push($data, $companyDomain);
				}
			}
			return CompanyDomain::insert($data);
		} catch (\Exception $e) {
			throw new \Exception($e->getMessage());
		}
	}

	/**
	 * update or delete domain
	 *
	 * @param Request
	 * @return bool
	 */
	private function deleteOrUpdateDomain($request) : bool {
		try {
			if($request->Type == 'Update')
				return CompanyDomain::where('CompanyDomainId', $request->CompanyDomainId)->update(['CompanyDomainName' => $request->BusinessUrl]);
			else
				return CompanyDomain::where('CompanyDomainId', $request->CompanyDomainId)->update(['CompanyDomainStatus' => 'Deleted']);
		} catch (\Exception $e) {
			throw new \Exception($e->getMessage());
		}
	}

	/**
	 * get all domains and check if domain is in use or not
	 *
	 * @param Request
	 * @return object
	 */
	private function getDomains($request) : object {
		try {
			$clientLink = auth('api')->user()->userClientLink;
			$companyId = $clientLink->userClient->companyClientLink->CompanyId;
			$domains = CompanyDomain::where(['CompanyId' => $companyId])->where('CompanyDomainStatus', '<>', 'Deleted')->select('CompanyDomainName', 'CompanyDomainId')->get();
			return $domains;
		} catch (\Exception $e) {
			throw new \Exception($e->getMessage());
		}
	}

    /**
	 * update cleint domains for company profile
	 *
	 * @param Request
	 * @return bool
	 */
	private function updateCleintDomains($request) : bool {
		try {
            $domains = $request->domains;
            $response = false;
            foreach ($domains as $domain) {
                $value = trimDomain(array_values($domain));
                $companyDomains = CompanyDomain::where('CompanyDomainName', $value[0])->orWhere('CompanyDomainName', $domain['old']);
                $oldDomainExist = $companyDomains->first();
                $newDomainExist = CompanyDomain::where('CompanyDomainName', $value[1])->first();
                if ($oldDomainExist && !$newDomainExist) {
                    $response = $companyDomains->update(['CompanyDomainName' => $value[1]]);
                }
            }
            return $response;
		} catch (\Exception $e) {
			throw new \Exception($e->getMessage());
		}
	}

	/**
	 * get timezone to be applied
	 *
	 * @return object
	 */
	private function tzApplied(): object
	{
		try {
			return auth('api')->user()->tzapplied;
		} catch (\Exception $e) {
			throw new \Exception($e);
		}
	}
}
