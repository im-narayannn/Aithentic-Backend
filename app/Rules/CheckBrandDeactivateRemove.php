<?php

namespace App\Rules;

use App\Models\Brand;
use App\Models\Technology\BrandProductMaster;
use Illuminate\Contracts\Validation\Rule;

class CheckBrandDeactivateRemove implements Rule
{
    /**
     * @var string
     */
    protected $message;

    /**
     * @var string
     */
    protected $type;

    /**
     * Create a new rule instance.
     *
     * @return void
     */
    public function __construct($type)
    {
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
        $clientId = auth('api')->user()->userClientLink->ClientId;
        $brand = Brand::where('BrandId', $value)->first();
        $brandClientId = $brand->ClientId;
        // if() { //admin
        //     if($this->type == 'Inactive') {
        //         $this->message = __('message.cannot_deactivate', ['name' => $brand->BrandName]);
        //         return false;
        //     } else if($this->type == 'Remove') {
        //         $this->message = __('message.cannot_remove', ['name' => $brand->BrandName]);
        //         return false;
        //     } else if($this->type == 'Edit') {
        //         $this->message = __('message.cannot_edit', ['name' => $brand->BrandName]);
        //         return false;
        //     }
        // }

        $clients = BrandProductMaster::where('BrandId', $value)->where('ProductStatus', '<>', 'Deleted')->select('ClientId')->get();
        $otherClients = $clients->where('ClientId', '!=', $clientId)->all();

        // if() {
        //     if($this->type == 'Inactive') {
        //         $this->message = __('message.cannot_deactivate', ['name' => $brand->BrandName]);
        //         return false;
        //     } else if($this->type == 'Remove') {
        //         $this->message = __('message.cannot_remove', ['name' => $brand->BrandName]);
        //         return false;
        //     } else if($this->type == 'Edit') {
        //         $this->message = __('message.cannot_edit', ['name' => $brand->BrandName]);
        //         return false;
        //     }
        // }

        $me = $clients->where('ClientId', '=', $clientId)->all();
        if(count($me) || count($otherClients) || ($brandClientId == ADMIN_CLIENT_ID && $clientId != ADMIN_CLIENT_ID)) {
            if($this->type == 'Remove') {
                $this->message = __('message.cannot_remove', ['name' => $brand->BrandName]);
                return false;
            } else if ($this->type == 'Inactive') {
                $this->message = __('message.cannot_deactivate', ['name' => $brand->BrandName]);
                return false;
            } else if ((count($otherClients) || ($brandClientId == ADMIN_CLIENT_ID && $clientId != ADMIN_CLIENT_ID)) && $this->type == 'Edit') {
                $this->message = __('message.cannot_edit', ['name' => $brand->BrandName]);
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
        return $this->message;
    }
}
