<?php

namespace App\Rules;

use App\Models\Contract\Contract;
use Illuminate\Contracts\Validation\Rule;

class ItemPartners implements Rule
{
    /**
     * @var integer
     */
    protected $companyId;

    /**
     * @var integer
     */
    protected $typeId;

    /**
     * @var integer
     */
    protected $itemTechId;

    /**
     * @var integer
     */
    protected $role;


    /**
     * Create a new rule instance.
     *
     * @return void
     */
    public function __construct($companyId, $typeId, $itemTechId)
    {
        $this->companyId = $companyId;
        $this->typeId = $typeId;
        $this->itemTechId = $itemTechId;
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
        if($this->typeId === Contract::ENDUSER_TO_SUPPLIER) {
            $this->role = 'Supplier';
        } else {
            $this->role = 'Support partner';
        }

        $partnerData = checkItemSharedInContract($this->itemTechId, $this->typeId);
        
        return !$partnerData;
    }

    /**
     * Get the validation error message.
     *
     * @return string
     */
    public function message()
    {
        return __('message.already_assigned', ['name' => $this->role]);
    }
}
