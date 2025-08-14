<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DefaultRenewalYearRequest extends FormRequest {
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules() {
        return [
            'data' => 'required|array|min:1',
            'data.*.TechTypeId' => 'required',
            'data.*.TechGroupIds' => 'required|array|min:1',
            'data.*.Years' => 'required|integer|min:1'
        ];
    }

    public function messages() {
        return [
            'data.*.TechGroupIds.required' => 'Tech Group is required',
            'data.*.TechTypeId.required' => 'Tech Type is required',
        ];
    }

    public function withValidator($validator) {
        $validator->after(function ($validator) {
            $this->checkForDuplicateCombinations($validator);
        });
    }

    private function checkForDuplicateCombinations($validator) {
        $data = $this->input('data'); // Get the input data
        $seenCombinations = []; // Array to track combinations of TechTypeId and TechGroupIds

        foreach ($data as $index => $row) {
            $techTypeId = $row['TechTypeId'];
            $techGroupIds = array_unique($row['TechGroupIds']); // Ensure we have unique TechGroupIds for the current row

            // Check for overlap in TechGroupIds with previous rows for the same TechTypeId
            foreach ($techGroupIds as $techGroupId) {
                if (isset($seenCombinations[$techTypeId]) && in_array($techGroupId, $seenCombinations[$techTypeId])) {
                    // If there's an overlap, add a validation error
                    $validator->errors()->add(
                        "data.$index",
                        "A duplicate TechGroup has been found for the same TechType. Please review the entries."
                    );
                }
            }

            // Mark the current TechGroupIds for this TechTypeId as seen
            if (!isset($seenCombinations[$techTypeId])) {
                $seenCombinations[$techTypeId] = [];
            }
            $seenCombinations[$techTypeId] = array_merge($seenCombinations[$techTypeId], $techGroupIds);
        }
    }
}
