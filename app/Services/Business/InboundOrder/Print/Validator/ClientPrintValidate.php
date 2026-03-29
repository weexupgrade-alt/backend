<?php

namespace App\Services\Business\InboundOrder\Print\Validator;

class ClientPrintValidate
{
    public static function rules(): array
    {
        return [
            'id' => [
                'required',
                'integer',
                'min:1',
            ]
        ];
    }

    public static function messages(): array
    {
        return [
            'id.required' => 'ID is required',
            'id.integer' => 'ID must be an integer',
            'id.min' => 'ID must be at least 1',
        ];
    }
}
