<?php

namespace App\Http\Requests\Home\OutboundOrdersController;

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
            'ids.required'          => '请选择要确认的出库单',
            'ids.array'             => '出库单参数错误',
            'ids.*.required'        => '请选择要确认的出库单',
            'ids.*.integer'         => '出库单参数错误',
            'ids.*.min'             => '出库单参数错误',
            'currentState.required' => '当前状态参数错误',
            'currentState.string'   => '当前状态参数错误',
            'currentState.in'       => '请先选择合适的状态。',
        ];
    }
}
