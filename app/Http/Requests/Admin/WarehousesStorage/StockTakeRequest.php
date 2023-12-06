<?php

namespace App\Http\Requests\Admin\WarehousesStorage;

use App\WarehouseEntriesStocktake;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StockTakeRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'source_id' => [
                'required',
                'numeric',
            ],
            'source_type' => [
                'required',
                'string',
                Rule::in(WarehouseEntriesStocktake::getSourceList())
            ],
            'commodities' => [
                'required',
                'array',
            ],
            'commodities.*.id' => [
                'required',
                'numeric',
            ],
            'commodities.*.unqualified_count' => [
                'numeric',
                'min:0',
            ],
            'commodities.*.count' => [
                'required',
                'numeric',
                'min:1',
                'max:100000'
            ],
            'container_standard' => [
                'string',
            ],
            'has_live_unloading_charge' => [
                'bool',
            ],
        ];
    }

    public function messages()
    {
        return [
            'commodities.*.id.required' => '商品ID字段必须传递',
            'commodities.*.id.numeric' => '商品ID字段格式错误',
            'commodities.*.count.required' => '商品数量不能为空',
            'commodities.*.count.numeric' => '商品数量格式错误，请填写数字',
            'commodities.*.unqualified_count.numeric' => '废弃数量格式错误，请填写数字',
            'commodities.*.unqualified_count.min' => '废弃数量必须大等于0',
            'commodities.*.count.min' => '商品数量必须大于1',
            'commodities.*.count.max' => '上架商品数量不能超过10万',
            'commodities.required' => '请填写清点数据',
            'commodities.array' => '清点数据格式不正确',
        ];
    }
}
