<?php

namespace App\Models;

use App\Models\Brand\ClientBrandAddress;
use App\Models\Brand\ClientBrandDomain;
use App\Models\Company\CompanyAddress;
use App\Models\Company\CompanyBrand;
use App\Models\Technology\BrandProductMaster;
use Illuminate\Database\Eloquent\Model;

class Brand extends Model
{
    /**
     * @var string
     */
    protected $clientId;

    /**
     * @var string
     */
    protected $table = 'Brand';

    /**
     * @var string[]
     */
    protected $fillable = ['AddressBookId', 'ClientId', 'BrandName', 'BrandStatus'];

    /**
     * @var string
     */
    protected $primaryKey = 'BrandId';

    /**
     * @var string[]
     */
    protected $appends = ['countries','companyId','isEditable'];

    /**
     * @var
     */
    protected $companyAddress;


    /**
     * @var bool
     */
    public $timestamps = false;

    const INACTIVE = 'Inactive';
    const DELETED = 'Deleted';

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function domains()
    {
        return $this->hasMany(ClientBrandDomain::class, 'BrandId')->where('Status', 'Active')->with('companydomains');
    }

    /**
     * @return mixed
     */
    public function getCountriesAttribute()
    {
        $this->companyAddress = ClientBrandAddress::where('BrandId',$this->BrandId)
            ->where('ClientId', auth('api')->user()->userClientLink->ClientId)->where('Status', 'Active')
            ->get()->pluck('CompanyAddressId');
        return $this->getAddressBook();
    }

    /**
     * @return mixed
     */
    private function getAddressBook()
    {
        return CompanyAddress::join('AddressBook as ab', 'ab.AddressBookId', '=', 'CompanyAddress.AddressBookId')
            ->whereIn('CompanyAddressId', $this->companyAddress)
            ->selectRaw('Country as CountryName, min(CompanyAddress.CompanyAddressId) as CompanyAddressId')
            ->groupByRaw('1')->get();
    }

    /**
     * @return mixed
     */
    public function getCompanyIdAttribute()
    {
        $companybrand = CompanyBrand::where('BrandId', $this->BrandId)->first();
        return $companybrand->CompanyId;
    }

    /**
     * @return bool
     */
    public function getIsEditableAttribute()
    {
        $iseditable = BrandProductMaster::where('BrandId', $this->BrandId)->count();
        if (auth('api')->user()->userClientLink->ClientId == ADMIN_CLIENT_ID) {
            return true;
        }
        return ($iseditable > 0) ? false : true;
    }

}
