<?php

namespace App\Services\Business\OutboundOrder\Charge\Validator;

use App\Rules\SnowflakeId;

class ChargeOutboundOrderValidate
{
    public static function rules($data): array
    {
        return [
            'id' => [
                'required',
                'bail',
                'integer',
                'min:1',
                new SnowflakeId('id'),
            ],
        ];
    }

    public static function messages($data): array
    {
        return [];
    }
}
