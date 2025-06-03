<?php

namespace App\Http\Requests;

use App\Helper;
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
            'items.*.count.required' => Helper::trans('outbound-order.messages.count-required'),
            'consigneeAddress.postal_code.required' => Helper::trans('outbound-order.messages.postal-code-required'),
            'consigneeAddress.country.required' => Helper::trans('outbound-order.messages.country-required'),
            'consigneeAddress.city.required' => Helper::trans('outbound-order.messages.city-required'),
            'consigneeAddress.state.required' => Helper::trans('outbound-order.messages.state-required'),
            'consigneeAddress.street1.required' => Helper::trans('outbound-order.messages.street-required'),
            'consigneeAddress.contact_name.required' => Helper::trans('outbound-order.messages.contact-name-required'),
        ];
    }
}
