<?php

namespace App\Http\Requests\Admin\OutboundOrdersController;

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
                        return $fail('未查找到订单');
                    }

                    if ($order->isBulkOrder()) {
                        return $fail('该类型的订单不支持变更渠道' . $order->order_type);
                    }

                    // 第三方合作平台订单不能修改渠道
                    if ($order->isPlatformOrder()) {
                        return $fail('此订单已经提交给第三方合作平台，无法修改订单信息');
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
