<?php

namespace App\Http\Requests\Api\V3;

use App\Rules\ERPSupportedValidation;
use Illuminate\Foundation\Http\FormRequest;

class GetTrackStatusRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'erpName'              => ['required', 'string', new ERPSupportedValidation()],
            'shippingChannelKey'   => 'required|string',
            'multiTrackingNumbers' => 'required|string',
        ];
    }

    public function messages(): array
    {
        return [
            'erpName.required'              => 'ERP名称必须填写',
            'erpName.string'                => 'ERP名称必须是字符串',
            'multiTrackingNumbers.string'   => '运单号或柜号必须是字符串',
            'multiTrackingNumbers.required' => '运单号或柜号必须填写',
            'shippingChannelKey.required'   => '物流渠道必须填写',
            'shippingChannelKey.string'     => '物流渠道必须是字符串',
        ];
    }
}
