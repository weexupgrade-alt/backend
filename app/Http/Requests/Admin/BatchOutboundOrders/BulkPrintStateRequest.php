<?php

namespace App\Http\Requests\Admin\BatchOutboundOrders;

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
            'id.required' => '批次ID为空，无法查询',
            'id.integer' => '批次ID 必须是个整数',
            'id.min' => '批次ID 不能小于1',
        ];
    }
}
