<?php

namespace App\Http\Requests\Admin\BatchOutboundOrders;

use App\BatchOutboundOrder;
use App\Http\Requests\Request;
use App\OutboundOrder;

class SortWithRobotRequest extends Request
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
            'id'    => [
                'required',
                'integer',
                'bail',
                function ($attribute, $value, $fail) {
                    if (
                        !$batchOutboundOrder = BatchOutboundOrder::query()
                            ->where([
                                ['id', $value],
                                ['batchable_type', OutboundOrder::class],
                            ])
                            ->first()
                    ) {
                        return $fail($this->attributes()[$attribute] . '不存在');
                    }

                    if (BatchOutboundOrder::SORT_WITH_MANUAL != $batchOutboundOrder->sort_with) {
                        return $fail($this->attributes()[$attribute] . '不是「人工拣货」不支持创建机器人分拣');
                    }

                    if (BatchOutboundOrder::STATE_SORTING != $batchOutboundOrder->state) {
                        return $fail($this->attributes()[$attribute] . '不是「分拣中状态」不支持创建机器人分拣');
                    }

                    if (BatchOutboundOrder::SORT_AREA_RACK != $batchOutboundOrder->sort_area) {
                        return $fail($this->attributes()[$attribute] . '不是「纯流通区拣货」不支持创建机器人分拣');
                    }

                    $this->offsetSet('batchOutboundOrder', $batchOutboundOrder);
                }
            ],
            'isHold' => 'boolean'
        ];
    }

    public function attributes(): array
    {
        return BatchOutboundOrder::$validationAttributes;
    }
}
