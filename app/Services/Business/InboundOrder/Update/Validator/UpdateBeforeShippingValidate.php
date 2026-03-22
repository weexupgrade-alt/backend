<?php

namespace App\Services\Business\InboundOrder\Update\Validator;

use App\Helper;
use App\InboundOrder;
use App\Rules\SnowflakeId;

class UpdateBeforeShippingValidate
{
    public static function rules($data): array
    {
        return [
            'id' => [
                'bail',
                'required',
                'integer',
                'min:1',
                new SnowflakeId('id'),
                function ($attribute, $value, $fail) {
                    /** @var InboundOrder $inboundOrder */
                    $inboundOrder = InboundOrder::query()->find($value);
                    /** @phpstan-ignore-next-line */
                    if (!$inboundOrder) {
                        return $fail(Helper::trans('warehouse-entries.update-before-shipping.not-exist'));
                    }

                    if ($inboundOrder->state != InboundOrder::STATE_CONFIRMED && $inboundOrder->state != InboundOrder::STATE_SHIPPING && $inboundOrder->state != InboundOrder::STATE_DRAFT) {
                        return $fail(Helper::trans('warehouse-entries.update-before-shipping.invalid-state'));
                    }
                },
            ],
            'boxes' => [
                'required',
                'array',
                function ($attribute, $value, $fail) {
                    $boxes = collect($value)->filter(function ($box) {
                        if (!isset($box['items']) || count($box['items']) < 1) {
                            return false;
                        }
                        $firstItem = $box['items'][0];
                        return isset($firstItem['id']) && isset($firstItem['count']);
                    });
                    if ($boxes->isEmpty()) {
                        $fail(Helper::trans("exceptions.box-required"));
                    }
                },
            ],
            'trackingNumber' => [
                'nullable',
                'string',
            ],
            'remark' => 'nullable|string',
        ];
    }

    public static function messages(): array
    {
        return [];
    }
}
