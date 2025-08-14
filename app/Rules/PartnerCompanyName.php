<?php

namespace App\Rules;

use App\Models\Company\Company;
use App\Models\Partner\Partner;
use Illuminate\Contracts\Validation\Rule;

class PartnerCompanyName implements Rule
{
    /**
     * Company Name
     */
    protected $oldCompanyName;

    /**
     * Create a new rule instance.
     *
     * @return void
     */
    public function __construct($companyId, $companyName)
    {
        $this->companyId = $companyId;
        $this->companyName = $companyName;
    }

    /**
     * Determine if the validation rule passes.
     *
     * @param  string  $attribute
     * @param  mixed  $value
     * @return bool
     */
    public function passes($attribute, $value)
    {
        if(auth('api')->user()->userClientLink->ClientId == ADMIN_CLIENT_ID)
            return true;
        $companyChoseByOther = Partner::where('CompanyId', $this->companyId)->where('ClientId', '<>', auth('api')->user()->userClientLink->ClientId)->first();
        if($companyChoseByOther && $this->companyId && $this->companyName) {
            $company = Company::find($this->companyId);
            if($company->CompanyName != $this->companyName) {
                $this->oldCompanyName = $company->CompanyName;
                return false;
            }
        }
        return true;
    }

    /**
     * Get the validation error message.
     *
     * @return string
     */
    public function message()
    {
        return __('message.cannot_edit', ['name' => $this->oldCompanyName]);
    }
}
