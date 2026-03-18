<?php

namespace App\Services\Business\InboundOrder\Index\Validator;

class AdminIndexValidate
{
    public static function rules(): array
    {
        return [
            'warehouseId' => [
                'nullable',
                'integer',
            ],
            'request' => [
                'nullable',
            ],
            'baseQuery' => [
                'nullable',
            ],
        ];
    }

    public static function messages(): array
    {
        return [
            'warehouseId.integer' => 'Warehouse ID must be an integer',
        ];
    }
}
