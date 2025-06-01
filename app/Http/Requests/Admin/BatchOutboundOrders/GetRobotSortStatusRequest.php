<?php

namespace App\Http\Requests\Admin\BatchOutboundOrders;

use App\BulkOutboundOrder;
use App\Helper;
use App\Http\Requests\Request;
use App\OutboundOrder;
use App\OutboundOrderPickingBatch;

class GetRobotSortStatusRequest extends Request
{
    /**
     * Defining the URL parameters (e.g, `/user/{id}`) allows applying
     * validation rules on them and allows accessing them like request data.
     *
     * @var  array
     */
    protected $urlParameters = [
        'id',
    ];

    public function rules(): array
    {
        return [
            'id' => [
                'required',
                'integer',
                'bail',
                function ($attribute, $value, $fail) {
                    if (
                        !$batchOutboundOrder = OutboundOrderPickingBatch::query()
                            ->where('id', $value)
                            ->whereIn('batchable_type', [OutboundOrder::class,BulkOutboundOrder::class])
                            ->first()
                    ) {
                        return $fail(Helper::trans('batch-outbound-orders.get-robot-sort-status.not-exist', ['attribute' => $this->attributes()[$attribute]]));
                    }

                    if (OutboundOrderPickingBatch::SORT_WITH_ROBOT != $batchOutboundOrder->sort_with) {
                        return $fail(Helper::trans('batch-outbound-orders.get-robot-sort-status.not-robot-picking', ['attribute' => $this->attributes()[$attribute]]));
                    }
                    $this->offsetSet('batchOutboundOrder', $batchOutboundOrder);
                },
            ]
        ];
    }

    public function attributes(): array
    {
        return OutboundOrderPickingBatch::$validationAttributes;
    }
}
