<?php

namespace App\Http\Requests\Admin\WarehouseBindChannel;

use App\OutboundOrder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveRequest extends FormRequest
{
    public function rules()
    {
        return [
            'warehouse_id' => [
                'required',
                'integer',
                'min:1',
            ],
            'channels' => [
                'required',
                'array'
            ],
            'channels.*.key' => [
                'required',
                'string'
            ],
            'channels.*.is_support_outbound_create' => [
                'required',
                'boolean'
            ],
            'channels.*.is_support_return_create' => [
                'required',
                'boolean'
            ],
            'channels.*.supported_outbound_types' => [
                'nullable',
                'array'
            ],
            'channels.*.supported_outbound_types.*' => [
                'string',
                Rule::in([
                    OutboundOrder::TYPE_OUTBOUND_ORDER,
                    OutboundOrder::TYPE_CUSTOMER_LABEL,
                    OutboundOrder::TYPE_BILL_TO_THIRD,
                    OutboundOrder::TYPE_TRANSFER,
                ])
            ],
        ];
    }
}
