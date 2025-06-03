<?php

namespace App\Http\Requests\Admin\OutboundOrdersController;

use App\Exceptions\LogicException;
use App\Helper;
use App\OutboundOrder;
use Illuminate\Foundation\Http\FormRequest;

class SpreadBatchDeleteRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'queryState' => [
                'required',
                function ($attribute, $value, $fail) {
                    //只有某些状态的订单可以作废。
                    if (!in_array($value, OutboundOrder::adminCanDeleteStates())) {
                        throw new LogicException(Helper::trans('outbound-orders.spread-batch-delete.invalid-state'));
                    }
                }
            ]
        ];
    }
}
