<?php

namespace App\Models\Partner;

use App\Models\Company\CompanyAddress;
use App\Models\Company\CompanyClientLink;
use Illuminate\Database\Eloquent\Model;

class PartnerView extends Model
{
    /**
     * @var array
     */
    protected $fillable = ['CompanyId', 'ClientId', 'RoleId', 'CompanyDomainId', 'CompanyAddressId', 'Status'];
    
    /**
     * @var string
     */
    protected $table = 'v_Partner';

    /**
     * @var string
     */
    protected $primaryKey = 'PartnerId';

    /**
     * @var array
     */
    protected $casts = [
        'CreatedAt' => 'datetime:Y-m-d H:i:s'
    ];

    /**
     * @var array
     */
    protected $appends = [
        'domains',
        'countries',
        'address',
        'companynameeditable',
        'contacts'
    ];

    /**
     * @var int
     */
    const PAGE_COUNT = 6;

    /**
     * @var array
     */
    protected $hidden = [
        'CreatedAt',
        'UpdatedAt'
    ];

    /**
     * get domains from partner domain table
     */
    public function getDomainsAttribute()
    {
        return PartnerDomain::where('PartnerId', $this->PartnerId)->where('Status', 'Active')->pluck('CompanyDomainId')->toArray();
    }

    /**
     * get country
     */
    public function getCountriesAttribute()
    {
        return CompanyAddress::join('AddressBook as ab', 'ab.AddressBookId', '=', 'CompanyAddress.AddressBookId')
                                            ->join('PartnerCompanyAddress as pca', 'pca.CompanyAddressId', '=', 'CompanyAddress.CompanyAddressId')
                                            ->where('PartnerId', $this->PartnerId)
                                            ->selectRaw('ab.Country, min(CompanyAddress.CompanyAddressId) as CompanyAddressId')
                                            ->groupByRaw('1')
                                            ->get()
                                            ->toArray();
    }

    /**
     * get addresses
     */
    public function getAddressAttribute()
    {
        return PartnerCompanyAddress::join('CompanyAddress as ca', 'ca.CompanyAddressId', '=', 'PartnerCompanyAddress.CompanyAddressId')
                                            ->join('AddressBook as ab', 'ab.AddressBookId', '=', 'ca.AddressBookId')
                                            ->where('PartnerId', $this->PartnerId)
                                            ->paginate($this->PAGE_COUNT);
    }

    /**
     * check if company name can be edited
     */
    public function getCompanynameeditableAttribute(): bool
    {
        if(request()->loggedInClient == ADMIN_CLIENT_ID)
            return true;
        // if this company chosen by others then company name not editable
        $otherClients = Partner::where('CompanyId', $this->CompanyId)->where('ClientId', '<>', $this->ClientId)->get()->toArray();
        // if this company created as real entity, then company can't be edited
        $company = CompanyClientLink::where('CompanyId', $this->CompanyId)->first();
        return !(count($otherClients) || $company);
    }

    /**
     * get all contacts added
     */
    public function getContactsAttribute()
    {
        return PartnerContact::join('CompanyContact as cc', 'cc.CompanyContactId', '=', 'PartnerContact.CompanyContactId')
                                            ->where('PartnerId', $this->PartnerId)
                                            ->paginate($this->PAGE_COUNT);
    }
}
