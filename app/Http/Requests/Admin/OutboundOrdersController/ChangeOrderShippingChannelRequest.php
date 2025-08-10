<?php

namespace App\Http\Requests\Admin\OutboundOrdersController;

use App\Helper;
use App\OutboundOrder;
use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class ChangeOrderShippingChannelRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'id' => [
                'required',
                'integer',
                new SnowflakeId('id'),
                'bail',
                function ($attribute, $value, $fail) {
                    /** @var OutboundOrder|null $order */
                    $order = OutboundOrder::query()->find($value);

                    if (empty($order)) {
                        return $fail(Helper::trans('outbound-orders.change-order-shipping-channel.not-found'));
                    }

                    if (!$order->isSmallOrder()) {
                        return $fail(Helper::trans('outbound-orders.change-order-shipping-channel.not-support-type', [
                            'type' => $order->order_type
                        ]));
                    }

                    // 第三方合作平台订单不能修改渠道
                    if ($order->isPlatformOrder()) {
                        return $fail(Helper::trans('outbound-orders.change-order-shipping-channel.platform-order'));
                    }
                    $this->offsetSet('order', $order);
                }
            ],
            'newChannelKey' => [
                'required',
                'string',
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
