<?php

namespace App\Http\Requests;

use Illuminate\Http\Request;
use Illuminate\Foundation\Http\FormRequest;

class CompanyIndustryRequest extends FormRequest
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
        $request = Request::all();
        $rules = [];
        $rules['CompanyIndustryId'] = ['nullable', 'numeric'];
        $rules['IndustryId'] = ['nullable', 'numeric'];
        $rules['Q1End'] = ['nullable', 'date'];
        $rules['Q2End'] = ['nullable', 'date'];
        $rules['Q3End'] = ['nullable', 'date'];
        $rules['Q4End'] = ['nullable', 'date'];
        $rules['RevenueCurrencyId'] = ['nullable', 'numeric'];
        $rules['Revenue'] = ['nullable', 'regex:/^[\d\s,.]*$/'];
        $rules['Employees'] = ['nullable', 'regex:/^[\d\s,]*$/'];
        return $rules;
    }

    /**
     * Custom message for validation
     */
    public function messages()
    {
        return [
            'CompanyIndustryId.numeric' => __(
                'message.is_numeric',
                ['name' => 'CompanyIndustry ID']
            ),
            'IndustryId.numeric' => __(
                'message.is_numeric',
                ['name' => 'Industry ID']
            ),
            'Q1End.date' => __(
                'message.invalid_date_format',
                ['name' => 'Q1 End Date']
            ),
            'Q2End.date' => __(
                'message.invalid_date_format',
                ['name' => 'Q2 End Date']
            ),
            'Q3End.date' => __(
                'message.invalid_date_format',
                ['name' => 'Q3 End Date']
            ),
            'Q4End.date' => __(
                'message.invalid_date_format',
                ['name' => 'Q4 End Date']
            ),
            'RevenueCurrencyId.numeric' => __(
                'message.is_numeric',
                ['name' => 'RevenueCurrency ID']
            ),
            'Revenue.regex' => __(
                'message.is_numeric',
                ['name' => 'Revenue']
            ),
            'Employees.regex' => __(
                'message.is_numeric',
                ['name' => 'Employees']
            ),
        ];
    }
}
