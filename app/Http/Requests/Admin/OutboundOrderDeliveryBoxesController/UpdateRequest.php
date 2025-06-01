<?php

namespace App\Http\Requests\Admin\OutboundOrderDeliveryBoxesController;

use App\Helper;
use App\OutboundOrder;
use App\OutboundOrderDeliveryBox;
use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class UpdateRequest extends FormRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'id' => [
                'bail',
                'required',
                'integer',
                'min:1',
                new SnowflakeId('id'),
                function ($attribute, $value, $fail) {
                    if (!$box = OutboundOrderDeliveryBox::query()->find($value)) {
                        return $fail(Helper::trans('outbound-order-delivery-boxes.update.box-not-exist'));
                    }

                    $this->offsetSet('box', $box);
                },
            ],
            'order_id' => [
                'required',
                function ($attribute, $value, $fail) {
                    /** @var OutboundOrder $order */
                    $order = OutboundOrder::query()->find($value);
                    if (!$order) { /** @phpstan-ignore-line */
                        return $fail(Helper::trans('outbound-order-delivery-boxes.update.order-not-exist'));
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
            'box.items.required' => Helper::trans('outbound-order-delivery-boxes.update.items-required'),
            'box.items.min' => Helper::trans('outbound-order-delivery-boxes.update.items-required'),
            'box.weight.min' => Helper::trans('outbound-order-delivery-boxes.update.weight-min'),
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge([
            'id' => $this->route('delivery_box'),
        ]);
    }
}
