<?php

namespace App\Http\Requests\Admin\OutboundOrderDeliveryBoxesController;

use App\Helper;
use App\OutboundOrder;
use App\Rules\SnowflakeId;
use App\User;
use Illuminate\Foundation\Http\FormRequest;

class BatchStoreRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'order_id' => [
                'required',
                'bail',
                'integer',
                new SnowflakeId('order_id'),
                function ($attribute, $value, $fail) {
                    /** @var OutboundOrder $order */
                    $order = OutboundOrder::query()->find($value);
                    if (!$order) { /** @phpstan-ignore-line */
                        return $fail(Helper::trans('outbound-order-delivery-boxes.authorize.order-not-exist'));
                    }

                    $user = User::query()->find($order->user_id);
                    if ($user->isLimited()) {
                        return $fail(Helper::trans('outbound-order-delivery-boxes.authorize.user-has-arrearage'));
                    }

                    $this->offsetSet('order', $order);
                }
            ],
            'boxes' => 'array|required',
            'boxes.*.box_count' => 'required|numeric|min:1',
            'boxes.*.weight' => 'nullable|numeric|min:1',
            'boxes.*.items' => 'required|array|min:1',
            'boxes.*.items.*.count' => 'required|integer|min:1',
            'boxes.*.items.*.commodity_id' => 'required|integer',
            'boxes.*.packing_material_id' => 'nullable|integer',
        ];
    }
}
