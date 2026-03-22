<?php

namespace App\Services\Business\InboundOrder\Destroy\Validator;

use App\Helper;
use App\InboundOrder;
use App\Rules\SnowflakeId;

class InboundOrderDestroyValidate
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
                        return $fail(Helper::trans('warehouse-entries.destory.not-exist'));
                    }
                },
            ],
            'modelName' => [
                'nullable',
                'string',
                'max:255',
            ],
        ];
    }

    public static function messages(): array
    {
        return [];
    }
}
