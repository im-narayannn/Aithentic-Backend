<?php

namespace App\Rules;

use App\Models\Technology\ItemTech as ItemTech;
use App\Models\Technology\ItemTechAttributes;
use App\Models\Technology\TechAttributes;
use Illuminate\Contracts\Validation\Rule;

class DynamicAttribute implements Rule
{
    /**
     * @var string
     */
    protected $itemTechId;

    /**
     * @var string
     */
    protected $productId;

    /**
     * @var string
     */
    protected $brandId;

    /**
     * Create a new rule instance.
     *
     * @return void
     */
    public function __construct($itemTechId, $productId, $brandId)
    {
        $this->itemTechId = $itemTechId;
        $this->productId = $productId;
        $this->brandId = $brandId;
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
        if(str_starts_with($attribute, 'DYNA_')) {
            $string = explode('_', $attribute);
            $techAttribue = TechAttributes::findorFail($string[1]);
            if ($techAttribue->AttributeName == 'Serial Number' || $techAttribue->AttributeName == 'Serial No.') {
                $itemTech = ItemTech::where([
                    'ClientId' => auth('api')->user()->userClientLink->ClientId,
                    'BrandId' => $this->brandId,
                    'BrandProductId' => $this->productId,
                ])->where( 'ItemTechStatus' , '<>' , ItemTech::DELETED)
                ->where( 'ItemTechStatus' , '<>' , ItemTech::INACTIVE)->pluck('ItemTechId')->toArray();
                $serialNoValues = ItemTechAttributes::whereIn('ItemTechId', $itemTech)
                    ->where('ItemTechId', '<>', $this->itemTechId) //ignore itself while update
                    ->where('AttributeId', $string[1]) // check only serial no/number
                    ->where('TechAttributeValue', '<>', null) // don;t check against null values
                    ->pluck('TechAttributeValue')->toArray();
                if (in_array($value, $serialNoValues)) {
                    return false;
                }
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
        return __('message.serial_already_exists');
    }
}
