<?php

namespace App\Http\Requests\Admin\ScanOrderController;

use App\BulkOutboundOrder;
use App\Exceptions\LogicException;
use App\OutboundOrder;
use App\Rules\SnowflakeId;
use App\Scopes\OutboundOrderTypeScope;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;
use App\Helper;

class UpdateRequest extends FormRequest
{
    public function rules(): array
    {
        $id = $this->route('id');

        // 获取订单
        try {
            $order = $this->getOneOrder($id);
        } catch (LogicException $e) {
            throw ValidationException::withMessages([
                'id' => [$e->getMessage()]
            ]);
        }

        $rules = [
            'id'            => [
                'required',
                'bail',
                'integer',
                'min:1',
                new SnowflakeId('id'),
            ],
            'actual_weight' => [
                'nullable',
                'numeric',
                'gt:0',
            ],
            'actual_length' => [
                'nullable',
                'numeric',
                'gt:0',
            ],
            'actual_width'  => [
                'nullable',
                'numeric',
                'gt:0',
            ],
            'actual_height' => [
                'nullable',
                'numeric',
                'gt:0',
            ],
        ];

        if ($order->isSingle()) { // 如果是 single 单， 不需要测量实际重量和尺寸 #4198
            $rules['actual_weight'] = ['nullable', 'in:null'];
            $rules['actual_length'] = ['nullable', 'in:null'];
            $rules['actual_width']  = ['nullable', 'in:null'];
            $rules['actual_height'] = ['nullable', 'in:null'];
        }
        return $rules;
    }

    /**
     * 获取订单
     * @throws LogicException
     */
    private function getOneOrder($id)
    {
        $order = OutboundOrder::query()
            ->withoutGlobalScope(OutboundOrderTypeScope::class)
            ->find($id);

        if (!$order) {
            throw new LogicException(Helper::trans("outbound-orders.common.order-not-found"));
        }

        if (in_array($order->order_type, BulkOutboundOrder::supportOrderTypes())) {
            return BulkOutboundOrder::find($id);
        }

        return $order;
    }

    public function messages()
    {
        return [
            'id.required'            => 'ID 不能为空',
            'id.integer'             => 'ID 必须是整数',
            'id.min'                 => 'ID 必须大于 0',
            'id.snowflake_id'        => 'ID 格式错误',
            'actual_weight.required' => '出库重量不能为空',
            'actual_weight.numeric'  => '出库重量必须是数字',
            'actual_weight.gt'       => '出库重量必须大于 0',
            'actual_length.required' => '出库长度不能为空',
            'actual_length.numeric'  => '出库长度必须是数字',
            'actual_length.gt'       => '出库长度必须大于 0',
            'actual_width.required'  => '出库宽度不能为空',
            'actual_width.numeric'   => '出库宽度必须是数字',
            'actual_width.gt'        => '出库宽度必须大于 0',
            'actual_height.required' => '出库高度不能为空',
            'actual_height.numeric'  => '出库高度必须是数字',
            'actual_height.gt'       => '出库高度必须大于 0',

            'actual_weight.in' => '该订单为 single 单，无需提交重量',
            'actual_length.in' => '该订单为 single 单，无需提交长度',
            'actual_width.in'  => '该订单为 single 单，无需提交宽度',
            'actual_height.in' => '该订单为 single 单，无需提交高度',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => $this->route('id')
        ]);
    }
}
