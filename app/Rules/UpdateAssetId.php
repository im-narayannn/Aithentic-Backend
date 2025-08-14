<?php

namespace App\Rules;

use App\Http\Requests\ItemTech;
use App\Models\Technology\ItemTech as TechnologyItemTech;
use Illuminate\Contracts\Validation\Rule;

class UpdateAssetId implements Rule
{
    /**
     * @var string
     */
    protected $clientId;
    /**
     * Create a new rule instance.
     *
     * @return void
     */
    public function __construct($assetId, $itemTechId, $clientId)
    {
        $this->ItemTechId = $itemTechId;
        $this->clientId = $clientId;
        $this->AssetId = $assetId;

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

        $itemTech = TechnologyItemTech::where('ClientId', $this->clientId)
                 ->where('ItemTechId' , '<>' , $this->ItemTechId)
                 ->where( 'ItemTechStatus' , '<>' , TechnologyItemTech::DELETED)
                 ->where( 'ItemTechStatus' , '<>' , TechnologyItemTech::INACTIVE)
                 ->where('AssetId' , $this->AssetId)
                 ->first();
        return !$itemTech;
    }

    /**
     * Get the validation error message.
     *
     * @return string
     */
    public function message()
    {
        return __('message.already_exists', ['name' => 'Asset Id']);
    }
}
