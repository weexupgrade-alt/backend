<?php

namespace App\Http\Requests\Admin\BatchOutboundOrders;

use App\Helper;
use App\BulkOutboundOrder;
use App\Http\Requests\Request;
use App\OutboundOrder;
use App\OutboundOrderPickingBatch;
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

                    $batchOutboundOrders = OutboundOrderPickingBatch::query()
                        ->whereIn('id', $value)
                        ->whereIn('batchable_type', [OutboundOrder::class,BulkOutboundOrder::class])
                        ->orderByDesc('id')
                        ->get();

                    if (0 == $batchOutboundOrders->count()) {
                        return $fail(Helper::trans('batch-sort-with-robot.rules.no-batches-found'));
                    }

                    foreach ($batchOutboundOrders as $batchOutboundOrder) {
                        // 是否存在机器人作业
                        if ($batchOutboundOrder->robotOrderJobs()->count() > 0) {
                            return $fail(Helper::trans('batch-sort-with-robot.rules.robot-job-exists', [
                                'id1' => $this->attributes()['id'],
                                'id2' => $batchOutboundOrder->id
                            ]));
                        }

                        // 是否上锁
                        if (Cache::get('batch_create_robot_job_' . $batchOutboundOrder->id)) {
                            return $fail(Helper::trans('batch-sort-with-robot.rules.robot-job-creating', [
                                'id1' => $this->attributes()['id'],
                                'id2' => $batchOutboundOrder->id
                            ]));
                        }

                        if (OutboundOrderPickingBatch::STATE_SORTING != $batchOutboundOrder->state) {
                            return $fail(Helper::trans('batch-sort-with-robot.rules.not-sorting-state', [
                                'id1' => $this->attributes()['id'],
                                'id2' => $batchOutboundOrder->id
                            ]));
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
        return OutboundOrderPickingBatch::$validationAttributes;
    }
}
