<?php

namespace App\Http\Requests\Api\V3;

use Illuminate\Foundation\Http\FormRequest;

class ShippingChargeCalculateRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'countryCode' => 'required',
            'postalCode'  => 'required',
            'weight'      => 'required|numeric',
            'length'      => 'required|numeric',
            'height'      => 'required|numeric',
            'width'       => 'required|numeric',
            'state'       => 'required',
            'erpName'     => 'required|string',
        ];
    }

    public function messages(): array
    {
        return [
            'countryCode.required' => '未填写国家代码',
            'postalCode.required'  => '未填写目的地邮编',
            'weight.required'      => '未填写重量',
            'weight.numeric'       => '重量必需是数字',
            'length.required'      => '未填写长度',
            'length.numeric'       => '长度必需是数字',
            'height.required'      => '未填写高',
            'height.numeric'       => '高必需是数字',
            'width.required'       => '未填写宽',
            'width.numeric'        => '宽必需是数字',
            'state.required'       => '未填写州',
            'erpName.required'     => 'ERP名称必需填写',
            'erpName.string'       => 'ERP名称必需是字符串',
        ];
    }
}
