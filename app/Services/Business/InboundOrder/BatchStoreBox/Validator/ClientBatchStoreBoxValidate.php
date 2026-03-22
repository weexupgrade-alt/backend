<?php

namespace App\Services\Business\InboundOrder\BatchStoreBox\Validator;

class ClientBatchStoreBoxValidate
{
    public static function rules(): array
    {
        return [
            'file' => [
                'required',
                'file',
            ],
        ];
    }

    public static function messages(): array
    {
        return [
            'file.required' => 'File is required',
            'file.file' => 'File is not a valid file',
        ];
    }
}
