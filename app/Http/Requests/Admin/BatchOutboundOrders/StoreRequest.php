<?php

namespace App\Http\Requests\Admin\BatchOutboundOrders;

use App\Http\Requests\Request;
use App\OutboundOrder;
use App\OutboundOrderPickingBatch;
use Illuminate\Validation\Rule;

class StoreRequest extends Request
{
    public function rules(): array
    {
        return [
            'ids' => [
                'required',
                'array',
                'bail',
            ],
            'orderType' => [
                'required',
                Rule::in([
                    OutboundOrder::TYPE_BILL_TO_THIRD,
                    OutboundOrder::TYPE_CUSTOMER_LABEL,
                    OutboundOrder::TYPE_OUTBOUND_ORDER,
                ])
            ],
            'sortWith' => [
                'nullable',
                Rule::in([
                    OutboundOrderPickingBatch::SORT_WITH_ROBOT,
                    OutboundOrderPickingBatch::SORT_WITH_MANUAL,
                    OutboundOrderPickingBatch::SORT_WITH_HYBRID,
                ])
            ]
        ];
    }

    public function attributes(): array
    {
        return OutboundOrderPickingBatch::$validationAttributes;
    }
}
