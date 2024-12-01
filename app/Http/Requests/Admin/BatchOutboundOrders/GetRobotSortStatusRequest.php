<?php

namespace App\Http\Requests\Admin\BatchOutboundOrders;

use App\OutboundOrderPickingBatch;
use App\BulkOutboundOrder;
use App\Http\Requests\Request;
use App\OutboundOrder;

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
                        return $fail($this->attributes()[$attribute] . '不存在');
                    }

                    if (OutboundOrderPickingBatch::SORT_WITH_ROBOT != $batchOutboundOrder->sort_with) {
                        return $fail($this->attributes()[$attribute] . '不是「机器人拣货」不支持该查询');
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
