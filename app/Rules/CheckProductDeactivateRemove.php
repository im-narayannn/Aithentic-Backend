<?php

namespace App\Rules;

use App\Models\Technology\BrandProductMaster;
use App\Models\Technology\ItemTech as TechnologyItemTech;
use Illuminate\Contracts\Validation\Rule;

class CheckProductDeactivateRemove implements Rule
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
    public function passes($attribute, $value)  {
        $clientId = auth('api')->user()->userClientLink->ClientId;
        $brandProduct = BrandProductMaster::where('BrandProductId', $value)->first();
        $brandClientId = $brandProduct->ClientId;

        $clients = TechnologyItemTech::where('BrandProductId', $value)
            ->where('ItemTechStatus', '<>', TechnologyItemTech::DELETED)
            ->select('ClientId')
            ->get();

        $otherClients = $clients->where('ClientId', '!=', $clientId)->all();
        $me = $clients->where('ClientId', '=', $clientId)->all();

        $isAdminClient = ($clientId == ADMIN_CLIENT_ID);
        $isBrandAdmin = ($brandClientId == ADMIN_CLIENT_ID);
        $hasClients = (count($me) || count($otherClients));
        $isRemovableOrInactive = ($this->type == 'Remove' || $this->type == 'Inactive');
        $isEditable = ($this->type == 'Edit');

        $nonAdminBlocked = !$isAdminClient && ($hasClients || ($isBrandAdmin && !$isAdminClient));
        $removableOrInactiveOrEditable = $isRemovableOrInactive || $isEditable;
        $adminBlocked = $isAdminClient && ($hasClients || ($isBrandAdmin && !$isAdminClient));

        if (($nonAdminBlocked && $removableOrInactiveOrEditable) || $adminBlocked) {
            $this->message = __('message.product_is_now_shareable', ['name' => $brandProduct->ProductId]);
            return false;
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
