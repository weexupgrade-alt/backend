<?php

namespace App\Services\Business\InboundOrder\ChangeState\Validator;

use App\Helper;
use App\InboundOrder;
use App\Rules\SnowflakeId;

class AdminInboundOrderChangeStateValidate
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
                        return $fail(Helper::trans('warehouse-entry.change-state.not-exist'));
                    }
                },
            ],
            'event' => [
                'string',
                'in:approved,approve_failed,reserved,cancel_reserved',
            ],
            'questionRemark' => [
                'nullable',
                'string',
            ],
            'trackingNumber' => [
                'nullable',
                'string',
                'max:255',
            ],
            'commercialInvoiceUrl' => [
                'nullable',
                'string',
            ],
            'packingListUrl' => [
                'nullable',
                'string',
            ],
            'customsFileUrl' => [
                'nullable',
                'string',
            ],
        ];
    }

    public static function messages(): array
    {
        return [];
    }
}
