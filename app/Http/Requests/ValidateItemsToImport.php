<?php

namespace App\Http\Requests;

use App\Rules\ValidateItemsToImport as RulesValidateItemsToImport;
use Illuminate\Foundation\Http\FormRequest;

class ValidateItemsToImport extends FormRequest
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
            'NoOfCreatedAssets' => [new RulesValidateItemsToImport($this->Data, $this->TotalAssets)]
        ];
    }
}
