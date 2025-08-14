<?php

namespace App\Http\Requests;

use App\Rules\CreateTech as CreateTechRule;
use Illuminate\Foundation\Http\FormRequest;

class CreateTech extends FormRequest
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
            'BrandProductId' => [new CreateTechRule($this->TechGroupId, $this->TechTypesId, $this->ItemTechId, $this->ItemTechParentId, $this->Type)]
        ];
    }
}
