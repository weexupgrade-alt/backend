<?php

namespace App\Http\Requests\Admin\BatchOutboundOrders;

use App\BatchOutboundOrder;
use App\Http\Requests\Request;
use App\OutboundOrder;
use Illuminate\Support\Facades\Cache;

class BatchSortWithRobotRequest extends Request
{
    public function rules(): array
    {
        return [
            'batchIds' => [
                'required',
                'array',
                'bail',
                function ($attribute, $value, $fail) {

                    $batchOutboundOrders = BatchOutboundOrder::query()
                        ->whereIn('id', $value)
                        ->where('batchable_type', OutboundOrder::class)
                        ->orderByDesc('id')
                        ->get();

                    if (0 == $batchOutboundOrders->count()) {
                        return $fail('未查询到有效的拣货批次');
                    }

                    foreach ($batchOutboundOrders as $batchOutboundOrder) {
                        // 是否存在机器人作业
                        if ($batchOutboundOrder->robotOrderJobs()->count() > 0) {
                            return $fail($this->attributes()['id'] . '-' . $batchOutboundOrder->id . '-已存在机器人作业，请勿重复操作');
                        }

                        // 是否上锁
                        if (Cache::get('batch_create_robot_job_' . $batchOutboundOrder->id)) {
                            return $fail($this->attributes()['id'] . '-' . $batchOutboundOrder->id . '-机器人作业创建中，请勿重复操作');
                        }

                        if (BatchOutboundOrder::STATE_SORTING != $batchOutboundOrder->state) {
                            return $fail($this->attributes()['id'] . '-' . $batchOutboundOrder->id . '-不是「分拣中状态」不支持机创建器人分拣');
                        }

                        if (BatchOutboundOrder::SORT_AREA_RACK != $batchOutboundOrder->sort_area) {
                            return $fail($this->attributes()['id'] . '-' . $batchOutboundOrder->id . '-不是「纯流通区拣货」不支持创建机器人分拣');
                        }
                    }
                    $this->offsetSet('batchOutboundOrders', $batchOutboundOrders);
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
