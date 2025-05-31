<?php

namespace App\Http\Requests\Home\OutboundOrdersController;

use App\Helper;
use App\OutboundOrder;
use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class SpreadBatchConfirmRequest extends FormRequest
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
            'ids.required'          => Helper::trans('spread-batch-confirm.ids.required.select-outbound'),
            'ids.array'             => Helper::trans('spread-batch-confirm.ids.array.invalid-format'),
            'ids.*.required'        => Helper::trans('spread-batch-confirm.ids.required.not-empty'),
            'ids.*.integer'         => Helper::trans('spread-batch-confirm.ids.integer.invalid-format'),
            'ids.*.min'             => Helper::trans('spread-batch-confirm.ids.min.at-least-one'),
            'currentState.required' => Helper::trans('spread-batch-confirm.currentState.required.required'),
            'currentState.string'   => Helper::trans('spread-batch-confirm.currentState.string.must-be-string'),
            'currentState.in'       => Helper::trans('spread-batch-confirm.currentState.in.select-proper-state'),
        ];
    }
}
