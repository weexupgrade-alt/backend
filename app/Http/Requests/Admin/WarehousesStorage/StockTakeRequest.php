<?php

namespace App\Http\Requests\Admin\WarehousesStorage;

use App\InboundOrder;
use App\InboundOrderStocktake;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StockTakeRequest extends FormRequest
{
    public function rules(): array
    {
        $rules['source_type'] = [
            'required',
            'string',
            Rule::in(InboundOrderStocktake::getSourceList())
        ];

        if ($this->source_type == InboundOrderStocktake::SOURCE_TYPE_RETURN_PLAN) {
            $rules['tracking'] = [
                'required',
                'string',
            ];
        } else {
            $rules['source_id'] = [
                'required',
                'numeric',
            ];
            $rules['container_standard'] = [
                'string',
            ];
            $rules['has_live_unloading_charge'] = [
                'bool',
            ];
            $rules['loadType'] = [
                'nullable',
                'string',
                Rule::in([
                    InboundOrder::LOAD_TYPE_FLOOR,
                    InboundOrder::LOAD_TYPE_PALLET
                ]),
            ];
        }
        // 转运是按照箱子清点的，所以不需要传递商品信息
        if ($this->source_type == InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT) {
            $rules['boxes'] = [
                'required',
                'array',
            ];
            $rules['boxes.*.id'] = [
                'required',
                'numeric',
            ];
            $weightAndLenghtRule = [
                'required',
                'numeric',
                'min:1',
                'max:999999'
            ];
            $rules['boxes.*.weight'] = $weightAndLenghtRule;
            $rules['boxes.*.length'] = $weightAndLenghtRule;
            $rules['boxes.*.width'] = $weightAndLenghtRule;
            $rules['boxes.*.height'] = $weightAndLenghtRule;
        } else { // 除了转运，其他是按照商品清点的
            $rules['commodities'] = [
                'required',
                'array',
            ];
            $rules['commodities.*.id'] = [
                'required',
                'numeric',
            ];
            $rules['commodities.*.unqualified_count'] = [
                'integer',
                'min:0',
            ];
            $rules['commodities.*.count'] = [
//                'required',
                'integer',
                'min:0',
                'max:100000'
            ];
            $weightAndLenghtRule = [
                'numeric',
                'gt:0',
                'max:999999',
            ];
            $rules['commodities.*.weight'] = $weightAndLenghtRule;
            $rules['commodities.*.length'] = $weightAndLenghtRule;
            $rules['commodities.*.width'] = $weightAndLenghtRule;
            $rules['commodities.*.height'] = $weightAndLenghtRule;
        }
        return $rules;
    }

    public function messages()
    {
        return [
            'commodities.*.id.required' => '商品ID字段必须传递',
            'commodities.*.id.numeric' => '商品ID字段格式错误',
            'commodities.*.count.required' => '商品数量不能为空',
            'commodities.*.count.integer' => '商品数量格式错误，请填写数字',
            'commodities.*.unqualified_count.integer' => '废弃数量格式错误，请填写数字',
            'commodities.*.unqualified_count.min' => '废弃数量必须大等于0',
            'commodities.*.count.min' => '商品数量必须大于1',
            'commodities.*.count.max' => '上架商品数量不能超过10万',
            'commodities.*.weight.gt' => '重量不能小于等于0',
            'commodities.*.length.gt' => '长度不能小于等于0',
            'commodities.*.width.gt' => '宽度不能小于等于0',
            'commodities.*.height.gt' => '高度不能小于等于0',
            'commodities.*.weight.max' => '重量最大值为999,999，请检查是否超出最大值',
            'commodities.*.length.max' => '长度最大值为100,000,000，请检查是否超出最大值',
            'commodities.*.width.max' => '宽度最大值为100,000,000，请检查是否超出最大值',
            'commodities.*.height.max' => '高度最大值为100,000,000，请检查是否超出最大值',
            'commodities.required' => '请填写清点数据',
            'commodities.array' => '清点数据格式不正确',
            'loadType.in' => '选定的装载类型是无效的',
        ];
    }
}
