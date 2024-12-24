<?php

namespace App\Http\Requests\Api\V3;

use Illuminate\Foundation\Http\FormRequest;

class CommoditiesIndexRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'barCode'  => 'string',
            'SKU'      => 'string',
            'name'     => 'string',
            'isEnabled' => 'string|in:enabled,disabled',
            'erpName'  => 'required|string',
        ];
    }

    public function messages(): array
    {
        return [
            'barCode.string'   => '条形码必须是字符串',
            'SKU.string'       => 'SKU必须是字符串',
            'name.string'      => '名称必须是字符串',
            'erpName.required' => 'ERP名称必须填写',
            'erpName.string'   => 'ERP名称必须是字符串',
            'isEnabled.string' => '状态必须是字符串',
            'isEnabled.in'     => '状态必须是enabled或disabled',
        ];
    }
}
