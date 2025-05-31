<?php

namespace App\Http\Requests\Admin\BatchOutboundOrders;

use App\BulkOutboundOrder;
use App\Helper;
use App\Http\Requests\Request;
use App\Models\RobotOrderJob;
use App\OutboundOrder;
use App\OutboundOrderPickingBatch;

class UpdateRobotSortRequest extends Request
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
                        return $fail(Helper::trans('batch-outbound-orders.update-robot-sort.not-exist', [$this->attributes()[$attribute]]));
                    }

                    if (OutboundOrderPickingBatch::SORT_WITH_ROBOT != $batchOutboundOrder->sort_with) {
                        return $fail(Helper::trans('batch-outbound-orders.update-robot-sort.not-robot-picking', [$this->attributes()[$attribute]]));
                    }

                    if (OutboundOrderPickingBatch::STATE_SORTING != $batchOutboundOrder->state) {
                        return $fail(Helper::trans('batch-outbound-orders.update-robot-sort.not-sorting-state', [$this->attributes()[$attribute]]));
                    }
                    $this->offsetSet('batchOutboundOrder', $batchOutboundOrder);
                }
            ],
            'robotJobs' => [
                'required',
                'array',
                'bail',
                function ($attribute, $value, $fail) {
                    $robotJobs = [];
                    foreach ($value as $robotJob) {
                        if (
                            !array_key_exists('id', $robotJob)
                            // || !array_key_exists('job_priority', $robotJob) // 暂不启用
                            // || !array_key_exists('job_priority_group', $robotJob) // 暂不启用
                            || !array_key_exists('single_unit', $robotJob)
                        ) {
                            return $fail(Helper::trans('batch-outbound-orders.update-robot-sort.incomplete-params', [$this->attributes()[$attribute]]));
                        }
                        /** @var RobotOrderJob $robotOrderJob */
                        if (!$robotOrderJob = RobotOrderJob::query()->where('id', $robotJob['id'])->first()) {
                            return $fail(Helper::trans('batch-outbound-orders.update-robot-sort.robot-job-not-exist', [
                                'attribute' => $this->attributes()['robotJobId'],
                                'id' => $robotJob['id']
                            ]));
                        }
                        if (
                            !\in_array($robotOrderJob->state, [ RobotOrderJob::STATE_PROCESSING])
                        ) {
                            return $fail(Helper::trans('batch-outbound-orders.update-robot-sort.not-processing-state', [
                                'attribute' => $this->attributes()['robotJobId'],
                                'id' => $robotOrderJob->id
                            ]));
                        }
                        $robotJob['robotOrderJob'] = $robotOrderJob;
                        $robotJobs[] = $robotJob;
                    }
                    $this->offsetSet('robotJobs', $robotJobs);
                }
            ]
        ];
    }

    public function attributes(): array
    {
        return OutboundOrderPickingBatch::$validationAttributes;
    }
}
