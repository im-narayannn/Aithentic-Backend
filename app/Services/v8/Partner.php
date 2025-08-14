<?php

namespace App\Services\v8;

use App\Events\v8\ExportFiles;
use App\Exceptions\CustomException;
use Illuminate\Support\Facades\DB;
use App\Models\{
    Address\AddressBook as AddressBookModel,
    Brand,
    Company\Company as CompanyModel,
    Company\CompanyView,
    Company\CompanyAddress,
    Company\CompanyContact,
    Company\CompanyDomain,
    Company\CompanyBrand,
    User\UserRole,
    Clients\ClientRole,
    Partner\Partner as PartnerDetails,
    Contract\Contract,
    Countries,
    LocationType,
    Partner\PartnerCompanyAddress,
    Partner\PartnerContact,
    Partner\PartnerContactLocation,
    Partner\PartnerDomain,
    Partner\PartnerView,
    State,
    Technology\ItemTech,
    User\User
};
use App\Models\Brand\ClientBrandAddress;
use App\Models\Brand\ClientBrandDomain;
use App\Models\Permission\ClientUserModulePermission;
use App\Models\User\UserClientLink;
use App\Models\User\UserInviteEmail;
use App\Models\User\UserRoleLink;
use Carbon\Carbon;
use stdClass;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Http\Request;

class Partner
{
    /**
     * @var array
     */
    protected $domains = [];

    /**
     * @var array
     */
    protected $partnerDomains = [];

    /**
     * @var string
     */
    protected $companyAddressId;

    /**
     * @var int
     */
    protected $companyId;

    /**
     * @var bool
     */
    protected $brandMapping = false;

    /**
     * @var array
     */
    protected $response = [];
    protected $brandId;
    /**
     * main method to call all the function from controller
     */
    public function getAction($request, $client, $userId, $action)
    {
        switch ($action) {
            case "storeOrUpdate":
                return $this->store($request, $client, $userId);
            case "createOrUpdatePartnerAddress":
                return $this->createOrUpdateAddress($request, $client, $userId);
            case "getPartner":
                return $this->getPartner($request, $client->ClientId);
            case "getBusnessNames":
                return $this->getBusinessNames($request);
            case "getBusinessUrls":
                return $this->getBusinessUrls($request, $client->ClientId);
            case "getCountries":
                return $this->getCountries($request);
            case "getAddressList":
                return $this->getAddressList($request);
            case "getAddedAddressList":
                return $this->getAddedAddressList($request, $client, $userId);
            case "getContactList":
                return $this->getContactList($request, $client);
            case "createOrUpdateContact":
                return $this->createOrUpdatePartnerContact($request, $client, $userId);
            case "getAddedContacts":
                return $this->getAddedContactList($request);
            case "deleteAddress":
                return $this->deleteAddress($request);
            case "deleteContact":
                return $this->deleteContact($request);
            case "checkContactCanBeDel":
                return $this->checkContactCanBeDel($request);
            case "partnerDetailExport":
                $this->partnerDetailExport($request);
                break;
            case "partnerListExport":
                $this->partnerListExport($request);
                break;
            default:
                return "Invalid method name";
                break;
        }
    }

    /**
     *
     */
    private function store($request, $client, $userId)
    {
        try {
            DB::beginTransaction();
            $companyId = $this->createOrUpdateCompany($request->CompanyId, $request->CompanyName, $client);

            //if user has selected manufacturer then only create brand
            //if user update partner then do not create brand
            if ($request->ClientRoleId == CompanyModel::MANUFACTURER && !($request->CompanyId && $request->CompanyName)) {
                $this->createBrand($companyId, $client);
            }

            $this->createBusinessUrl($request->BusinessUrl, $companyId, $client);
            $addresses = $this->createorUpdatePartnerAddress($request, $request->ClientRoleId, $companyId, $client, $userId);
            $partner = $this->createPartner($companyId, $request->ClientRoleId, $client, $request, $addresses, $userId);
            $request->merge(['PartnerId' => $partner['Partner']->PartnerId, 'Status' => $partner['OldStatus']]);
            $this->createOrUpdateContact($request, $client, $companyId);
            if ($partner) {
                $teamMembers = findTeamMembers(
                                                auth('api')->user()->UserClientLink->ClientId,
                                                auth('api')->user()->UserId,
                                                ACTIVE
                                            );
                foreach($teamMembers as $member) {
                    ExportFiles::dispatch(
                                            PARTNER_LISTING,
                                            (object)$request->all(),
                                            auth('api')->user(),
                                            CREATE,
                                            $member,
                                            $partner['Partner']->PartnerId
                                        );
                }
            }
            DB::commit();
            return $this->response;
        } catch (\Exception $e) {
            DB::rollBack();
            throw new \Exception($e->getMessage(), $e->getCode()); //NOSONAR
        }
    }

    /**
     * create or update company name
     * update company only if company
     *
     * @param $companyId, $companyName
     * @return int|bool
     */
    private function createOrUpdateCompany($companyId, $companyName, $client)
    {
        try {
            //if CompanyId is empty means user has requested to create new company
            if (!$companyId && $companyName) {
                //create company
                return CompanyModel::updateOrCreate([
                    'CompanyName' => $companyName
                ], [
                    'ClientId' => $client->ClientId,
                    'CompanyStatus' => ACTIVE
                ])->CompanyId;
            } elseif ($companyId && $companyName) {
                if ($client->ClientId == ADMIN_CLIENT_ID) {
                    CompanyModel::where(['CompanyId' => $companyId])->update([
                        'CompanyName' => $companyName
                    ]);
                } else {
                    //update company
                    CompanyModel::where(['ClientId' => $client->ClientId, 'CompanyId' => $companyId])->update([
                        'CompanyName' => $companyName
                    ]);
                }
                return $companyId;
            }
            return $companyId;
        } catch (\Exception $e) {
            DB::rollBack();
            throw new \Exception($e->getMessage(), $e->getCode()); //NOSONAR
        }
    }

    /**
     * create brand
     */
    private function createBrand($companyId, $client)
    {
        try {
            $company = CompanyModel::find($companyId);
            $companyName = $company->CompanyName;
            if ($company->CompanyStatus !== CompanyModel::DELETED) {
                //find brand
                $brand = Brand::where(['BrandName' => $companyName])->first();
                $brandCreate =  false;

                // if brand exists check if it exists in Company Brand table
                if ($brand) {
                    $compBrand = CompanyBrand::where('BrandId', $brand->BrandId)->first();
                    if (!$compBrand) {
                        DB::rollBack();
                        throw new \Exception(__('message.brand_already_exists', ['name' => $brand->BrandName]), Response::HTTP_UNPROCESSABLE_ENTITY); //NOSONAR
                    }
                    $compBrand = $compBrand->CompanyId;
                    $compName = $companyName;
                    $this->brandId = $brand->BrandId;
                    //if company brand exists and companyid does not matches
                    // means brand has company associated with it
                    // create new brand
                    if ($compBrand && $companyId != $compBrand) {
                        $brandCreate = Brand::create([
                            'ClientId' => $client->ClientId,
                            'BrandStatus' => CompanyModel::ACTIVE,
                            'BrandName' => $compName.'-'.$companyId
                        ]);
                        $this->brandId = $brandCreate->BrandId;
                        $this->brandMapping = true;
                    } elseif (!$compBrand) {
                        $brandCreate = $brand;
                    }
                } else {
                    // here brand does not exists
                    $brandCreate = Brand::create([
                        'ClientId' => $client->ClientId,
                        'BrandStatus' => CompanyModel::ACTIVE,
                        'BrandName' => $companyName
                    ]);
                    //create mapping in clientbranddomain
                    $this->brandMapping = true;
                    $this->brandId = $brandCreate->BrandId;
                }

                if ($brandCreate) {
                    CompanyBrand::create([
                        'CompanyId' => $companyId,
                        'BrandId' => $brandCreate->BrandId
                    ]);
                }
            } else {
                CompanyModel::where('CompanyId', $company->CompanyId)->update(['CompanyStatus' => CompanyModel::ACTIVE]);
                $brandId = CompanyBrand::where('CompanyId', $company->CompanyId)->pluck('BrandId')->toArray();
                Brand::whereIn('BrandId', $brandId)->update(['BrandStatus' => 'Active']);
            }
        } catch (\Exception $e) {
            DB::rollBack();
            throw new \Exception($e->getMessage(), $e->getCode()); //NOSONAR
        }
    }

