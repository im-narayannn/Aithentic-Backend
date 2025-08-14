<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class InitiateUploadRequest extends FormRequest
{
    public const MAX_FILE_NAME_LENGTH = 255;
    public const MIN_FILE_SIZE = 1; // Minimum file size in bytes
    public const ALLOWED_FILE_TYPES = ['csv'];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'file_name' => ['required', 'string', 'max:' . self::MAX_FILE_NAME_LENGTH],
            'file_size' => ['required', 'integer', 'min:' . self::MIN_FILE_SIZE],
            'file_type' => ['required', 'string', 'in:' . implode(',', self::ALLOWED_FILE_TYPES)],
        ];
    }
}

