<?php

namespace App\Http\Requests\Admin\CommoditiesController;

use App\Http\Requests\Request;
use App\Rules\SnowflakeId;
use Illuminate\Validation\Rule;

class UpdateRequest extends Request
{
    public function rules(): array
    {
        return [
            'id' => [
                'required',
                'integer',
                'min:1',
                new SnowflakeId('id'),
                'bail'
            ],
            // 如果当前 条码/SKU 小于5位 允许修改成小于5位的，但是不允许重复
            'barCode'            => [
                'nullable',
                'letters',
                'min:5',
                'max:35',
                'regex:/^[a-zA-Z\pN_-_-]+$/u',
                Rule::unique('commodities')->whereNotIn('id', [$this->route('commodity')])
                    ->whereNull('deleted_at'),
            ],
            'SKU'                => [
                'required',
                'min:5',
                'max:35',
                'regex:/^[a-zA-Z\pN_-_-]+$/u',
                Rule::unique('commodities')->whereNotIn('id', [$this->route('commodity')])
                    ->whereNull('deleted_at'),
            ],
            'declareEnglishName' => ['required', 'string', 'max:255', 'not_regex:/[\n\r\t]/'],
            'declareChineseName' => ['required', 'string', 'max:255', 'not_regex:/[\n\r\t]/'],
            'declareValue'       => ['required', 'numeric', 'min:0.01'],
            'weight'             => ['required', 'numeric', 'between:0.01,999999.99'],
            'length'             => ['required', 'numeric', 'between:0.01,999999.99'],
            'height'             => ['required', 'numeric', 'between:0.01,999999.99'],
            'width'              => ['required', 'numeric', 'between:0.01,999999.99'],
            'category_id'        => ['required'],
        ];
    }

    public function messages()
    {
        return [
            'id.required' => 'ID 不能为空',
            'id.integer'  => 'ID 必须是整数',
            'id.min'      => 'ID 不能小于 1',

            'barCode.regex'  => '条码只能包含字母、数字、下划线和短横线',
            'barCode.min'    => '条码长度不能少于 5 个字符',
            'barCode.max'    => '条码长度不能超过 35 个字符',
            'barCode.unique' => '条码 已存在',

            'SKU.regex'  => 'SKU 只能包含字母、数字、下划线和短横线',
            'SKU.min'    => 'SKU 长度不能少于 5 个字符',
            'SKU.max'    => 'SKU 长度不能超过 35 个字符',
            'SKU.unique' => 'SKU 已存在',

            'declareEnglishName.required' => '英文申报名称不能为空',
            'declareEnglishName.max'      => '英文申报名称长度不能超过 255 个字符',
            'declareEnglishName.not_regex' => '英文申报名称不能包含特殊字符',

            'declareChineseName.required' => '中文申报名称不能为空',
            'declareChineseName.max'      => '中文申报名称长度不能超过 255 个字符',
            'declareChineseName.not_regex' => '中文申报名称不能包含特殊字符',

            'declareValue.required' => '申报价值不能为空',
            'declareValue.numeric'  => '申报价值必须是数值',
            'declareValue.min'      => '申报价值必须大于 0.01',

            'weight.required' => '重量不能为空',
            'weight.numeric'  => '重量必须是数值',
            'weight.between'  => '重量必须在 0.01 到 999999.99 之间',

            'height.required' => '高度不能为空',
            'height.numeric'  => '高度必须是数值',
            'height.between'  => '高度必须在 0.01 到 999999.99 之间',

            'width.required' => '宽度不能为空',
            'width.numeric'  => '宽度必须是数值',
            'width.between'  => '宽度必须在 0.01 到 999999.99 之间',

            'length.required' => '长度不能为空',
            'length.numeric'  => '长度必须是数值',
            'length.between'  => '长度必须在 0.01 到 999999.99 之间',

            'category_id.required' => '分类 ID 不能为空',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => $this->route('commodity'),
        ]);
    }
}
