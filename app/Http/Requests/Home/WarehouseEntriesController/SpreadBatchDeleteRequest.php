<?php

namespace App\Http\Requests\Home\WarehouseEntriesController;

use App\Helper;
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
                        return $fail(Helper::trans('warehouse-entries.spread-batch-delete.choose-appropriate-state'));
                    }
                },
            ]
        ];
    }

    public function messages()
    {
        return [
            'state.required' => Helper::trans('warehouse-entries.spread-batch-delete.state-required'),
            'state.string' => Helper::trans('warehouse-entries.spread-batch-delete.state-must-be-string'),
        ];
    }
}
