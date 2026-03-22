<?php

namespace App\Services\Business\InboundOrder\Show\Validator;

use App\Rules\SnowflakeId;

class ClientShowValidate
{
    public static function rules(): array
    {
        return [
            'id' => [
                'required',
                'integer',
                'min:1',
                new SnowflakeId('id'),
            ],
            'exportExcel' => [
                'nullable',
                'boolean',
            ],
        ];
    }

    public static function messages(): array
    {
        return [];
    }
}
