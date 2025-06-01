<?php

namespace App\Http\Requests\Admin\BatchOutboundOrders;

use App\BulkOutboundOrder;
use App\Helper;
use App\Http\Requests\Request;
use App\OutboundOrder;
use App\OutboundOrderPickingBatch;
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
                        !$batchOutboundOrder = OutboundOrderPickingBatch::query()
                            ->where('id', $value)
                            ->whereIn('batchable_type', [OutboundOrder::class,BulkOutboundOrder::class])
                            ->first()
                    ) {
                        return $fail(Helper::trans('batch-outbound-orders.sort-with-robot.not-exist', [
                            'attribute' => $this->attributes()[$attribute]
                        ]));
                    }

                    // 非机器人拣货批次不支持创建机器作业
                    if (OutboundOrderPickingBatch::SORT_WITH_ROBOT != $batchOutboundOrder->sort_with) {
                        return $fail(Helper::trans('batch-outbound-orders.sort-with-robot.not-robot-batch', [
                            'attribute' => $this->attributes()[$attribute]
                        ]));
                    }

                    // 是否存在机器人作业
                    if ($batchOutboundOrder->robotOrderJobs()->count() > 0) {
                        return $fail(Helper::trans('batch-outbound-orders.sort-with-robot.robot-job-exists', [
                            'attribute' => $this->attributes()[$attribute]
                        ]));
                    }

                    // 是否上锁
                    if (Cache::get('batch_create_robot_job_' . $batchOutboundOrder->id)) {
                        return $fail(Helper::trans('batch-outbound-orders.sort-with-robot.robot-job-creating', [
                            'attribute' => $this->attributes()[$attribute]
                        ]));
                    }

                    if (OutboundOrderPickingBatch::STATE_SORTING != $batchOutboundOrder->state) {
                        return $fail(Helper::trans('batch-outbound-orders.sort-with-robot.not-sorting-state', [
                            'attribute' => $this->attributes()[$attribute]
                        ]));
                    }

                    $this->offsetSet('batchOutboundOrder', $batchOutboundOrder);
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
