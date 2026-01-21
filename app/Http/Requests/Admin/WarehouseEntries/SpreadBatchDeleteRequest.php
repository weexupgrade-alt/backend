<?php

namespace App\Http\Requests\Admin\WarehouseEntries;

use App\Helper;
use App\InboundOrder;
use App\Http\Requests\Request;

class SpreadBatchDeleteRequest extends Request
{
    public function rules(): array
    {
        return [
            'state' => [
                'bail',
                'required',
                'string',
                function ($attribute, $value, $fail) {
                    if (!in_array($value, InboundOrder::adminCanDeleteStates())) {
                        return $fail(Helper::trans('warehouse-entries.spread-batch-delete.please-select-valid-state'));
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
