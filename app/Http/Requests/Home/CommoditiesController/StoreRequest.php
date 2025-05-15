<?php

namespace App\Http\Requests\Home\CommoditiesController;

use App\Http\Requests\Request;
use Illuminate\Validation\Rule;
use App\Helper;

class StoreRequest extends Request
{
    public function rules(): array
    {
        //打印传过来的值
        return [
            'barCode' => [
                'nullable',
                'letters',
                'min:5',
                'max:35',
                'regex:/^[a-zA-Z\pN_-_-]+$/u', // 仅允许字母、数字、下划线和短横线
                Rule::unique('commodities')->whereNull('deleted_at'), // 保证唯一性
            ],
            'SKU' => [
                'required',
                'min:5',
                'max:35',
                'regex:/^[a-zA-Z\pN_-_-]+$/u',
                Rule::unique('commodities')->whereNull('deleted_at'),
            ],
            'declareEnglishName' => ['required', 'string', 'max:255', 'not_regex:/[\n\r\t]/'],
            'declareChineseName' => ['required', 'string', 'max:255', 'not_regex:/[\n\r\t]/'],
            'declareValue' => ['required', 'numeric', 'min:0.01'],
            'weight' => ['required', 'numeric', 'between:0.01,999999.99'],
            'length' => ['required', 'numeric', 'between:0.01,999999.99'],
            'height' => ['required', 'numeric', 'between:0.01,999999.99'],
            'width' => ['required', 'numeric', 'between:0.01,999999.99'],
            'category_id' => ['required'],
        ];
    }

    public function messages()
    {
        return [
            'barCode.regex' => Helper::trans('commodities.store.barcode-invalid-chars'),
            'barCode.min' => Helper::trans('commodities.store.barcode-min-length'),
            'barCode.max' => Helper::trans('commodities.store.barcode-max-length'),
            'barCode.unique' => Helper::trans('commodities.store.barcode-exists'),

            'SKU.regex' => Helper::trans('commodities.store.sku-invalid-chars'),
            'SKU.min' => Helper::trans('commodities.store.sku-min-length'),
            'SKU.max' => Helper::trans('commodities.store.sku-max-length'),
            'SKU.unique' => Helper::trans('commodities.store.sku-exists'),

            'declareEnglishName.required' => Helper::trans('commodities.store.english-name-required'),
            'declareEnglishName.max' => Helper::trans('commodities.store.english-name-max-length'),
            'declareEnglishName.not_regex' => Helper::trans('commodities.store.english-name-invalid-chars'),

            'declareChineseName.required' => Helper::trans('commodities.store.chinese-name-required'),
            'declareChineseName.max' => Helper::trans('commodities.store.chinese-name-max-length'),
            'declareChineseName.not_regex' => Helper::trans('commodities.store.chinese-name-invalid-chars'),

            'declareValue.required' => Helper::trans('commodities.store.declare-value-required'),
            'declareValue.numeric' => Helper::trans('commodities.store.declare-value-numeric'),
            'declareValue.min' => Helper::trans('commodities.store.declare-value-min'),

            'weight.required' => Helper::trans('commodities.store.weight-required'),
            'weight.numeric' => Helper::trans('commodities.store.weight-numeric'),
            'weight.between' => Helper::trans('commodities.store.weight-between'),

            'height.required' => Helper::trans('commodities.store.height-required'),
            'height.numeric' => Helper::trans('commodities.store.height-numeric'),
            'height.between' => Helper::trans('commodities.store.height-between'),

            'width.required' => Helper::trans('commodities.store.width-required'),
            'width.numeric' => Helper::trans('commodities.store.width-numeric'),
            'width.between' => Helper::trans('commodities.store.width-between'),

            'length.required' => Helper::trans('commodities.store.length-required'),
            'length.numeric' => Helper::trans('commodities.store.length-numeric'),
            'length.between' => Helper::trans('commodities.store.length-between'),

            'category_id.required' => Helper::trans('commodities.store.category-id-required'),
        ];
    }
}
