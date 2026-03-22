<?php

namespace App\Services\Business\InboundOrder\Index\Validator;

class ClientIndexValidate
{
    public static function rules(): array
    {
        return [
            'warehouseId' => [
                'nullable',
                'integer',
            ]
        ];
    }

    public static function messages(): array
    {
        return [
            'warehouseId.integer' => 'Warehouse ID must be an integer',
        ];
    }
}
