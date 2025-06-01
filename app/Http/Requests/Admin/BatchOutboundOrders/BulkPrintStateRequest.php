<?php

namespace App\Http\Requests\Admin\BatchOutboundOrders;

use App\Helper;
use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class BulkPrintStateRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'id' => [
                'required',
                'integer',
                'min:1',
                new SnowflakeId('id'),
                'bail',
            ]
        ];
    }

    public function messages(): array
    {
        return [
            'id.required' => Helper::trans('batch-outbound-orders.bulk-print-state.id-empty'),
            'id.integer' => Helper::trans('batch-outbound-orders.bulk-print-state.id-integer'),
            'id.min' => Helper::trans('batch-outbound-orders.bulk-print-state.id-min'),
        ];
    }
}
