<?php

namespace App\Http\Requests\Api\V3;

use App\Helper;
use App\Rules\ValidBase64;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CommoditiesCreateRequest extends FormRequest
{
    /**
     * @return array
     * {
     * "barCode": "20250709tiaoma", // 条码 非必填 当前产品上已贴的条码、FNSKU或其他可扫描的条码
     * "SKU": "20250709sku", // SKU 必填，由数字、英文字母、英文中划线和下划线组成，不能有空格。且字数不得低于5个字符，不得超过35个字符
     * "declareChineseName": "中文名称", // 中文名称 必填项,产品的中文名称或者海关申报的中文名称,请如实填写。
     * "declareEnglishName": "English 名称", // 英文名称 必填项,产品的英文名称或者海关申报的英文名称,请如实填写。
     * "declareValue": "8.88", // 申报价值 必填项,产品成本价值或者海关申报价格,单位为美金,只可填阿拉伯数字,请如实填写。
     * "weight": "1", // 重量 必填项,单个产品带包装的重量,单位为克,只可填数字,请如实填写。
     * "length": "2", // 长度 必填项,单个产品带包装的长,单位为厘米,只可填数字,请如实填写。
     * "height": "4", // 高度 必填项,单个产品带包装的高,单位为厘米,只可填数字,请如实填写。
     * "width": "3", // 宽度 必填项,单个产品带包装的宽,单位为厘米,只可填数字,请如实填写。
     * "category_id": 3, // 分类 id 必填 产品的分类信息，必须是已存在的分类 ID config('commodity_categories') 里面存在的 id
     * "state": "enabled", // "enabled" or "disabled" 必填项,是否在当前系统内启用此SKU
     * "hasBattery": true, // 是否含有电池 bool类型 必填项,请如实选择是否含有电池,如隐瞒电池导致存储不当,损失将由客户承担。
     * "description": "描述", // 产品描述 非必填项,产品用途或者性能的简短描述。
     * "platformSKU": "pingtai-sku", // 平台 SKU 非必填项,销售平台的SKU。
     * "hsCode": "hctiaoma", // 海关编码 非必填项,产品的海关编码。 参考：https://hts.usitc.gov/
     * "provenance": "中国产", // 产地 非必填项,产品的原产地。
     * "image": "commodities/2025/07/57efd84b-d88d-467a-90f6-ed0f66f285ea"// 图片 URL
     * "url": "http://baidu.com", // 产品链接 非必填项,产品的网络链接。
     * "lower_than": "888", // 库存提醒 非必填项,产品库存低于某数值时,系统将发送库存提醒。
     * }
     */
    public function rules(): array
    {
        // 获取所有有效 category_id
        $categoryIds = array_column(config('commodity_categories'), 'id');

        return array_merge([
            'barCode' => [
                'nullable',
                'letters',
                'min:5',
                'max:20',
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
            'declareEnglishName' => ['required', 'string', 'max:255', 'not_regex:/[\n\r\t]/', 'regex:/^[a-zA-Z0-9\s\-_.(),&\/\\\\]+$/u'],
            'declareChineseName' => ['required', 'string', 'max:255', 'not_regex:/[\n\r\t]/'],
            'categoryId' => [
                'required',
                Rule::in($categoryIds)
            ],
            'declareValue' => ['required', 'numeric', 'between:0.01,999999.99'],
            'weight' => ['required', 'numeric', 'between:0.01,999999.99'],
            'length' => ['required', 'numeric', 'between:0.01,999999.99'],
            'height' => ['required', 'numeric', 'between:0.01,999999.99'],
            'width' => ['required', 'numeric', 'between:0.01,999999.99'],
            'state' => ['required', Rule::in(['enabled', 'disabled'])],
            'hasBattery' => [
                'required',
                Rule::in(GeneralParameterValidationParams::$validateBoolean),
            ],
            'description' => ['nullable', 'string', 'max:255', 'not_regex:/[\n\r\t]/'],
            'platformSKU' => ['nullable', 'string', 'max:255', 'not_regex:/[\n\r\t]/'],
            'hsCode' => ['nullable', 'string', 'max:255', 'not_regex:/[\n\r\t]/'],
            'provenance' => ['nullable', 'string', 'max:255', 'not_regex:/[\n\r\t]/'],
            'imageBase64' => [
                'nullable',
                'string',
                new ValidBase64(
                    ['jpg', 'jpeg', 'gif', 'bmp', 'png', 'pdf'],
                    Helper::trans('imageBase64.invalid-base64-image')
                )
            ], // 图片 base64 编码
            'url' => ['nullable', 'url'],
            'lowerThan' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
        ], GeneralParameterValidationParams::validateErpName());
    }

    public function messages(): array
    {
        return array_merge([
            'barCode.regex' => Helper::trans('commodities.update.barcode-regex'),
            'barCode.min' => Helper::trans('commodities.update.barcode-min'),
            'barCode.max' => Helper::trans('commodities.update.barcode-max'),
            'barCode.unique' => Helper::trans('commodities.update.barcode-unique'),

            'SKU.regex' => Helper::trans('commodities.update.sku-regex'),
            'SKU.min' => Helper::trans('commodities.update.sku-min'),
            'SKU.max' => Helper::trans('commodities.update.sku-max'),
            'SKU.unique' => Helper::trans('commodities.update.sku-unique'),

            'declareEnglishName.required' => Helper::trans('commodities.store.english-name-required'),
            'declareEnglishName.max' => Helper::trans('commodities.store.english-name-max-length'),
            'declareEnglishName.not_regex' => Helper::trans('commodities.store.english-name-invalid-chars'),
            'declareEnglishName.regex'     => Helper::trans('commodities.update.declare-english-name-regex'),

            'declareChineseName.required' => Helper::trans('commodities.store.chinese-name-required'),
            'declareChineseName.max' => Helper::trans('commodities.store.chinese-name-max-length'),
            'declareChineseName.not_regex' => Helper::trans('commodities.store.chinese-name-invalid-chars'),

            'declareValue.required' => Helper::trans('commodities.store.declare-value-required'),
            'declareValue.numeric' => Helper::trans('commodities.store.declare-value-numeric'),
            'declareValue.between' => Helper::trans('commodities.store.declare-between'),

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

            'categoryId.required' => Helper::trans('commodities.store.category-id-required'),
            'categoryId.in' => Helper::trans('commodities.store.category-id-in'),

            'hasBattery.required' => Helper::trans('commodities.has_battery'),

            'state.required' => Helper::trans('warehouse-entries.spread-batch-delete.state-required'),
            'state.in' => Helper::trans('commodities-index.status-must-be-enabled-or-disabled'),

            'description.string' => Helper::trans('commodities.store.description-string'),
            'description.not_regex' => Helper::trans('commodities.store.description-not-regex'),

            'platformSKU.string' => Helper::trans('commodities.store.platformSKU-string'),
            'platformSKU.not_regex' => Helper::trans('commodities.store.platformSKU-not-regex'),

            'hsCode.string' => Helper::trans('commodities.store.hsCode-string'),
            'hsCode.not_regex' => Helper::trans('commodities.store.hsCode-not-regex'),

            'provenance.string' => Helper::trans('commodities.store.provenance-string'),
            'provenance.not_regex' => Helper::trans('commodities.store.provenance-not-regex'),

            'imageBase64.string' => Helper::trans('imageBase64.string'),
        ], GeneralParameterValidationParams::validateErpNameMessage());
    }
}
