<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class DateValidationRequest extends FormRequest {
    public function authorize() {
        return true; // Allow the request for all users
    }

    public function rules() {
        return [
            'StartDate' => 'nullable|date', // Nullable means it can be empty
            'EndDate' => 'nullable|date',
        ];
    }

    public function messages() {
        return [
            'StartDate.date' => 'The start date must be a valid date.',
            'EndDate.date' => 'The end date must be a valid date.',
        ];
    }

    public function withValidator(Validator $validator) {
        $validator->after(function ($validator) {
            $startDate = $this->StartDate ? Carbon::parse($this->StartDate) : null;
            $endDate = $this->EndDate ? Carbon::parse($this->EndDate) : null;

            if ($startDate && $endDate && $startDate->gt($endDate)) {
                Log::info('Validation failed: StartDate is greater than EndDate.');
                $validator->errors()->add('StartDate', 'The start date cannot be later than the end date.');
            }
        });
    }
}
