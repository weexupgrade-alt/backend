<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class OutboundOrderRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        // @whj-notice: 之后需要处理接口校验
        return [
            // 'shipping_channel_key' => 'required',
            // 'consigneeAddress.postal_code' => 'required|alpha_dash',
            // 'consigneeAddress.country' => 'required|string',
            // 'consigneeAddress.city' => 'required|string',
            // 'consigneeAddress.state' => 'required|string',
            // 'consigneeAddress.street1' => 'required|string',
            // 'consigneeAddress.street2' => 'nullable|string',
            // 'consigneeAddress.contact_name' => 'required|string',
            // 'items.*.count' => 'required|numeric',
            // 'items.*.key' => 'required',
        ];
    }
    public function messages()
    {
        return [
            'items.*.count.required' => '产品数量必须填写',
            'consigneeAddress.postal_code.required' => '邮编必须填写',
            'consigneeAddress.country.required' => '国家/地区必须填写',
            'consigneeAddress.city.required' => '城市必须填写',
            'consigneeAddress.state.required' => '省份/州必须填写',
            'consigneeAddress.street1.required' => '地址必须填写',
            'consigneeAddress.contact_name.required' => '姓名必须填写',
        ];
    }
}