    /**
     * create or update business url
     *
     * @param array $domains
     * @param int $companyId
     * @param object $client
     */
    private function createBusinessUrl($domains, $companyId, $client)
    {
        try {
            $intDomains = []; // if selected from dropdown
            $stringDomains = []; // if inserted from input
            $domains = array_filter($domains, fn($q) => $q !== null);
            foreach($domains as $domain) {
                if (gettype($domain) !== 'string') {
                    array_push($intDomains, $domain);
                } else {
                    array_push($stringDomains, $domain);
                }
            }
            foreach($stringDomains as $domain) {
                    $companyDomain = CompanyDomain::updateOrCreate([
                        'CompanyDomainName' => trimDomain([$domain])[0]
                    ],[
                        'CompanyDomainStatus' => CompanyDomain::ACTIVE,
                        'ClientIdAddedBy' => $client->ClientId,
                        'CompanyId' => $companyId
                ]);
                array_push($this->partnerDomains, $companyDomain->CompanyDomainId);
            }
            $this->partnerDomains = array_merge($this->partnerDomains, $intDomains);
        } catch (\Exception $e) {
            DB::rollBack();
            throw new \Exception($e->getMessage(), $e->getCode()); //NOSONAR
        }
    }

    /**
     * create parent method to create partner address
     */
    private function createOrUpdateAddress($request, $roleId, $client, $userId)
    {
        try {
            DB::beginTransaction();
            $this->response['Address'] = $this->createOrUpdatePartnerAddress($request, $roleId, $request->CompanyId, $client, $userId)['Address'];
            DB::commit();
            return $this->response;
        } catch (\Exception $e) {
            DB::rollBack();
            throw new \Exception($e->getMessage(), $e->getCode()); //NOSONAR
        }
    }

    /**
     * create partner address in PartnerAddress table
     *
     */
    private function createOrUpdatePartnerAddress($request, $roleId, $companyId, $client, $userId) {
        try {
            return $this->createOrUpdateCompanyAddress($request, $roleId, $companyId, $client, $userId);
        } catch (\Exception $e) {
            DB::rollBack();
            throw new \Exception($e->getMessage(), $e->getCode()); //NOSONAR
        }
    }

    /**
     * create partner addresses
     */
    private function createOrUpdateCompanyAddress($request, $roleId, $companyId, $client, $userId)
    {
        try {
            $addressBookIds = CompanyAddress::where('CompanyId', $companyId);
            $newAddedAddresses = array();
            if (count((array)$request->Addresses)) {
                foreach($request->Addresses as $country => $addresses) {
                    foreach($addresses as $address) {
                        $addressBookIds = $address ? $addressBookIds->pluck('AddressBookId') : $addressBookIds->where('CompanyAddressId', '<>', $address['CompanyAddressId'])->pluck('AddressBookId');
                        $addressBook = AddressBookModel::whereIn('AddressBookId', $addressBookIds)->where([
                            'Country' => $address['Country'],
                            'StreetAddress1'  => $address['StreetAddress1'],
                            'StreetAddress2'  => $address['StreetAddress2'],
                            'City'  => $address['City'],
                            'State' => $address['State'],
                            "Zip" => $address['Zip'],
                            'LocationReference' => '' // cannot keep locationreference null
                        ])->first();

                        $companyAddress = CompanyAddress::find($address['CompanyAddressId']);
                        if ($address['AddressAction'] == 'Add' && $addressBook && !$request->has('Action')){
                            $partnerAddress = PartnerCompanyAddress::where(['PartnerId' => $request->Id, 'CompanyAddressId' => CompanyAddress::where('AddressBookId', $addressBook->AddressBookId)->first()->CompanyAddressId, 'ClientIdAddedBy' => $client->ClientId])
                                                    ->where('Status', '<>', 'Deleted')->first();

                            if ($partnerAddress || ($addressBook->Country != null && $addressBook->StreetAddress1 == null && $addressBook->StreetAddress2 == null && $addressBook->City == null && $addressBook->State == null && $addressBook->Zip == null)) {
                                DB::rollBack();
                                throw new \Exception(__('message.already_exists', ['name' => 'Address']), Response::HTTP_UNPROCESSABLE_ENTITY); //NOSONAR
                            }
                        }
                        if ($address['AddressAction'] == 'Edit' && $addressBook && $addressBook->CompanyAddressId != $address['CompanyAddressId']) {
                            DB::rollBack();
                            throw new \Exception(__('message.already_exists', ['name' => 'Address']), Response::HTTP_UNPROCESSABLE_ENTITY); //NOSONAR
                        }
                        //if address deleted then update its status to active if user choosing same address
                        if ($addressBook) {
                            PartnerCompanyAddress::where('CompanyAddressId', CompanyAddress::where('AddressBookId', $addressBook->AddressBookId)->first()->CompanyAddressId)->update(['Status' => 'Active']);
                        }
                        $companyAddressBook = AddressBookModel::find($companyAddress ? $companyAddress->AddressBookId : null);
                        if ((!$address['CompanyAddressId'] && !$addressBook) ||
                        ($address['AddressAction'] == 'Add' && !$address['CompanyAddressId'] && (!$addressBook || ($addressBook && !$addressBook->AddressBookId))) ||
                        ($address['AddressAction'] == 'Add' && $address['CompanyAddressId'] && ($address['State'] != $companyAddressBook->State || $companyAddressBook->City != $address['City'] || $companyAddressBook->StreetAddress1 != $address['StreetAddress1'] || $companyAddressBook->Country != $address['Country'] || $companyAddressBook->StreetAddress2 != $address['StreetAddress2']))
                        ){
                            $addressBook = AddressBookModel::create([
                                'Country' => $address['Country'],
                                'StreetAddress1'  => $address['StreetAddress1'],
                                'StreetAddress2'  => $address['StreetAddress2'],
                                'City'  => $address['City'],
                                'State' => $address['State'],
                                "Zip" => $address['Zip'],
                                'UserId' => $userId,
                                'LocationReference' => '' // cannot keep locationreference null
                            ]);
                            $addressId = $addressBook->AddressBookId;
                        } elseif ($address['CompanyAddressId'] && $address['AddressAction'] == 'Edit') {
                            $addressId = $companyAddress->AddressBookId;
                            $addressBook = AddressBookModel::where('AddressBookId', $addressId)->update([
                                'Country' => $address['Country'],
                                'StreetAddress1'  => $address['StreetAddress1'],
                                'StreetAddress2'  => $address['StreetAddress2'],
                                'City'  => $address['City'],
                                'State' => $address['State'],
                                "Zip" => $address['Zip'],
                                'LocationReference' => '' // cannot keep locationreference null
                            ]);
                        }
                        $addressId = $addressId ?? $addressBook->AddressBookId ?? $companyAddress->AddressBookId;
                        $companyAddress = CompanyAddress::updateOrCreate([
                            'CompanyId' => $companyId,
                            'AddressBookId' => $addressId,
                            'AddressTypeId' => AddressBookModel::OFFICE_ADR
                        ], [
                            'ClientIdAddedBy' =>  $address['CompanyAddressId'] ? $companyAddress->ClientIdAddedBy : $client->ClientId,
                            'CompanyAddressStatus' => CompanyDomain::ACTIVE,
                            'CreatedBy' => $companyAddress ? $companyAddress->CreatedBy : $userId,
                            'UpdatedBy'  => $userId,
                        ]);

                        if ($roleId == ClientRole::MANUFACTURER && $request->Action == 'Add') {
                            $partner = PartnerDetails::where(['RoleId' => $roleId, 'ClientId' => $client->ClientId, 'CompanyId' => $companyId])->first();
                            if (!$partner || ($partner && $partner->Status == PartnerDetails::ACTIVE)) {
                                $newAddresses = ClientBrandAddress::create([
                                    'BrandId' => $this->brandId,
                                    'ClientId' => $client->ClientId,
                                    'CompanyAddressId' => $address['CompanyAddressId'] ? $address['CompanyAddressId'] : $companyAddress->CompanyAddressId,
                                ]);
                            } else {
                                $newAddresses = new \stdClass;
                                $newAddresses->CompanyAddressId = $address['CompanyAddressId'] ? $address['CompanyAddressId'] : $companyAddress->CompanyAddressId;
                            }
                        } else {
                            if (gettype($companyAddress) == 'string') {
                                $newAddresses = new stdClass;
                                $newAddresses->CompanyAddressId = $companyAddress;
                            } else {
                                $newAddresses = $companyAddress;
                            }
                        }
                        array_push($newAddedAddresses, $newAddresses);
                    }
                }
            } else { //only country selected from top
                if ($client->ClientId != ADMIN_CLIENT_ID) {
                    $companyAddress = CompanyAddress::join('AddressBook as ab', 'ab.AddressBookId', '=', 'CompanyAddress.AddressBookId')
                                ->select('CompanyAddressId', 'StreetAddress1', 'StreetAddress2', 'State', 'City', 'Country', 'Zip', 'ClientIdAddedBy')
                                ->where('CompanyId', $companyId)
                                ->where([
                                    'Country' => $request->Country,
                                    'StreetAddress1'  => null,
                                    'StreetAddress2'  => null,
                                    'City'  => null,
                                    'State' => null,
                                    "Zip" => null,
                                    'LocationReference' => '' // cannot keep locationreference null
                                ])->first();
                    if (!$companyAddress) {
                        $addressBook = AddressBookModel::create([
                            'Country' => $request->Country,
                            'StreetAddress1'  => null,
                            'StreetAddress2'  => null,
                            'City'  => null,
                            'State' => null,
                            "Zip" => null,
                            'UserId' => $userId,
                            'LocationReference' => '' // cannot keep locationreference null
                        ]);

                        $companyAddress = CompanyAddress::create([
                            'CompanyId' => $companyId,
                            'AddressBookId' => $addressBook->AddressBookId,
                            'AddressTypeId' => AddressBookModel::OFFICE_ADR,
                            'ClientIdAddedBy' => $client->ClientId,
                            'CompanyAddressStatus' => CompanyDomain::ACTIVE,
                            'CreatedBy' => $userId,
                            'UpdatedBy'  => $userId,
                        ]);

                        // create address link with brand only if manufacturer role is selected
                        if ($request->ClientRoleId == ClientRole::MANUFACTURER && $this->brandMapping) {
                            ClientBrandAddress::updateOrCreate([
                                'BrandId' => $this->brandId,
                                'ClientId' => $client->ClientId
                            ], [
                                'CompanyAddressId' => $companyAddress->CompanyAddressId,
                            ]);
                        }
                    } else {
                        // create address link only if brand
                        if ($request->ClientRoleId == ClientRole::MANUFACTURER && $this->brandMapping) {
                            ClientBrandAddress::updateOrCreate([
                                'BrandId' => $this->brandId,
                                'ClientId' => $client->ClientId
                            ], [
                                'CompanyAddressId' => $companyAddress->CompanyAddressId,
                            ]);
                        }
                    }

                    array_push($newAddedAddresses, $companyAddress);
                }
            }
            return $newAddedAddresses;
        } catch (\Exception $e) {
            DB::rollBack();
            throw new \Exception($e->getMessage(), $e->getCode()); //NOSONAR
        }
    }

