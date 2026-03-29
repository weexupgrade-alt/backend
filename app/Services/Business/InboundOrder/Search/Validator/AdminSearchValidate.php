<?php

namespace App\Services\Business\InboundOrder\Search\Validator;

class AdminSearchValidate
{
    public static function rules(): array
    {
        return [
            'id' => [
                'nullable',
                'string',
            ],
        ];
    }

    public static function messages(): array
    {
        return [
            'id.string' => 'ID must be a string',
        ];
    }
}
