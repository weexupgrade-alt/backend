<?php

namespace App\Http\Requests\Api\V3;

use App\Rules\ERPSupportedValidation;
use Illuminate\Foundation\Http\FormRequest;

class CommoditiesIndexRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'barCodeOrSKU' => 'string',
            'name'         => 'string',
            'isEnabled'    => 'string|in:enabled,disabled',
            'erpName'      => ['required', 'string', new ERPSupportedValidation()],
        ];
    }

    public function messages(): array
    {
        return [
            'barCodeOrSKU.string' => '条形码/SKU必须是字符串',
            'name.string'         => '名称必须是字符串',
            'erpName.required'    => 'ERP名称必须填写',
            'erpName.string'      => 'ERP名称必须是字符串',
            'isEnabled.string'    => '状态必须是字符串',
            'isEnabled.in'        => '状态必须是enabled或disabled',
        ];
    }
}
