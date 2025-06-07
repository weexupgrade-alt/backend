<?php

namespace App\Http\Requests\Admin\BatchOutboundOrders;

use App\BulkOutboundOrder;
use App\Helper;
use App\Http\Requests\Request;
use App\Models\HybridPickingOrderJob;
use App\Models\RobotOrderJob;
use App\OutboundOrder;
use App\OutboundOrderPickingBatch;

class CancelRequest extends Request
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
                    /** @var OutboundOrderPickingBatch $batch */
                    $batch = OutboundOrderPickingBatch::query()
                        ->where('id', $value)
                        ->whereIn('batchable_type', [OutboundOrder::class,BulkOutboundOrder::class])
                        ->first();

                    if (!$batch) { /** @phpstan-ignore-line */
                        return $fail(Helper::trans('batch-outbound-orders.cancel.not-exist', ['attribute' => $this->attributes()[$attribute]]));
                    }

                    if (OutboundOrderPickingBatch::STATE_SORTING != $batch->state) {
                        return $fail(Helper::trans('batch-outbound-orders.cancel.not-sorting-state', ['attribute' => $this->attributes()[$attribute]]));
                    }

                    if (
                        $batch->robot_job_created // 已创建拣货作业
                        && 0 != $batch->robotOrderJobs() // 作业未全部删除
                        ->where('state', '<>', RobotOrderJob::STATE_DELETED)
                            ->count()
                    ) {
                        return $fail(Helper::trans('batch-outbound-orders.cancel.has-robot-jobs'));
                    }

                    if (
                        $batch->hybrid_job_created // 已创建拣货作业
                        && 0 != $batch->hybridPickingOrderJobs() // 作业未全部删除
                        ->where('state', '<>', HybridPickingOrderJob::STATE_DELETED)
                            ->count()
                    ) {
                        return $fail('该批次已创建混合拣货作业，且作业未全部取消，不支持撤销');
                    }

                    $this->offsetSet('batch', $batch);
                }
            ]
        ];
    }

    public function attributes(): array
    {
        return OutboundOrderPickingBatch::$validationAttributes;
    }
}
