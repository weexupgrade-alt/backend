<?php

namespace App\Http\Requests\Admin\OutboundOrderDeliveryBoxesController;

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
                        return $fail('找不到订单');
                    }

                    if ($order->isSmallOrder()) {
                        return $fail('一件代发订单不能删除箱子');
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
