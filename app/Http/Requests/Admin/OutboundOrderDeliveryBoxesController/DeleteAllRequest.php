<?php

namespace App\Http\Requests\Admin\OutboundOrderDeliveryBoxesController;

use App\Helper;
use App\OutboundOrder;
use App\Rules\SnowflakeId;

class DeleteAllRequest extends OutboundOrderBoxRequest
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
                    /** @var OutboundOrder $order */
                    $order = OutboundOrder::query()->find($value);
                    if (!$order) { /** @phpstan-ignore-line */
                        return $fail(Helper::trans('outbound-order-delivery-boxes.delete-all.order-not-found'));
                    }

                    if ($order->isSmallOrder()) {
                        return $fail(Helper::trans('outbound-order-delivery-boxes.delete-all.small-order-cannot-delete-boxes'));
                    }

                    $this->offsetSet('order', $order);
                },
            ]
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge([
            'id' => $this->route('id'),
        ]);
    }
}
