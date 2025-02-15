<?php

namespace App\Http\Requests\Admin\OutboundOrderDeliveriesController;

use App\Exceptions\LogicException;
use App\OutboundOrder;
use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class BatchUploadTrackingRequest extends FormRequest
{
    public function rules()
    {
        return [
            'id' => [
                'required',
                'integer',
                'bail',
                new SnowflakeId('id'),
                function ($attribute, $value, $fail) {
                    $order = OutboundOrder::query()->find($value);
                    if (empty($order)) {
                        return $fail("找不到订单");
                    }
                    // 如果是小包订单，直接抛出异常
                    if ($order->isSmallOrder()) {
                        throw new LogicException('小包订单不支持此操作');
                    }
                    $this->offsetSet('order', $order);
                },
            ],
            'tracking_numbers' => [
                'required',
                'bail',
            ],
        ];
    }

    public function messages()
    {
        return [
            'tracking_numbers.required' => 'Trackings不可留空',
            'tracking_numbers.regex' => '跟踪号只能是数字或字母的组合',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge([
            'id' => $this->route('id'),
        ]);
    }
}
