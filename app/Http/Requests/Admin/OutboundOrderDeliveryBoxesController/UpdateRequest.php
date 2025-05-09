<?php

namespace App\Http\Requests\Admin\OutboundOrderDeliveryBoxesController;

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
                        return $fail('box 不存在，请核对');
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
                        return $fail('订单不存在');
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
            'box.items.required' => '请选择箱内商品',
            'box.items.min' => '请选择箱内商品',
            'box.weight.min' => '请填写正确的箱子重量',
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge([
            'id' => $this->route('delivery_box'),
        ]);
    }
}
