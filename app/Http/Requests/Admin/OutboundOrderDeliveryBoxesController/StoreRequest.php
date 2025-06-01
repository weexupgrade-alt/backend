<?php

namespace App\Http\Requests\Admin\OutboundOrderDeliveryBoxesController;

use App\Helper;
use App\OutboundOrder;
use App\User;
use Illuminate\Foundation\Http\FormRequest;

class StoreRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'order_id' => [
                'required',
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
            'box' => 'required|array',
            'box.weight' => 'nullable|numeric|min:1',
            'box.items' => 'required|array|min:1',
            'box.items.*.count' => 'required|integer|min:1',
            'box.items.*.commodity_id' => 'required|integer',
            'box.packing_material_id' => 'nullable|integer',
        ];
    }

    public function messages()
    {
        return [
            'box.items.required' => Helper::trans('outbound-order-delivery-boxes.messages.box-items-required'),
            'box.items.min' => Helper::trans('outbound-order-delivery-boxes.messages.box-items-required'),
            'box.weight.min' => Helper::trans('outbound-order-delivery-boxes.messages.box-weight-min'),
        ];
    }
}
