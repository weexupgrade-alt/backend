<?php

namespace App\Http\Requests\Admin\OutboundOrderDeliveriesController;

use App\Helper;
use App\OutboundOrder;
use App\Rules\SnowflakeId;
use App\Http\Requests\Request;

class AddressSaveRequest extends Request
{
    public function rules()
    {
        return [
            'id' => [
                'required',
                'integer',
                'bail',
                new SnowflakeId('id'),
                function ($attribute, $value, $fail) {
                    $order = OutboundOrder::query()->find($value);
                    if (empty($order)) {
                        return $fail(Helper::trans('outbound-order-deliveries.address-save.order-not-exist'));
                    }
                    $this->offsetSet('order', $order);
                },
            ],
            'company_name' => [
                'required',
                'string',
            ],
            'country' => [
                'required',
                'string',
            ],
            'state' => [
                'required',
                'string',
            ],
            'city' => [
                'required',
                'string',
            ],
            'street1' => [
                'required',
                'string',
            ],
            'street2' => [
                'nullable',
                'string',
            ],
            'street3' => [
                'nullable',
                'string',
            ],
            'postal_code' => [
                'required',
                'string',
            ],
        ];
    }

    public function messages()
    {
        return [
            'state.required' => Helper::trans('outbound-order-deliveries.address-save.state-required')
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge([
            'id' => $this->route('id'),
        ]);
    }
}
