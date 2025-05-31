<?php

namespace App\Http\Requests\Home\OutboundOrdersController;

use App\Helper;
use App\OutboundOrder;
use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class SpreadBatchDeleteRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'ids'          => [
                'nullable',
                'array',
            ],
            'ids.*'        => [
                'nullable',
                'bail',
                'integer',
                'min:1',
                new SnowflakeId('id'),
            ],
            'currentState' => [
                'nullable',
                'string',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'ids.required'          => Helper::trans('outbound-orders.spread-batch-delete.select-order'),
            'ids.array'             => Helper::trans('outbound-orders.spread-batch-delete.invalid-params'),
            'ids.*.required'        => Helper::trans('outbound-orders.spread-batch-delete.select-order'),
            'ids.*.integer'         => Helper::trans('outbound-orders.spread-batch-delete.invalid-params'),
            'ids.*.min'             => Helper::trans('outbound-orders.spread-batch-delete.invalid-params'),
            'currentState.required' => Helper::trans('outbound-orders.spread-batch-delete.invalid-state'),
            'currentState.string'   => Helper::trans('outbound-orders.spread-batch-delete.invalid-state'),
            'currentState.in'       => Helper::trans('outbound-orders.spread-batch-delete.select-state'),
        ];
    }
}
