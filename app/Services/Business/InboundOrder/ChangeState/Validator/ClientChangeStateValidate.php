<?php

namespace App\Services\Business\InboundOrder\ChangeState\Validator;

use App\Helper;
use App\InboundOrder;
use App\Rules\SnowflakeId;

class ClientChangeStateValidate
{
    public static function rules(): array
    {
        return [
            'id' => [
                'bail',
                'required',
                'integer',
                'min:1',
                new SnowflakeId('id'),
                function ($attribute, $value, $fail) {
                    if (!$inboundOrder = InboundOrder::query()->find($value)) {
                        return $fail(Helper::trans('warehouse-entries.change-state.not-exist'));
                    }
                },
            ],
            'event' => [
                'string',
                'in:confirm,confirm_shipping',
            ],
        ];
    }

    public static function messages(): array
    {
        return [];
    }
}
