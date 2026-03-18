<?php

namespace App\Services\Business\InboundOrder\CountDetail\Validator;

class ClientCountDetailValidate
{
    public static function rules(): array
    {
        return [
            'id' => [
                'bail',
                'required',
                'integer',
                'min:1',
            ],
        ];
    }

    public static function messages(): array
    {
        return [];
    }
}