    /**
     * create partner data
     *
     * @param int $companyId
     * @param int $roleId
     * @param object $client
     */
    private function createPartner($companyId, $roleId, $client, $request, $addresses, $userId)
    {
        try {
            if ($request->Id == null) {
                $partner = PartnerDetails::where(['RoleId' => $roleId, 'ClientId' => $client->ClientId, 'CompanyId' => $companyId])->first();
            } else {
                $partner = PartnerDetails::find($request->Id);
            }
            if ($partner) {
                $status = $partner->Status;
            }
            if ($request->Id == null) {
                $partner = PartnerDetails::updateOrCreate([
                    'ClientId' => $client->ClientId,
                    'RoleId' => $roleId,
                    'CompanyId' => $companyId
                ], [
                    'Status' => PartnerDetails::ACTIVE
                ]);
            }
            $responseAddresses = array();
            foreach($addresses as $address) {
                $partnerAddress = PartnerCompanyAddress::where(['PartnerId' => $partner->PartnerId, 'CompanyAddressId' => $address->CompanyAddressId, 'ClientIdAddedBy' => $client->ClientId])->first();
                if (!$partnerAddress) {
                     $partnerAddress = PartnerCompanyAddress::updateOrCreate(
                        ['PartnerId' => $partner->PartnerId,'CompanyAddressId' => $address->CompanyAddressId, 'ClientIdAddedBy' => $client->ClientId],
                        ['CreatedBy' => $userId, 'UpdatedBy' => $userId]
                    );
                }
                array_push($responseAddresses, $partnerAddress);
            }
            $this->response['PartnerCompanyAddress'] = $responseAddresses;
            $this->response['Partner'] = $partner;
            $partnerDomains = array();
            foreach($this->partnerDomains as $domain) {
                $partnerDomainData = PartnerDomain::updateOrCreate([
                    'PartnerId' => $request->Action == 'Add' ? $partner->PartnerId : $request->Id,
                    'CompanyDomainId' => $domain
                ],[
                    'Status' => 'Active',
                    'UpdatedAt' => Carbon::now('UTC')
                ]);
                if ($this->brandMapping) {
                    ClientBrandDomain::create([
                        'BrandId' => $this->brandId,
                        'ClientId' => $client->ClientId,
                        'CompanyDomainId' => $domain,
                    ]);
                }
                array_push($partnerDomains, array('PartnerDomainId' => gettype($partnerDomainData) == 'string' ? $partnerDomainData : $partnerDomainData->PartnerDomainId, 'CompanyDomainId' => $domain));
            }
            $domainsToBeDel = PartnerDomain::join('CompanyDomain as cd', 'cd.CompanyDomainId', '=', 'PartnerDomain.CompanyDomainId')
                                                ->where('PartnerId', $request->Id)->whereNotIn('cd.CompanyDomainId', $this->partnerDomains)
                                                ->pluck('cd.CompanyDomainName')->toArray();
            $contactEmail = PartnerContact::join('CompanyContact as cci', 'cci.CompanyContactId', '=', 'PartnerContact.CompanyContactId')
                                ->where('PartnerId', $request->Id)
                                ->where('PartnerContact.Status', '<>', 'Deleted')
                                ->pluck('ContactEmail')->toArray();
            //address delete
            PartnerCompanyAddress::whereIn('PartnerCompanyAddressId', $request->RemovePartnerCompanyAddressId)->update(['Status' => 'Deleted']);
            //contact delete
            PartnerContact::whereIn('PartnerContactId', $request->RemovePartnerContactId)->update(['Status' => 'Deleted']);
            foreach($domainsToBeDel as $domain) {
                foreach($contactEmail as $email) {
                    if (str_ends_with($email, $domain)) {
                        throw new \Exception(__('message.cannot_remove', ['name' => $domain]), Response::HTTP_UNPROCESSABLE_ENTITY); //NOSONAR
                    }
                }
            }
            PartnerDomain::where('PartnerId', $request->Id)->whereNotIn('CompanyDomainId', $this->partnerDomains)->update(['Status' => 'Deleted']);
            $this->response['Domains'] = $partnerDomains;
            $this->response['OldStatus'] = isset($status) ? $status : null;
            return $this->response;
        } catch (\Exception $e) {
            DB::rollBack();
            throw new \Exception($e->getMessage(), (int)$e->getCode()); //NOSONAR
        }
    }

