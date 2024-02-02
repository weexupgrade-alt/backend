<?php

namespace App\Http\Requests\Admin\BatchOutboundOrders;

use App\BatchOutboundOrder;
use App\Http\Requests\Request;
use App\OutboundOrder;
use Illuminate\Support\Facades\Cache;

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

                    // 非机器人拣货批次不支持创建机器作业
                    if (BatchOutboundOrder::SORT_WITH_ROBOT != $batchOutboundOrder->sort_with) {
                        return $fail($this->attributes()[$attribute] . '不是「机器人拣货批次」不支持创建机器人作业');
                    }

                    // 是否存在机器人作业
                    if ($batchOutboundOrder->robotOrderJobs()->count() > 0) {
                        return $fail($this->attributes()[$attribute] . '已存在机器人作业，请勿重复操作');
                    }

                    // 是否上锁
                    if (Cache::get('batch_create_robot_job_' . $batchOutboundOrder->id)) {
                        return $fail($this->attributes()[$attribute] . '机器人作业创建中，请勿重复操作');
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
