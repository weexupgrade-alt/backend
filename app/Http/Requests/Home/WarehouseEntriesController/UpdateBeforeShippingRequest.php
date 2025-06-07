<?php

namespace App\Http\Requests\Home\WarehouseEntriesController;

use App\Helper;
use App\InboundOrder;
use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class UpdateBeforeShippingRequest extends FormRequest
{
    public function rules(): array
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
                        return $fail(Helper::trans('warehouse-entries.update-before-shipping.not-exist'));
                    }

                    // 已确认状态和在途状态可以修改
                    /** @psalm-suppress UndefinedMagicPropertyFetch */
                    if ($inboundOrder->state != InboundOrder::STATE_CONFIRMED && $inboundOrder->state != InboundOrder::STATE_SHIPPING) {
                        return $fail(Helper::trans('warehouse-entries.update-before-shipping.invalid-state'));
                    }

                    $this->offsetSet('inboundOrder', $inboundOrder);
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

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => $this->route('id'),
        ]);
    }
}
