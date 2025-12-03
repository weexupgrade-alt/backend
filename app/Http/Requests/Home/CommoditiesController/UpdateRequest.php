<?php

namespace App\Http\Requests\Home\CommoditiesController;

use App\Helper;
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
                'max:20',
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
            'declareEnglishName' => ['required', 'string', 'max:255', 'not_regex:/[\n\r\t]/', 'regex:/^[a-zA-Z0-9\s\-_.(),&\/\\\\]+$/u'],// 只允许字母、数字、特定符号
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
            'id.required' => Helper::trans('commodities.update.id-required'),
            'id.integer'  => Helper::trans('commodities.update.id-integer'),
            'id.min'      => Helper::trans('commodities.update.id-min'),

            'barCode.regex'  => Helper::trans('commodities.update.barcode-regex'),
            'barCode.min'    => Helper::trans('commodities.update.barcode-min'),
            'barCode.max'    => Helper::trans('commodities.update.barcode-max'),
            'barCode.unique' => Helper::trans('commodities.update.barcode-unique'),

            'SKU.regex'  => Helper::trans('commodities.update.sku-regex'),
            'SKU.min'    => Helper::trans('commodities.update.sku-min'),
            'SKU.max'    => Helper::trans('commodities.update.sku-max'),
            'SKU.unique' => Helper::trans('commodities.update.sku-unique'),

            'declareEnglishName.required'  => Helper::trans('commodities.update.declare-english-name-required'),
            'declareEnglishName.max'       => Helper::trans('commodities.update.declare-english-name-max'),
            'declareEnglishName.not_regex' => Helper::trans('commodities.update.declare-english-name-not-regex'),
            'declareEnglishName.regex'     => Helper::trans('commodities.update.declare-english-name-regex'),

            'declareChineseName.required' => Helper::trans('commodities.update.declare-chinese-name-required'),
            'declareChineseName.max'      => Helper::trans('commodities.update.declare-chinese-name-max'),
            'declareChineseName.not_regex' => Helper::trans('commodities.update.declare-chinese-name-not-regex'),

            'declareValue.required' => Helper::trans('commodities.update.declare-value-required'),
            'declareValue.numeric'  => Helper::trans('commodities.update.declare-value-numeric'),
            'declareValue.min'      => Helper::trans('commodities.update.declare-value-min'),

            'weight.required' => Helper::trans('commodities.update.weight-required'),
            'weight.numeric'  => Helper::trans('commodities.update.weight-numeric'),
            'weight.between'  => Helper::trans('commodities.update.weight-between'),

            'height.required' => Helper::trans('commodities.update.height-required'),
            'height.numeric'  => Helper::trans('commodities.update.height-numeric'),
            'height.between'  => Helper::trans('commodities.update.height-between'),

            'width.required' => Helper::trans('commodities.update.width-required'),
            'width.numeric'  => Helper::trans('commodities.update.width-numeric'),
            'width.between'  => Helper::trans('commodities.update.width-between'),

            'length.required' => Helper::trans('commodities.update.length-required'),
            'length.numeric'  => Helper::trans('commodities.update.length-numeric'),
            'length.between'  => Helper::trans('commodities.update.length-between'),

            'category_id.required' => Helper::trans('commodities.update.category-id-required'),
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => $this->route('commodity'),
        ]);
    }
}
