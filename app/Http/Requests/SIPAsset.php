<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class SIPAsset extends FormRequest {
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize() {
        return checkRequestAuthorized($this->header('Secret-Key'));
    }
    

    public function rules() {
        return [
            'ClientId' => 'required|exists:Client,ClientId',
            'BrandProductId' => 'required|exists:BrandProductMaster,BrandProductId',
        ];
    }

    public function messages() {
        return [
            'ClientId.required' => 'ClientId is required.',
            'ClientId.exists' => 'ClientId is invalid.',
            'BrandProductId.required' => 'BrandProductId is required.',
            'BrandProductId.exists' => 'BrandProductId is invalid.',
        ];
    }
}
