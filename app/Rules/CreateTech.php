<?php

namespace App\Rules;

use Illuminate\Contracts\Validation\Rule;

class CreateTech implements Rule
{
    /**
     * Create a new rule instance.
     *
     * @return void
     */
    public function __construct($techGroupId, $techTypesId, $itemTechId, $itemTechParentId, $type)
    {
        $this->techGroupId = $techGroupId;
        $this->techTypesId = $techTypesId;
        $this->itemTechId = $itemTechId;
        $this->itemTechParentId = $itemTechParentId;
        $this->type = $type;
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

        $lifeCycleStatus = \DB::table('v_LifeCycleStatus')->select('LifeCycleStatusId', 'LifeCycleStatusName')
            ->where('LifeCycleStatusName', 'Deleted')
            ->where('TechTypesId', $this->techTypesId)
            ->first();

        //get record with same clientid, techgroupid, techtypeid, brandproductid
        $itemTech = \DB::table('v_ItemTech')->where('ClientId', auth('api')->user()->userClientLink->ClientId)
                        ->where('TechGroupId', $this->techGroupId)
                        ->where('TechTypesId', $this->techTypesId)
                        ->where('BrandProductId', $value)
                        ->where('LifeCycleStatusId', '<>',$lifeCycleStatus->LifeCycleStatusId);

        //if update then check if there exists a record with same ItemTechId
        if($this->itemTechId && !$this->itemTechParentId && $this->type == 'Update') {
            $itemTech = $itemTech->where('ItemTechId', '<>', $this->itemTechId);
        }

        //otherwise it is save or yes then there should be no record
        if($itemTech->count() == 0)
            return true;
        return false;
    }

    /**
     * Get the validation error message.
     *
     * @return string
     */
    public function message()
    {
        return __('message.tech_already_exists');
    }
}
