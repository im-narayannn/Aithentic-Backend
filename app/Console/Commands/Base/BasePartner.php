<?php

namespace App\Console\Commands\Base;

use App\Models\Company\CompanyDomain;
use App\Services\v8\Partner;
use Carbon\Carbon;

class BasePartner
{

    /**
     * @var string
     */
    private $type = 'listing';

    /**
     * @var string
     */
    private $heading;

    /**
     * @var array
     */
    public $response = [];

    /**
     * @var object
     */
    public $request;

    /**
     * @param $request
     * @param $type
     * @return array|void
     */
    public function parse($request, $type, $heading = null, $user)
    {
        $this->request = $request;
        $this->type = $type;
        $this->heading = $heading;
        switch ($this->type) {
            case PARTNER:
                $this->response = $this->partnerDetails();
                break;
            default:
                $this->response = $this->partnerListing($user);
                break;
        }
        return $this->response;
    }

    private function partnerDetails()
    {
        $res = [];
        // query in services.
        $exportPartner = (new Partner)->getAction($this->request, $this->request, $this->request->UserId, 'getPartner');

        // role defined.
        $roles = [
            '1' => 'End User',
            '2' => 'Manufacturer',
            '3' => 'Supplier',
            '4' => 'Support Partner'
        ];
        // custom query
        $businesUrls = CompanyDomain::whereIn('CompanyDomainId', $exportPartner->domains)->select('CompanyDomainName')->get();
        $addedContact = (new Partner)->getAction($this->request , $this->request, $this->request->UserId, 'getAddedContacts');
        $addressList = (new Partner)->getAction($this->request , $this->request, $this->request->UserId, 'getAddedAddressList');

        // mapping values
        $values = [
            'Partner Type' => $roles[$exportPartner->CompanyRoleId],
            'Business Name' => $exportPartner->CompanyName,
            'Country' => $this->request->SearchInput
        ];

        // business domain listing.
        $index = 1;
        $heading = [];
        foreach($businesUrls as $url)
        {
            $key = 'Business Url '. $index++;
            array_push($heading, $key);
            $values[$key] = $url->CompanyDomainName;
        }

        // contact listing
        $index = 1;
        foreach($addedContact as $contact)
        {
            $key = 'Contact '. $index++;
            array_push($heading, $key);
            $values[$key] = ($contact->ContactName ? 'Contact Name: '.$contact->ContactName.', ' : '').($contact->ContactEmail ? 'Contact Email: '.$contact->ContactEmail : '');
        }
        // address listing
        $index = 1;
        foreach($addressList as $address)
        {
            $key = 'Address '. $index++;
            array_push($heading, $key);
            $values[$key] = ($address->StreetAddress1 ? $address->StreetAddress1.', ' : '').($address->StreetAddress2 ? $address->StreetAddress2.', ' : '').($address->City ? $address->City.', ' : '').($address->State ? $address->State.', ' : '').($address->Zip ? $address->Country.', ' : $address->Country).$address->Zip;
        }
        $this->heading = array_merge($this->heading, $heading);

        return ['Data' => array($values), 'Heading' => $this->heading];
    }

    /**
     * This return partner listing.
     *
     * @return array
     * @throws \Exception
     */
    private function partnerListing($user)
    {
        $data = (new Partner)->getPartnersList($this->request, $this->request->ClientId, $user);
        foreach ($data as $datavalue) {
            $partner['Business Name'] = $datavalue->CompanyName;
            $partner['Partner Type'] = $datavalue->CompanyRoleName;
            $partner['Technology'] = $datavalue->Technology == 0 ? '0' : $datavalue->Technology;
            $partner['Added On'] = Carbon::createFromFormat('Y-m-d H:i:s', $datavalue->CreatedAt, 'UTC')->setTimezone($this->request->Timezone)->format('m/d/Y');
            $partner['Status'] = $datavalue->CompanyStatus;
            array_push($this->response, $partner);
        }
        return $this->response;
    }
}
