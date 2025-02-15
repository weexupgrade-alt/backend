<?php

namespace App\Http\Requests\Admin\OutboundOrderDeliveriesController;

use App\BulkOutboundOrder;
use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class AddressSaveRequest extends FormRequest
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
                    $order = BulkOutboundOrder::query()->find($value);
                    if (empty($order)) {
                        return $fail("订单不存在");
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
            'state.required' => 'state 字段必须填写'
        ];
    }

    protected function prepareForValidation()
    {
        $this->merge([
            'id' => $this->route('id'),
        ]);
    }
}
