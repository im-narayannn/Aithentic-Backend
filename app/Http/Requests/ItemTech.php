<?php

namespace App\Http\Requests;

use Carbon\Carbon;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Symfony\Component\HttpFoundation\Response;
use App\Models\Technology\TechAttributes;

class ItemTech extends FormRequest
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
            "AssetId" => ["bail", "sometimes", "required"],
            "LifeCycleStatusId" => "required",
            "TECHDYNA_12" => ["bail", "sometimes"],
            "TECHDYNA_11" => [
                "required_if:TECHDYNA_12,!=," . (request()->filled('TECHDYNA_12') ? 'required' : ''),
                function ($attribute, $value, $fail) {
                    if ($this->filled('TECHDYNA_10') && $this->filled($attribute)) {
                        $techdyna10 = Carbon::createFromFormat('Y-m-d', $this->input('TECHDYNA_10'));
                        $techdyna11 = Carbon::createFromFormat('Y-m-d', $value);
                        if ($techdyna10->greaterThanOrEqualTo($techdyna11)) {
                            $fail('Please review the Contract start & end date.');
                        }
                    }
                }
            ]
        ];
    }

    public function attributes() {
        return [
            'AssetId' => 'Asset Id',
            'LifeCycleStatusId' => 'Status'
        ];
    }
    public function messages()
    {
        return [
            'TECHDYNA_11.required' => 'Contract Notice Period requires Contract end date ' .
                                       'to be filled in ‘Cancellation Notice Period’.'
        ];
    }



    //override failedValidation method to change error response
    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException(response()->json(['errors' => $validator->errors()], Response::HTTP_BAD_REQUEST));
    }

    /**
     * @return mixed|void
     */
    public function __call($name, $attrs)
    {
        foreach(preg_grep('/^DYNA_/', array_keys($this->all())) as $key => $value){
            $string = explode('_', $value);
            $techAttribue = TechAttributes::findorFail($string[1]);
            if($techAttribue->DataType == 'DateTime')
            {
                //Y-m-d H:i:s fixed
                if($this->get('DYNA_'.$string[1])){
                    try {
                        if (Carbon::createFromFormat('Y-m-d H:i:s', $this->get('DYNA_'.$string[1])) === false) {
                            throw new HttpResponseException(response()->json(['errors' => ['DYNA_'.$string[1] => [ __('message.invalid_date_format')]]], Response::HTTP_BAD_REQUEST));
                        }
                    } catch (\Carbon\Exceptions\InvalidFormatException $e) {
                        throw new HttpResponseException(response()->json(['errors' => ['DYNA_'.$string[1] => [ __('message.invalid_date_format')]]], Response::HTTP_BAD_REQUEST));
                    }
                }
            }
        }
    }
}
