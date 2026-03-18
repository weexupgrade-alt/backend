<?php

namespace App\Services\Business\InboundOrder\BatchStore\Validator;

class ClientBatchStoreValidate
{
    public static function rules(): array
    {
        return [
            'file' => [
                'required',
            ],
        ];
    }

    public static function messages(): array
    {
        return [
            'file.required' => 'File is required',
        ];
    }
}
