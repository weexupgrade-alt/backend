<?php

namespace App\Http\Requests\Api\V3;

use App\Rules\ERPSupportedValidation;
use Illuminate\Foundation\Http\FormRequest;

class ShippingChargeCalculateRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'erpName'     => ['required', 'string', new ERPSupportedValidation()],
            'countryCode' => 'required',
            'postalCode'  => 'required',
            'weight'      => 'required|numeric',
            'length'      => 'required|numeric',
            'height'      => 'required|numeric',
            'width'       => 'required|numeric',
            'state'       => 'required',
        ];
    }

    public function messages(): array
    {
        return [
            'countryCode.required' => '国家代码为必填项',
            'postalCode.required'  => '邮政编码为必填项',
            'weight.required'      => '重量为必填项',
            'weight.numeric'       => '重量必需是数字',
            'length.required'      => '长度为必填项',
            'length.numeric'       => '长度必需是数字',
            'height.required'      => '高为必填项',
            'height.numeric'       => '高必需是数字',
            'width.required'       => '宽为必填项',
            'width.numeric'        => '宽必需是数字',
            'state.required'       => '州为必填项',
            'erpName.required'     => 'ERP名称必需填写',
            'erpName.string'       => 'ERP名称必需是字符串',
        ];
    }
}
