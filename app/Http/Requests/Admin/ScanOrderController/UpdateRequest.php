<?php

namespace App\Http\Requests\Admin\ScanOrderController;

use App\BulkOutboundOrder;
use App\Exceptions\LogicException;
use App\OutboundOrder;
use App\Rules\SnowflakeId;
use App\Services\DataType\Scopes\OutboundOrderTypeScope;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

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

        // 如果订单类型不是 BulkOutboundOrder，添加 required 规则
        if (get_class($order) !== BulkOutboundOrder::class) {
            /** @phpstan-ignore-next-line */
            unset($rules['actual_length']['nullable']);  // 'actual_length' 字段不允许为空
            $rules['actual_weight'][] = 'required';  // 'actual_weight' 字段变成必填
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
            throw new LogicException("Order not found.");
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
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => $this->route('id')
        ]);
    }
}
