<?php

namespace App\Http\Requests\Admin\OutboundOrderDeliveriesController;

use App\Exceptions\LogicException;
use App\Helper;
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
                    /** @var OutboundOrder|null $order */
                    $order = OutboundOrder::query()->find($value);
                    if (empty($order)) {
                        return $fail(Helper::trans("outbound-order-deliveries.batch-upload-tracking.order-not-found"));
                    }
                    // 如果不是批量中转订单，直接抛出异常
                    if ($order->isNotTransfer()) {
                        throw new LogicException(Helper::trans("outbound-order-deliveries.batch-upload-tracking.operation-not-supported", [
                            'type' => $order->order_type
                        ]));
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
            'tracking_numbers.required' => Helper::trans('outbound-order-deliveries.batch-upload-tracking.trackings-required'),
            'tracking_numbers.regex' => Helper::trans('outbound-order-deliveries.batch-upload-tracking.tracking-numbers-regex'),
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge([
            'id' => $this->route('id'),
        ]);
    }
}
