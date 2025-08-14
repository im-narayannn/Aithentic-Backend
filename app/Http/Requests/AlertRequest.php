<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class AlertRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return checkRequestAuthorized($this->header('Secret-Key'));
    }
    

    public function rules()
    {
        return [
            'data.*.ClientId' => 'required|exists:Client,ClientId',
            'data.*.BrandProductId' => 'required|exists:BrandProductMaster,BrandProductId',
        ];
    }

    public function messages()
    {
        return [
            'data.*.ClientId.required' => 'ClientId is required.',
            'data.*.ClientId.exists' => 'ClientId must exist in the Client table.',
            'data.*.BrandProductId.required' => 'BrandProductId is required.',
            'data.*.BrandProductId.exists' => 'BrandProductId must exist in the BrandProductMaster table.',
        ];
    }

    public function attributes()
    {
        return [
            'data.*.ClientId' => 'ClientId',
            'data.*.BrandProductId' => 'BrandProductId'
        ];
    }

    /**
     * Handle a failed validation attempt.
     *
     * @param  \Illuminate\Contracts\Validation\Validator  $validator
     * @return void
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    protected function failedValidation($validator)
    {
        $errors = $validator->errors()->toArray();
    
        $formattedErrors = [];
        foreach ($errors as $field => $messages) {
            // Extract the field name without the index information
            $lastDotPosition = strrpos($field, '.');
            $fieldName = substr($field, $lastDotPosition + 1);
    
            // Add the error messages to the formattedErrors array under the field name
            $formattedErrors[$fieldName] = $messages;
        }
    
        throw new HttpResponseException(response()->json([
            'message' => __('message.is_invalid', ['name' => 'Data']),
            'errors' => $formattedErrors
        ], 422));
    }
    

    /**
     * Handle a failed authorization attempt.
     *
     * @return \Illuminate\Http\Response
     */
    protected function failedAuthorization()
    {
        throw new HttpResponseException(response()->json([
            'message' => 'Unauthorized'
        ], 401));
    }
}
