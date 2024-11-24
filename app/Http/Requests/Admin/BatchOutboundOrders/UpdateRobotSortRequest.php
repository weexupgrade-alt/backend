<?php

namespace App\Http\Requests\Admin\BatchOutboundOrders;

use App\OutboundOrderPickingBatch;
use App\BulkOutboundOrder;
use App\Http\Requests\Request;
use App\Models\RobotOrderJob;
use App\OutboundOrder;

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
                        return $fail($this->attributes()[$attribute] . '不存在');
                    }

                    if (OutboundOrderPickingBatch::SORT_WITH_ROBOT != $batchOutboundOrder->sort_with) {
                        return $fail($this->attributes()[$attribute] . '不是「机器人拣货」不支持更新');
                    }

                    if (OutboundOrderPickingBatch::STATE_SORTING != $batchOutboundOrder->state) {
                        return $fail($this->attributes()[$attribute] . '不是「分拣中状态」不支持更新');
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
                            return $fail($this->attributes()[$attribute] . '-参数不完整');
                        }
                        /** @var RobotOrderJob $robotOrderJob */
                        if (!$robotOrderJob = RobotOrderJob::query()->where('id', $robotJob['id'])->first()) {
                            return $fail($this->attributes()['robotJobId'] . '-' . $robotJob['id'] . '-不存在');
                        }
                        if (
                            !\in_array($robotOrderJob->state, [ RobotOrderJob::STATE_PROCESSING])
                        ) {
                            return $fail($this->attributes()['robotJobId'] . '-' . $robotOrderJob->id . '-不是「处理中」状态不支持更新');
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
