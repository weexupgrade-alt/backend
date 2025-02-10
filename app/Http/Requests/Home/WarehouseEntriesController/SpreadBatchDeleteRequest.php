<?php

namespace App\Http\Requests\Home\WarehouseEntriesController;

use App\InboundOrder;
use Illuminate\Foundation\Http\FormRequest;

class SpreadBatchDeleteRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'state' => [
                'bail',
                'required',
                'string',
                function ($attribute, $value, $fail) {
                    //只有某些状态的订单可以作废。
                    //目前用户访问列表的时候，默认是草稿
                    if (!in_array($value, [InboundOrder::STATE_DRAFT])) {
                        return $fail('请先选择合适的状态。');
                    }
                },
            ]
        ];
    }

    public function messages()
    {
        return [
            'state.required' => '状态字段为必填项。',
            'state.string' => '状态必须为字符串格式。',
        ];
    }
}
