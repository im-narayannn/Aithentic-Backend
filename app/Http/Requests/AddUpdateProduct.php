<?php

namespace App\Http\Requests;

use App\Models\Technology\BrandProductMaster;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class AddUpdateProduct extends FormRequest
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
            "ProductName"  => [
                                'required',
                                Rule::unique('BrandProductMaster','ProductId')->ignore($this->BrandProductId, 'BrandProductId')
                                ->where(function ($query) {
                                    return $query->where('BrandId', $this->BrandId)
                                                ->where('ClientId', auth('api')->user()->userClientLink->ClientId)
                                                ->where('ProductStatus', '!=', BrandProductMaster::DELETED);
                                })
                            ],
            "ProductStatus"  => 'required|in:Active,Inactive',
            "BrandId"  => 'required',
            "TechGroupId"  => 'required',
            "TechTypesId"  => 'required',
        ];
    }

    public function attributes() {
        return [
            'ProductName' => 'Product name'
        ];
    }

    //override failedValidation method to change error response
    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response()->json(['errors' => $validator->errors()], Response::HTTP_BAD_REQUEST));
    }
}
