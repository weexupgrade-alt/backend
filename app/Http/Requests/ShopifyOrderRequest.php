<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ShopifyOrderRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            '*.consigneeAddress.postal_code' => 'required|numeric',
            '*.consigneeAddress.country' => 'required|string',
            '*.consigneeAddress.city' => 'required|string',
            '*.consigneeAddress.state' => 'required|string',
            '*.consigneeAddress.street1' => 'required|string',
            '*.consigneeAddress.street2' => 'required|string',
            '*.consigneeAddress.contact_name' => 'required|string',

            '*.items.*.count' => 'required|numeric',
            '*.items.*.shopifyId' => 'required',
            '*.orderType' => 'required',
        ];
    }
}
