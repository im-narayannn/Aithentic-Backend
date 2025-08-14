<?php

namespace App\Http\Requests;

use App\Models\Contract\Contract;
use App\Rules\ItemPartners as RulesItemPartners;
use Illuminate\Foundation\Http\FormRequest;

class ItemPartners extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'SupplierId' => ['sometimes', new RulesItemPartners($this->SupplierId, Contract::ENDUSER_TO_SUPPLIER, $this->ItemTechId)],
            'SupportPartnerId' => ['sometimes', new RulesItemPartners($this->SupportPartnerId, Contract::ENDUSER_TO_SUPPORTPARTNER, $this->ItemTechId)],
        ];
    }
}