    /**
     * main method to call createOrUpdateContact
     */
    private function createOrUpdatePartnerContact($request, $client, $userId)
    {
        try {
            DB::beginTransaction();
            $replicateRequestData = $request->all();
            $replicateRequestData['OldStatus'] = PartnerDetails::ACTIVE;
            $request->merge(['Contacts' => [$replicateRequestData]]);
            $data = $this->createOrUpdateContact($request, $client, $request->CompanyId);
            DB::commit();
            return $data;
        } catch (\Exception $e) {
            DB::rollBack();
            throw new \Exception($e->getMessage(), $e->getCode()); //NOSONAR
        }
    }
    /**
     * create contact
     */
    private function createOrUpdateContact($request, $client, $companyId)
    {
        try {
            $partnerAddedContact = array();
            $partnerContact = [];
            foreach($request->Contacts as $contact) {
                if ($contact['CompanyContactId'] && $contact['Action'] == 'Add')
                {
                    $partnerContact = PartnerContact::where(['PartnerId' => $request->PartnerId, 'CompanyContactId' => $contact['CompanyContactId']])->first();
                    if ($partnerContact) {
                        $cont = CompanyContact::find($contact['CompanyContactId']);
                        if ($cont && $cont->ContactEmail == $contact['ContactEmail']) {
                            if ($partnerContact->Status == 'Active' && $request->OldStatus == PartnerDetails::ACTIVE) {
                                DB::rollBack();
                                throw new \Exception(__('message.contact_exists'), Response::HTTP_UNPROCESSABLE_ENTITY); //NOSONAR
                            } else {
                                $partnerContact->update(['Status' => 'Active']);
                            }
                        } else {
                            $companyContactId = CompanyContact::create([
                                'CompanyId' => $companyId,
                                'ContactEmail' => $contact['ContactEmail'],
                                'ContactName' => $contact['ContactName'],
                                'ContactPhone' => str_replace([' ', '-'], '', substr($contact['ContactPhone'], strpos($contact['ContactPhone'], ' ')+1, strlen($contact['ContactPhone'])-1)),
                                'CountryIso' => $contact['CountryIso'],
                                'ClientIdAddedBy' => $client->ClientId
                            ]);

                            $partnerContact = PartnerContact::updateOrCreate([
                                'PartnerId' => $request->PartnerId,
                                'CompanyContactId' => $companyContactId->CompanyContactId
                            ]);
                            $this->response['ContactLocation'] = $this->partnerContactLocation($contact['LocationTypeId'], $request->PartnerId, gettype($partnerContact) == 'string' ? $partnerContact : $partnerContact->PartnerContactId, array_key_exists('RemoveLocationTypeIds', $contact) ? $contact['RemoveLocationTypeIds'] : [], $contact['AllLocation']);
                            $this->response['Contact'] = $partnerContact;
                        }
                    } else {
                        $partnerContact = PartnerContact::create([
                            'PartnerId' => $request->PartnerId,
                            'CompanyContactId' => $contact['CompanyContactId'],
                            'CreatedAt' => Carbon::now('UTC'),
                            'UpdatedAt' => Carbon::now('UTC')
                        ]);
                        $this->response['ContactLocation'] = $this->partnerContactLocation($contact['LocationTypeId'], $request->PartnerId, $partnerContact->PartnerContactId, array_key_exists('RemoveLocationTypeIds', $contact) ? $contact['RemoveLocationTypeIds'] : [], $contact['AllLocation']);
                        $this->response['Contact'] = $partnerContact;
                    }
                } else {
                    $companyContact = CompanyContact::where('ContactEmail', $contact['ContactEmail'])->where('CompanyContactId', '<>', $contact['CompanyContactId'])->pluck('CompanyContactId')->toArray();
                    if (count($companyContact) > 0 && $contact['CompanyContactId']) {
                        DB::rollBack();
                        throw new \Exception(__('message.contact_exists'), Response::HTTP_UNPROCESSABLE_ENTITY); //NOSONAR
                    } else {
                        if ($contact['CompanyContactId']) {
                            $companyContactId = CompanyContact::updateOrCreate([
                                'CompanyContactId' => $contact['CompanyContactId'],
                                'CompanyId' => $companyId
                            ],[
                                'ContactEmail' => $contact['ContactEmail'],
                                'ContactName' => $contact['ContactName'],
                                'ContactPhone' => str_replace([' ', '-'], '', substr($contact['ContactPhone'], strpos($contact['ContactPhone'], ' ')+1, strlen($contact['ContactPhone'])-1)),
                                'CountryIso' => $contact['CountryIso'],
                                'ClientIdAddedBy' => $client->ClientId,

                            ]);
                        } else {
                            $companyContactId = CompanyContact::firstOrCreate([
                                'ContactEmail' => $contact['ContactEmail']
                            ], [
                                'ContactName' => $contact['ContactName'],
                                'ContactPhone' => str_replace([' ', '-'], '', substr($contact['ContactPhone'], strpos($contact['ContactPhone'], ' ')+1, strlen($contact['ContactPhone'])-1)),
                                'CountryIso' => $contact['CountryIso'],
                                'ClientIdAddedBy' => $client->ClientId,
                                'CompanyId' => $companyId
                            ]);
                        }

                        $contactExists = PartnerContact::where([
                            'PartnerId' => $request->PartnerId,
                            'CompanyContactId' => gettype($companyContactId) == 'string' ? $companyContactId : $companyContactId->CompanyContactId
                        ])->first();

                        if ($contactExists && $request->OldStatus == PartnerDetails::ACTIVE) {
                            DB::rollBack();
                            throw new \Exception(__('message.contact_exists'), Response::HTTP_UNPROCESSABLE_ENTITY); //NOSONAR
                        }

                        $partnerContact = PartnerContact::updateOrCreate([
                            'PartnerId' => $request->PartnerId,
                            'CompanyContactId' => gettype($companyContactId) == 'string' ? $companyContactId : $companyContactId->CompanyContactId
                        ],[
                            'Status' => PartnerDetails::ACTIVE
                        ]);
                        $this->response['ContactLocation'] = $this->partnerContactLocation($contact['LocationTypeId'], $request->PartnerId, gettype($partnerContact) == 'string' ? $partnerContact : $partnerContact->PartnerContactId, array_key_exists('RemoveLocationTypeIds', $contact) ? $contact['RemoveLocationTypeIds'] : [], $contact['AllLocation']);
                        $this->response['Contact'] = $partnerContact;
                    }
                }
                array_push($partnerAddedContact, $this->response);
            }
            return $partnerContact;
        } catch (\Exception $e) {
            DB::rollBack();
            throw new \Exception($e->getMessage(), $e->getCode()); //NOSONAR
        }
    }

    /**
     * create partner contact location
     */
    private function partnerContactLocation($locationIds, $partnerId, $partnerContactId, $removeIds, $allLocation)
    {
        try {
            if (count($removeIds) > 0) {
                PartnerContactLocation::whereIn('LocationTypeId', $removeIds)->where('PartnerContactId', $partnerContactId)->update(['Status' => 'Deleted']);
            }
            if ($allLocation) {
                PartnerContactLocation::where(['PartnerContactId' => $partnerContactId])->update(['Status' => 'Deleted']);
                $locationToBeInserted = PartnerContactLocation::updateOrCreate([
                    'PartnerId' => $partnerId,
                    'PartnerContactId' => $partnerContactId,
                    'LocationTypeId' => 0
                ], [
                    'Status' => 'Active'
                ]);
            } else {
                PartnerContactLocation::updateOrCreate([
                    'PartnerId' => $partnerId,
                    'PartnerContactId' => $partnerContactId,
                    'LocationTypeId' => 0
                ], [
                    'Status' => 'Deleted'
                ]);
                PartnerContactLocation::whereIn('LocationTypeId', $locationIds)->where(['PartnerContactId' => $partnerContactId, 'Status' => 'Deleted'])->update(['Status' => 'Active']);
                $partnerContactLocations = PartnerContactLocation::whereIn('LocationTypeId', $locationIds)->where(['PartnerContactId' => $partnerContactId])->pluck('LocationTypeId')->toArray();
                $locations = array_diff($locationIds, $partnerContactLocations);

                $locationToBeInserted = array();
                foreach($locations as $location) {
                    $data = PartnerContactLocation::create([
                        'PartnerId' => $partnerId,
                        'PartnerContactId' => $partnerContactId,
                        'LocationTypeId' => $location
                    ]);
                    array_push($locationToBeInserted, array('PartnerContactLocationId' => $data->PartnerContactLocationId, 'PartnerContactId' => $partnerContactId, 'LocationTypeId' => $location));
                }
            }
            return $locationToBeInserted;
        } catch (\Exception $e) {
            DB::rollBack();
            throw new \Exception($e->getMessage(), $e->getCode()); //NOSONAR
        }
    }

