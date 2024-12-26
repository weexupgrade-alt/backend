<?php

namespace App\Http\Requests\Api\V3;

use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Foundation\Http\FormRequest;

class GetTrackStatusRequest extends FormRequest
{
    protected array $shipperCode = [
        'DHL_EC_EXP', 'DHL_EC_MAX', 'ZIPTO_EXP', 'ZIPTO_EXP_PLUS'
    ];

    public function rules(): array
    {
        return array_merge([
            'shippingChannelKey'   => 'required|string|in:' . implode(',', $this->shipperCode),
            'multiTrackingNumbers' => 'required|string',
        ], GeneralParameterValidationParams::validateErpName());
    }

    public function messages(): array
    {
        return array_merge([
            'multiTrackingNumbers.string'   => '运单号或柜号必须是字符串',
            'multiTrackingNumbers.required' => '运单号或柜号必须填写',
            'shippingChannelKey.required'   => '物流渠道必须填写',
            'shippingChannelKey.string'     => '物流渠道必须是字符串',
            'shippingChannelKey.in'         => '渠道不可用，请选择其他渠道',
        ], GeneralParameterValidationParams::$validateErpNameMessage);
    }
}