    /**
     * check if partner contact can be deleted
     */
    private function checkContactCanBeDel($request) {
        try {
            $email = CompanyContact::where('CompanyContactId', $request->CompanyContactId)->first()->ContactEmail;
            $contractContactEmail = UserInviteEmail::join('Contract as c', 'c.ContractId', '=', 'UserInviteEmails.ContractId')
                                            ->where('c.ClientIdFrom', auth('api')->user()->userClientLink->ClientId)
                                            ->select('UserInviteEmails.Email')->pluck('Email')->toArray();
            if ($contractContactEmail && in_array($email, $contractContactEmail)) {
                return false;
            }
            return true;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * get partner
     *
     */
    private function getPartner($req, $clientId)
    {
        try {
            if (!$req->Export) {
                $req->merge(['loggedInClient' => $clientId]);
            }
            return PartnerView::where('PartnerId', $req->PartnerId)
                ->select('CompanyId', 'CompanyName', 'PartnerId', 'CompanyRoleId', 'ClientId')
                ->first();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    //get business urls dropdown
    private function getBusinessUrls($req, $clientId)
    {
        try {
            return DB::table('v_CompanyDomain')->select('CompanyDomainId', 'CompanyId', 'CompanyDomainName')
                ->where('CompanyId', $req->CompanyId)
                ->when((!property_exists($req, 'Export') || (property_exists($req, 'Export') && !$req->Export)) && $req->SearchInput != '' && !is_null($req->SearchInput), fn($q) => $q->where('CompanyDomainName', 'like', "%{$req->SearchInput}%"))
                ->limit(20)
                ->get();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    //get countries data
    private function getCountries($req)
    {
        try {
            $savedCountries = CompanyAddress::join('AddressBook as ab', 'ab.AddressBookId', '=', 'CompanyAddress.AddressBookId')
                                            ->where('CompanyId', $req->CompanyId)
                                            ->when($req->filled('SearchInput'), fn($q) => $q->where('Country', 'like', "%{$req->SearchInput}%"))
                                            ->selectRaw('Country as CountryName, min(CompanyAddress.CompanyAddressId) as CompanyAddressId')->groupByRaw('1')->get()->toArray();
            if (count($savedCountries) > 0) {
                return $savedCountries;
            } else {
                return Countries::selectRaw('CountryName, null as CompanyAddressId')->get()->toArray();
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    //get business names dropdown
    private function getBusinessNames($req)
    {
        try {
            return CompanyView::select('CompanyId', 'CompanyName')
                ->when($req->filled('SearchInput'), fn($q) => $q->where('CompanyName', 'like', "{$req->SearchInput}%"))
                ->whereIn('CompanyStatus', ['Active', 'Invited'])
                ->orderBy('CompanyName', 'asc')
                ->limit(40)
                ->get();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * method to delete contact
     */
    private function deleteContact($request) {
        try {
            return PartnerContact::where('PartnerContactId', $request->PartnerContactId)->update(['Status' => 'Deleted']);
        } catch (\Exception $e) {
            DB::rollBack();
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * method to delete address
     */
    private function deleteAddress($request) {
        try {
            return PartnerCompanyAddress::where('PartnerCompanyAddressId', $request->PartnerCompanyAddressId)->update(['Status' => 'Deleted']);
        } catch (\Exception $e) {
            DB::rollBack();
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    //get address list dropdown
    private function getAddressList($req)
    {
        try {
            return DB::table('v_CompanyAddress')->selectRaw('CompanyAddressId, CompanyId, AddressBookId, StreetAddress1, StreetAddress2, City, State, Zip,Country, concat(if (StreetAddress1 is null, "", concat(StreetAddress1, " ")),if (StreetAddress2 is null, "", concat(StreetAddress2, " ")), ifnull(City, ""), " ", ifnull(State, ""), " ", ifnull(Zip, ""), " ", Country) as Address')
                ->where(['CompanyId' => $req->CompanyId, 'Country' => $req->Country])
                //->where(fn($q) => $q->whereNotNull('City')->orWhereNotNull('State')->orWhereNotNull('StreetAddress1')->orWhereNotNull('Zip'))
                ->where('AddressTypeId', AddressBookModel::OFFICE_ADR)
                ->when($req->SearchInput != '' && !is_null($req->SearchInput), fn($q) => $q->where('Address', 'like', "%{$req->SearchInput}%"))
                ->limit(40)
                ->get();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    //get added addresses
    private function getAddedAddressList($req, $client, $userId)
    {
        try {
            $role = $userId ? UserRoleLink::where('UserId', $userId)->first()->RoleId : UserRoleLink::where('UserId', auth('api')->user()->userCLientLink->UserId)->first()->RoleId;
            $permission = ClientUserModulePermission::where(['UserRoleId' => $role, 'ModulePermissionId' => ClientUserModulePermission::PARTNER])->first();
            return PartnerCompanyAddress::join('CompanyAddress as ca', 'ca.CompanyAddressId', '=', 'PartnerCompanyAddress.CompanyAddressId')
            ->join('AddressBook as ab', 'ab.AddressBookId', '=', 'ca.AddressBookId')
            ->when(!empty($req->SearchInput), fn($q) => $q->where('ab.Country', $req->SearchInput))
            ->where('PartnerId', $req->PartnerId)
            ->when($client->ClientId != ADMIN_CLIENT_ID || !$permission || ($permission && $permission->Access != ClientUserModulePermission::ACTION), fn($q) => $q->where('PartnerCompanyAddress.ClientIdAddedBy', $client->ClientId)) // if admin has created address for some other client partner then dont show address as card in partner
            ->where('PartnerCompanyAddress.Status', '<>', 'Deleted')
            ->orderByDesc('ab.UpdatedAt')
            ->paginate(PartnerView::PAGE_COUNT);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    //get added addresses
    private function getAddedContactList($req)
    {
        try {
            $partnerContact = PartnerContact::join('CompanyContact as cc', 'cc.CompanyContactId', '=', 'PartnerContact.CompanyContactId')
                                            ->where('PartnerId', $req->PartnerId)
                                            ->where('PartnerContact.Status', '<>', 'Deleted');
            return property_exists($req , 'Export') && $req->Export ? $partnerContact->get() : $partnerContact->paginate(PartnerView::PAGE_COUNT);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    //get contacts list dropdown
    private function getContactList($req, $clientId)
    {
        try {
            return CompanyContact::select('CountryIso', 'ContactName', 'ContactEmail', 'ContactPhone', 'CompanyContactId')
                ->where('CompanyId', $req->CompanyId)
                ->whereIn('ClientIdAddedBy', [$clientId, UserRole::ADMIN])
                ->when($req->filled('SearchInput'), function ($q) use ($req) {
                    $q->where(function ($q) use ($req) {
                        $q->where('ContactName', 'like', "%{$req->SearchInput}%")
                            ->orWhere('ContactEmail', 'like', "%{$req->SearchInput}%");
                    });
                })->limit(40)
                ->get();
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    //get locations list dropdown
    public function getLocationList($req, $clientId, $checkAllIdsPresent = false)
    {
        try {
            $res = DB::table('v_Clientlocation_All')->select('LocationTypeName', 'LocationTypeId')
                ->whereIn('ClientId', [$clientId, UserRole::ADMIN])
                ->where('LocationTypeStatus', LocationType::ACTIVE)
                ->orderBy('LocationTypeName', 'ASC')
                ->when($req->filled('SearchInput'), fn($q) => $q->where('LocationTypeName', 'like', "%{$req->SearchInput}%"))
                ->distinct();
            if ($checkAllIdsPresent) {
                $res = $res->get();
            } else {
                $res = $res->limit(20)->get();
            }
            return $res;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    private function getPartnerView($clientId) {
        try {
            return DB::table('Partner as p')
                ->join('Client as c', 'c.ClientId', '=', 'p.ClientId')
                ->join('ClientRole as cr1', 'cr1.ClientRoleId', '=', 'c.RoleId')
                ->join('Company as com', 'com.CompanyId', '=', 'p.CompanyId')
                ->join('ClientRole as cr2', 'cr2.ClientRoleId', '=', 'p.RoleId')
                ->leftJoin('PartnerDomain as pdo', 'pdo.PartnerId', '=', 'p.PartnerId')
                ->leftJoin('CompanyDomain as cd', 'cd.CompanyDomainId', '=', 'pdo.CompanyDomainId')
                ->selectRaw(
                    "p.PartnerId as PartnerId,
                    p.ClientId as ClientId,
                    cr1.ClientRoleId as ClientRoleId,
                    cr1.ClientRoleName as ClientRoleName,
                    p.CompanyId as CompanyId,
                    com.CompanyName as CompanyName,
                    (CASE
                        WHEN p.RoleId = 1 THEN (
                            SELECT COUNT(DISTINCT cit.ContractItemTechId)
                            FROM Contract as co
                            JOIN ContractType as ct ON ct.ContractTypeId = co.ContractTypeId
                            JOIN ContractItemTech as cit ON cit.ContractId = co.ContractId
                            WHERE co.CompanyIdFrom = p.CompanyId
                                AND co.ContractStatusId IN (1, 7, 8, 10)
                        )
                        WHEN p.RoleId = 2 THEN (
                            SELECT COUNT(DISTINCT it.ItemTechId)
                            FROM ItemTech as it
                            JOIN CompanyBrand as cb ON it.BrandId = cb.BrandId
                            JOIN LifeCycleStatus as ls ON ls.LifeCycleStatusId = it.LifeCycleStatusId
                            WHERE it.ClientId = p.ClientId
                                AND it.ItemTechStatus = 'Active'
                                AND cb.CompanyId = p.CompanyId
                                AND ls.LifeCycleStatusName NOT IN ('Disposed', 'Cancelled')
                                AND it.ClientId = {$clientId}
                        )
                        WHEN p.RoleId = 3 THEN (
                            SELECT COUNT(DISTINCT it.ItemTechId)
                            FROM ItemTech as it
                            JOIN LifeCycleStatus as ls ON ls.LifeCycleStatusId = it.LifeCycleStatusId
                            WHERE it.ClientId = p.ClientId
                                AND it.ItemTechStatus = 'Active'
                                AND it.SupplierId = p.CompanyId
                                AND ls.LifeCycleStatusName NOT IN ('Disposed', 'Cancelled')
                                AND it.ClientId = {$clientId}
                        )
                        WHEN p.RoleId = 4 THEN (
                            SELECT COUNT(DISTINCT it.ItemTechId)
                            FROM ItemTech as it
                            JOIN LifeCycleStatus as ls ON ls.LifeCycleStatusId = it.LifeCycleStatusId
                            WHERE it.ClientId = p.ClientId
                                AND it.ItemTechStatus = 'Active'
                                AND it.SupportPartnerId = p.CompanyId
                                AND ls.LifeCycleStatusName NOT IN ('Disposed', 'Cancelled')
                                AND it.ClientId = {$clientId}
                        )
                    END) as Technology,
                    p.RoleId as CompanyRoleId,
                    cr2.ClientRoleName as CompanyRoleName,
                    pdo.CompanyDomainId as CompanyDomainId,
                    cd.CompanyDomainName as CompanyDomainName,
                    p.CreatedAt as CreatedAt,
                    p.Status as PartnerStatus"
                )
                ->whereIn('p.Status', ['Active', 'Inactive'])
                ->where('p.ClientId', $clientId);
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }
    // Get Partners List:-
    public function getPartnersList($req, $clientId, $user = null)
    {
        try {
            $role = $user ? UserRoleLink::where('UserId', $user->UserId)->first()->RoleId : UserRoleLink::where('UserId', auth('api')->user()->userCLientLink->UserId)->first()->RoleId;
            $permission = ClientUserModulePermission::where(['UserRoleId' => $role, 'ModulePermissionId' => ClientUserModulePermission::PARTNER])->first();
            // Listing Sorting:-
            // Default Sorting will be based on CreatedAt:-
            $orderByColumn = 'CreatedAt';
            $orderByValue = 'desc';
            // Switch case for Sorting as there will be multiple columns:-
            switch ($req->Sort) {
                case $req->Sort['BusinessName'] == "asc" || $req->Sort['BusinessName'] == "desc":
                    $orderByColumn = 'CompanyName';
                    $orderByValue = $req->Sort['BusinessName'];
                    break;
                case $req->Sort['Type'] == "asc" || $req->Sort['Type'] == "desc":
                    $orderByColumn = 'CompanyRoleName';
                    $orderByValue = $req->Sort['Type'];
                    break;
                case $req->Sort['Technology'] == "asc" || $req->Sort['Technology'] == "desc":
                    $orderByColumn = 'Technology';
                    $orderByValue = $req->Sort['Technology'];
                    break;
                case $req->Sort['AddedOn'] == "asc" || $req->Sort['AddedOn'] == "desc":
                    $orderByColumn = 'CreatedAt';
                    $orderByValue = $req->Sort['AddedOn'];
                    break;
                case $req->Sort['Status'] == "asc" || $req->Sort['Status'] == "desc":
                    $orderByColumn = 'CompanyStatus';
                    $orderByValue = $req->Sort['Status'];
                    break;
            }
            DB::enableQueryLog();
            $res = DB::table($this->getPartnerView($clientId), 'v_Partner')
            ->when($clientId != ADMIN_CLIENT_ID || !$permission || ($permission && $permission->Access != ClientUserModulePermission::ACTION),
                    fn($q) => $q->selectRaw('distinct(v_Partner.PartnerId),v_Partner.CompanyId,v_Partner.CompanyName,
                    v_Partner.CompanyRoleId,v_Partner.CompanyRoleName,v_Partner.PartnerStatus as CompanyStatus,
                    v_Partner.ClientId,v_Partner.CreatedAt,v_Partner.Technology as Technology'),
                    fn($q) => $q->selectRaw('max(v_Partner.PartnerId) as PartnerId,v_Partner.CompanyId,v_Partner.CompanyName,
                    v_Partner.CompanyRoleId,v_Partner.CompanyRoleName,cc.CompanyStatus,
                    max(v_Partner.ClientId) as ClientId,max(v_Partner.CreatedAt) as CreatedAt,max(v_Partner.Technology) as Technology')
                    ->join('Company as cc', 'cc.CompanyId','v_Partner.CompanyId'))
                ->when($clientId != ADMIN_CLIENT_ID || !$permission || ($permission && $permission->Access != ClientUserModulePermission::ACTION), fn($q) => $q->where('v_Partner.ClientId', $clientId))
                ->when(!empty($req->Status) && ($clientId != ADMIN_CLIENT_ID || !$permission || ($permission && $permission->Access != ClientUserModulePermission::ACTION)) , fn($q) => $q->whereIn('PartnerStatus', $req->Status))
                ->when(!empty($req->Status) && ($clientId == ADMIN_CLIENT_ID || ($permission && $permission->Access == ClientUserModulePermission::ACTION)) , fn($q) => $q->whereIn('CompanyStatus', $req->Status))
                ->when(!empty($req->SearchInput), fn($q) =>
                            $q->where('v_Partner.CompanyName', 'like', "%{$req->SearchInput}%"))
                ->when(count($req->Role) > 0, fn($q) => $q->whereIn('CompanyRoleName', $req->Role))
                ->when($req->IncompleteAddress, function($q) {
                    $q->join('PartnerCompanyAddress', 'v_Partner.PartnerId', '=', 'PartnerCompanyAddress.PartnerId')
                        ->join('CompanyAddress', 'PartnerCompanyAddress.CompanyAddressId', '=','CompanyAddress.CompanyAddressId')
                        ->join('AddressBook', 'AddressBook.AddressBookId', '=', 'CompanyAddress.AddressBookId')
                        ->whereRaw('(`AddressBook`.StreetAddress1 is null OR `AddressBook`.City is null
                         OR `AddressBook`.State is null OR `AddressBook`.Country is null
                         OR `AddressBook`.Zip is null)')
                        ->where('PartnerCompanyAddress.Status', 'Active');
                })
                ->when(count($req->LocationId) > 0, function ($q) use ($req) {
                    $partners = DB::table('PartnerContactLocation')
                                ->where(fn($q) => $q->whereIn('LocationTypeId', $req->LocationId)->orWhere('LocationTypeId', LocationType::ALLLOCATION))
                                ->where('Status', '<>', 'Deleted')
                                ->pluck('PartnerId');
                        $q->whereIn('v_Partner.PartnerId', $partners);
                })->orderBy($orderByColumn, $orderByValue)
                ->when($req->Nocontact, function($q) use ($req) {
                    $q->selectRaw('count(PartnerContact.PartnerContactId) as contactCount')
                    ->when(!$req->Missingphone, fn($q) => $q->leftJoin('PartnerContact','PartnerContact.PartnerId', '=', 'v_Partner.PartnerId'));

                })->when($req->Missingphone , function($q){
                    $q->join('PartnerContact','PartnerContact.PartnerId', '=', 'v_Partner.PartnerId')
                        ->join('CompanyContact', 'CompanyContact.CompanyContactId', '=', 'PartnerContact.CompanyContactId')
                        ->where(fn($q) => $q->where('CompanyContact.ContactPhone','')->orWhereNull('CompanyContact.ContactPhone'))
                        ->where('PartnerContact.Status', '<>',PartnerDetails::DELETED);
                })
                ->when($clientId != ADMIN_CLIENT_ID || !$permission || ($permission && $permission->Access != ClientUserModulePermission::ACTION), fn($q) => $q->groupByRaw('1,2,3,4,5,6,7,8'), fn($q) => $q->groupByRaw('2,3,4,5,6'))
                ->when($req->Nocontact, fn($q)=> $q->having('contactCount', '<', 1 ));
                $res = property_exists($req, 'Export') && $req->Export ? $res->get() : $res->paginate($req->PerPage ? $req->PerPage : User::PAGE_COUNT_10);
                if (!property_exists($req, 'Export') || (property_exists($req, 'Export') && !$req->Export)) $res->getCollection();
            return $res;
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * delete/activate/deactivate partner
     * delete only if it has no tech or contract associated
     */
    public function deleteActivateDeactivate($req, $userClientLink) {
        try {
            // if ($req->Type == 'Deleted') {

            // } else {
            //     return PartnerDetails::where('PartnerId', $req->PartnerId)->update(['Status' => $req->Type]);
            // }
            $loggedInUser = auth('api')->user();
            $partner = PartnerDetails::find($req->PartnerId);
            $contractsCount = $this->findContracts($partner->RoleId, $partner->CompanyId, $userClientLink);
            $techsCount = $this->findTechs($partner->RoleId, $partner->CompanyId, $userClientLink);
            $partnerCount = PartnerDetails::where(['CompanyId' => $partner->CompanyId, 'ClientId' => $partner->ClientId, 'Status' => ACTIVE])->get()->count();

            if ($contractsCount > 0 || $techsCount > 0) {
                return;
            } else {
                if ($partnerCount == 1) {
                    $companyWithOtherPartner = PartnerDetails::where(['CompanyId' => $partner->CompanyId])->where('ClientId', '<>', $userClientLink->ClientId)->get()->count();
                    if (!$companyWithOtherPartner) {
                        CompanyModel::where(['CompanyId' => $partner->CompanyId, 'ClientId' => $userClientLink->ClientId])->update(['CompanyStatus' => $req->Type]);
                        PartnerDomain::where('PartnerId', $req->PartnerId)->update(['Status' => $req->Type]);
                        CompanyDomain::where(['CompanyId' => $partner->CompanyId, 'ClientIdAddedBy' => $userClientLink->ClientId])->update(['CompanyDomainStatus' => $req->Type]);
                    }
                    if ($partner->RoleId == ClientRole::MANUFACTURER) {
                        $brands = CompanyBrand::where('CompanyId', $partner->CompanyId)->pluck('BrandId')->toArray();
                        Brand::whereIn('BrandId', $brands)->where('ClientId', $userClientLink->ClientId)->update(['BrandStatus' => $req->Type]);
                    }
                }
                $partnerId = $partner->PartnerId;
                $teamMembers = findTeamMembers($loggedInUser->UserClientLink->ClientId, $loggedInUser->UserId, ACTIVE);
                foreach($teamMembers as $member) {
                    ExportFiles::dispatch(PARTNER_LISTING, [], $loggedInUser, CREATE, $member, $partnerId);
                }
                return PartnerDetails::where('PartnerId', $req->PartnerId)->update(['Status' => $req->Type]);
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * find contracts and check if there is any active contract
     * fetch data from Contract, ContractType,
     */
    public function findContracts($partnerRole, $companyId, $userClientLink) {
        try {
            $contractTypeId = \DB::table('ContractType')
                    ->where(['ClientRoleIdFrom' => $userClientLink->userClient->RoleId, 'ClientRoleIdTo' => $partnerRole])
                    ->first()->ContractTypeId;
            return Contract::where(['CompanyIdTo' => $companyId, 'ContractTypeId' => $contractTypeId])
                    ->whereIn('ContractStatusId', [Contract::ACTIVE, Contract::ACCEPTED, Contract::CANCEL_REQUEST])
                    ->where('ClientIdFrom', $userClientLink->ClientId)
                    ->get()->count();
        } catch(\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * find techs and check if there is any active tech associated with partner
     * fetch data from ItemTech, CompanyBrand, Company
     */
    public function findTechs($partnerRole, $companyId) {
        try {
            $techStatusId = DB::table('LifeCycleStatus')
                    ->whereIn('LifeCycleStatusName', ['Inative', 'Deleted', 'Pending Inactive', 'Disposed'])
                    ->pluck('LifeCycleStatusId')->toArray();
            $itemTech = ItemTech::where('ClientId', auth('api')->user()->userClientLink->ClientId)->where('ItemTechStatus', '<>', ItemTech::DELETED);
            if ($partnerRole == ClientRole::MANUFACTURER) {
                $brands = CompanyModel::with('brands')->where('CompanyId', $companyId)->get()->pluck('brands')->toArray();
                return $itemTech->whereIn('BrandId', array_map(fn($el) => $el['BrandId'], $brands[0]))->whereNotIn('LifeCycleStatusId', $techStatusId)->get()->count();
            } elseif ($partnerRole == ClientRole::SUPPLIER) {
                return $itemTech->where('SupplierId', $companyId)->whereNotIn('LifeCycleStatusId', $techStatusId)->get()->count();
            } elseif ($partnerRole == ClientRole::SUPPORTPARTNER){
                return $itemTech->where('SupportPartnerId', $companyId)->whereNotIn('LifeCycleStatusId', $techStatusId)->get()->count();
            }
        } catch(\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    public function partnerDetailExport($request)
    {
        try {
            broadcast(new ExportFiles(PARTNER, (object)$request->all(), auth('api')->user()));
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage()); //NOSONAR
        }
    }

    /**
     * Export partner listing job dispatch
     */
    public function partnerListExport($request)
    {
        try {
            broadcast(new ExportFiles(PARTNER_LISTING, (object)$request->all(), auth('api')->user()));
        } catch (\Exception $th) {
            throw new \Exception($th->getMessage()); //NOSONAR
        }
    }

    public function createPartnerByAPI($request) {
        try {
            return $this->validateAndUpload($request);
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY); //NOSONAR
        }
    }

    private function validateAndUpload($request) {
        try {
            $validationError = [];
            $uploadRequestData = [];

            // Validate and get client info
            $clientValidation = $this->validateClient($request);
            $validationError = array_merge($validationError, $clientValidation['errors']);
            $clientId = $clientValidation['clientId'] ?? null;
            $userClient = $clientValidation['userClient'] ?? null;
            $userId = $clientValidation['userId'] ?? null;

            // Validate and get partner type
            $partnerTypeValidation = $this->validatePartnerType($request);
            $validationError = array_merge($validationError, $partnerTypeValidation['errors']);
            $clientRoleId = $partnerTypeValidation['clientRoleId'] ?? null;
            if (isset($partnerTypeValidation['clientRoleId'])) {
                $uploadRequestData['ClientRoleId'] = $partnerTypeValidation['clientRoleId'];
            }

            // Validate and get partner company
            $partnerCompanyValidation = $this->validatePartnerCompany($request, $clientRoleId, $clientId);
            $validationError = array_merge($validationError, $partnerCompanyValidation['errors']);
            $partnerCompanyId = $partnerCompanyValidation['partnerCompanyId'] ?? null;
            if (isset($partnerCompanyValidation['companyId'])) {
                $uploadRequestData['CompanyId'] = $partnerCompanyValidation['companyId'];
            }
            if (isset($partnerCompanyValidation['companyName'])) {
                $uploadRequestData['CompanyName'] = $partnerCompanyValidation['companyName'];
            }

            // Validate business URL
            $businessUrlValidation = $this->validateBusinessUrl($request, $partnerCompanyId);
            $validationError = array_merge($validationError, $businessUrlValidation['errors']);
            $cleanedDomain = $businessUrlValidation['cleanedDomain'] ?? null;
            if (isset($businessUrlValidation['businessUrl'])) {
                $uploadRequestData['BusinessUrl'] = $businessUrlValidation['businessUrl'];
            }

            // Validate country
            $countryValidation = $this->validateCountry($request);
            $validationError = array_merge($validationError, $countryValidation['errors']);
            $countryId = $countryValidation['countryId'] ?? null;
            if (isset($countryValidation['countryName'])) {
                $uploadRequestData['Country'] = $countryValidation['countryName'];
            }

            // Validate addresses
            $addressValidation = $this->validateAddresses($request, $uploadRequestData, $countryId);
            $validationError = array_merge($validationError, $addressValidation['errors']);
            $uploadRequestData['Addresses'] = $addressValidation['addresses'];

            // Validate contacts
            $contactsValidation = $this->validateContacts($request, $clientId, $cleanedDomain, $validationError);
            $validationError = array_merge($validationError, $contactsValidation['errors']);
            $uploadRequestData['Contacts'] = $contactsValidation['contacts'];

            if (!empty($validationError)) {
                return [
                    'status' => Response::HTTP_UNPROCESSABLE_ENTITY,
                    'message' => 'Validation Error',
                    'errors' => $validationError
                ];
            } else {
                $uploadRequestData['Action'] = 'Add';
                $uploadRequestData['RemovePartnerCompanyAddressId'] = [];
                $uploadRequestData['RemovePartnerContactId'] = [];
                $partnerCreateRequest = new Request();

                $partnerCreateRequest = $partnerCreateRequest->replace($uploadRequestData);
                $response = $this->store($partnerCreateRequest, $userClient, $userId);
                return [
                    'status' => Response::HTTP_OK,
                    'data' => $response['Partner'],
                ];
            }
        } catch (\Exception $e) {
            throw new CustomException($e->getMessage(), Response::HTTP_UNPROCESSABLE_ENTITY); //NOSONAR
        }
    }

    private function validateClient($request)
    {
        $errors = [];
        $clientId = null;
        $userClient = null;
        $userId = null;
        if (!$request->filled('ClientId')) {
            $errors['ClientId'] = 'ClientId is required';
        } else {
            $clientId = $request->ClientId;
            $userClient = UserClientLink::where('ClientId', $clientId)->first();
            if ($userClient) {
                $userId = $userClient->UserId;
            }
        }
        return [
            'errors' => $errors,
            'clientId' => $clientId,
            'userClient' => $userClient,
            'userId' => $userId
        ];
    }

    private function validatePartnerType($request)
    {
        $errors = [];
        $clientRoleId = null;
        if(!$request->filled('PartnerType')) {
            $errors['PartnerType'] = 'PartnerType is required';
        } else {
            $partnerType = ClientRole::where('ClientRoleName', $request->PartnerType)
                    ->whereNotIn('ClientRoleId', [ClientRole::ENDUSER, ClientRole::ADMIN])
                    ->first();
            if (!$partnerType) {
                $errors['PartnerType'] = 'Invalid Partner Type';
            } else {
                $clientRoleId = $partnerType->ClientRoleId;
            }
        }
        return [
            'errors' => $errors,
            'clientRoleId' => $clientRoleId
        ];
    }

    private function validatePartnerCompany($request, $clientRoleId, $clientId)
    {
        $errors = [];
        $partnerCompanyId = null;
        $companyId = null;
        $companyName = null;
        if (!$request->filled('PartnerName')) {
            $errors['PartnerName'] = 'Company Name is required';
        } else {
            $partner = CompanyView::select('CompanyId', 'CompanyName')
                ->whereIn('CompanyStatus', ['Active', 'Invited'])
                ->where('CompanyName', $request->PartnerName)
                ->first();
            if ($partner) {
                $partnerCompanyId = $partner->CompanyId;
                $companyId = $partner->CompanyId;
            } else {
                $companyName = $request->PartnerName;
            }
        }

        if($partnerCompanyId) {
            $existPartner = PartnerDetails::where([
                'RoleId' => $clientRoleId,
                'ClientId' => $clientId,
                'CompanyId' => $partnerCompanyId,
                'Status' => PartnerDetails::ACTIVE
            ])->first();
            if ($existPartner) {
                $errors['PartnerName'] = 'Partner with this company already exists';
            }
        }

        return [
            'errors' => $errors,
            'partnerCompanyId' => $partnerCompanyId,
            'companyId' => $companyId,
            'companyName' => $companyName
        ];
    }

    private function validateBusinessUrl($request, $partnerCompanyId)
    {
        $errors = [];
        $businessUrl = null;
        $cleanedDomain = null;
        if (!$request->filled('BusinessUrl')) {
            $errors['BusinessUrl'] = 'Business URL is required';
        } else {
            $cleanedDomain = str_replace(
                ['www.', HTTP, HTTPS, HTTPS_WWW, HTTP_WWW],
                '',
                $request->BusinessUrl
            );

            if ($partnerCompanyId) {
                $companyDomainId = DB::table('v_CompanyDomain')->select('CompanyDomainId', 'CompanyId', 'CompanyDomainName')
                    ->where('CompanyId', $partnerCompanyId)
                    ->where('CompanyDomainName', $cleanedDomain)
                    ->first();
                if ($companyDomainId) {
                    $businessUrl = [$companyDomainId->CompanyDomainId];
                } else {
                    $errors['BusinessUrl'] = 'Business URL does not match with the company';
                }
            } else {
                $companyDomainExist = DB::table('v_CompanyDomain')->select('CompanyDomainId', 'CompanyId', 'CompanyDomainName')
                    ->where('CompanyDomainName', $cleanedDomain)
                    ->first();
                if ($companyDomainExist) {
                    $companyName = CompanyModel::where('CompanyId', $companyDomainExist->CompanyId)->first();
                    $errors['BusinessUrl'] = __('message.domain_already_taken', ['domain' => $companyDomainExist->CompanyDomainName , 'companyName' => $companyName->CompanyName]);
                } else {
                    $businessUrl = [$cleanedDomain];
                }
            }
        }
        return [
            'errors' => $errors,
            'businessUrl' => $businessUrl,
            'cleanedDomain' => $cleanedDomain
        ];
    }

    private function validateCountry($request)
    {
        $errors = [];
        $countryId = null;
        $countryName = null;
        if (!$request->filled('Country')) {
            $errors['Country'] = 'Country is required';
        } else {
            $country = Countries::where('CountryName', $request->Country)->first();
            if (!$country) {
                $errors['Country'] = 'Invalid Country';
            } else {
                $countryId = $country->CountryId;
                $countryName = $country->CountryName;
            }
        }
        return [
            'errors' => $errors,
            'countryId' => $countryId,
            'countryName' => $countryName
        ];
    }

    private function validateAddresses($request, $uploadRequestData, $countryId)
    {
        $errors = [];
        $addresses = [];
        if ($request->filled('Addresses') && count($request->Addresses)) {
            $address = $request->Addresses;
            $country = $uploadRequestData['Country'] ?? null;
            $state = $uploadRequestData['State'] ?? null;
            $stateId = null;
            if ($state) {
                $statesData = State::where('StateName', $state)->where('CountryId', $countryId)->first();
                if (!$statesData) {
                    $errors['State'] = 'Invalid State';
                } else {
                    $stateId = $statesData->StatesId;
                }
            }
            $city = $address['City'] ?? null;
            if ($city) {
                $cityData = DB::table('City')->where('CityName', $city)->where('StatesId', $stateId)->first();
                if (!$cityData) {
                    $errors['City'] = 'Invalid City';
                }
            }
            $streetAddress1 = $address['StreetAddress1'] ?? null;
            $streetAddress2 = $address['StreetAddress2'] ?? null;
            $zip = $address['Zip'] ?? null;
            $addressPayload['CompanyAddressId'] = null;
            $addressPayload['Country'] = $country;
            $addressPayload['State'] = $state;
            $addressPayload['City'] = $city;
            $addressPayload['StreetAddress1'] = $streetAddress1;
            $addressPayload['StreetAddress2'] = $streetAddress2;
            $addressPayload['Zip'] = $zip;
            $addressPayload['AddressAction'] = 'Add';
            $addresses[$country][] = $addressPayload;
        } else {
            $addresses = [];
        }
        return [
            'errors' => $errors,
            'addresses' => $addresses
        ];
    }

    private function validateContacts($request, $clientId, $cleanedDomain, $validationError)
    {
        $errors = [];
        $contacts = [];

        if ($request->filled('Contacts') && count($request->Contacts)) {
            foreach ($request->Contacts as $contact) {
                $contactResult = $this->processContact($contact, $clientId, $cleanedDomain, $validationError);
                if (!empty($contactResult['errors'])) {
                    $errors = array_merge($errors, $contactResult['errors']);
                }
                if (!empty($contactResult['contact'])) {
                    $contacts[] = $contactResult['contact'];
                }
            }
        }

        return [
            'errors' => $errors,
            'contacts' => $contacts
        ];
    }

    private function processContact(array $contact, $clientId, $cleanedDomain, $validationError): array
    {
        $errors = [];

        $contactName = $contact['ContactName'] ?? null;
        $contactEmail = $contact['ContactEmail'] ?? null;
        $contactPhone = $contact['ContactPhone'] ?? null;
        $countryIso = $contact['CountryIso'] ?? null;
        $locationTypeIdInput = $contact['LocationTypeId'] ?? null;

        if (!$this->isEmailDomainValid($contactEmail, $cleanedDomain)) {
            $errors['ContactEmail'] = 'Contact email must end with the business URL domain';
        }

        $locationTypeId = $this->resolveLocationTypeId($locationTypeIdInput, $clientId);
        if (!$locationTypeId) {
            $errors['LocationTypeId'] = 'Invalid Location Type';
        }

        if (empty($validationError) && empty($errors)) {
            return [
                'errors' => [],
                'contact' => [
                    'ContactName' => $contactName,
                    'ContactEmail' => $contactEmail,
                    'ContactPhone' => $contactPhone,
                    'CountryIso' => $countryIso,
                    'LocationTypeId' => [$locationTypeId],
                    'CompanyContactId' => null,
                    'AllLocation' => false,
                    'RemoveLocationTypeIds' => [],
                    'Action' => 'Add'
                ]
            ];
        }

        return [
            'errors' => $errors,
            'contact' => null
        ];
    }

    private function isEmailDomainValid(?string $email, string $cleanedDomain): bool
    {
        if (!$email) {
            return false;
        }
        $domain = trimDomain([strtolower($cleanedDomain)])[0];
        return str_ends_with(strtolower($email), $domain);
    }

    private function resolveLocationTypeId(?string $locationTypeId, $clientId): ?string
    {
        if (!$locationTypeId) {
            return null;
        }

        $userIds = UserClientLink::where('ClientId', $clientId)->pluck('UserId')->toArray();

        $location = CompanyAddress::join(ADDRESSBOOK_ALIAS, 'ab.AddressBookId', '=', 'CompanyAddress.AddressBookId')
            ->join(LOCATIONTYPE_ALIAS, 'lt.LocationTypeId', '=', 'ab.LocationTypeId')
            ->whereIn('UserId', $userIds)
            ->where('ClientIdAddedBy', $clientId)
            ->whereNull('ab.DeletedAt')
            ->where('lt.LocationTypeName', $locationTypeId)
            ->first();

        return $location->LocationTypeId ?? null;
    }
}
