<?php

namespace App\Http\Requests\Admin\BatchOutboundOrders;

use App\Helper;
use App\Http\Requests\Request;
use App\Models\RobotOrderJob;
use App\OutboundOrderPickingBatch;
use App\Rules\ArrayOrEmpty;

class CancelRobotSortRequest extends Request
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
                            ->first()
                    ) {
                        return $fail(Helper::trans('batch-outbound-orders.cancel-robot-sort.not-exist', ['attribute' => $this->attributes()[$attribute]]));
                    }

                    if (OutboundOrderPickingBatch::SORT_WITH_ROBOT != $batchOutboundOrder->sort_with) {
                        return $fail(Helper::trans('batch-outbound-orders.cancel-robot-sort.not-robot-sort', ['attribute' => $this->attributes()[$attribute]]));
                    }

                    if (OutboundOrderPickingBatch::STATE_SORTING != $batchOutboundOrder->state) {
                        return $fail(Helper::trans('batch-outbound-orders.cancel-robot-sort.not-sorting-state', ['attribute' => $this->attributes()[$attribute]]));
                    }
                    $this->offsetSet('batchOutboundOrder', $batchOutboundOrder);
                },
                new ArrayOrEmpty($this->attributes()['robotJobIds'], $this->input('robotJobIds'))
            ],
            'robotJobIds' => [
                'array',
                'bail',
                function ($attribute, $value, $fail) {
                    $robotOrderJobs = RobotOrderJob::query()->whereIn('id', $value)->orderBy('id')->get();
                    // 不指定则取消所有作业（暂停、处理中）
                    if (0 == $robotOrderJobs->count()) {
                        /** @var OutboundOrderPickingBatch $batchOutboundOrder */
                        $batchOutboundOrder = $this->input('batchOutboundOrder');
                        if ($batchOutboundOrder) { /** @phpstan-ignore-line */
                            $robotOrderJobs =  $batchOutboundOrder->robotOrderJobs()
                                ->whereIn('state', [RobotOrderJob::STATE_HOLD, RobotOrderJob::STATE_PROCESSING, RobotOrderJob::STATE_ACCEPT])
                                ->get();
                        }
                        if (0 == $robotOrderJobs->count()) {
                            return $fail(Helper::trans('batch-outbound-orders.cancel-robot-sort.not-can-cancel-jobs'));
                        }
                    }
                    foreach ($robotOrderJobs as $orderJob) {
                        // 判断状态
                        if (
                            !\in_array(
                                $orderJob->state,
                                [RobotOrderJob::STATE_HOLD, RobotOrderJob::STATE_PROCESSING, RobotOrderJob::STATE_ACCEPT]
                            )
                        ) {
                            return $fail(Helper::trans('batch-outbound-orders.cancel-robot-sort.not-hold-or-processing', [
                                'robotJobId' => $this->attributes()['robotJobId'],
                                'id' => $orderJob->id
                            ]));
                        }

                        // 是否收到过 pick,pickcomplete 回调
                        if ($orderJob->picks->count() > 0) {
                            return $fail(Helper::trans('batch-outbound-orders.cancel-robot-sort.received-pick-callback', [
                                'robotJobId' => $this->attributes()['robotJobId'],
                                'id' => $orderJob->id
                            ]));
                        }
                    }
                    $this->offsetSet('robotOrderJobs', $robotOrderJobs);
                    $this->offsetSet('robotOrderJobIds', $robotOrderJobs->pluck('id')->toArray());
                }
            ]
        ];
    }

    public function attributes(): array
    {
        return OutboundOrderPickingBatch::$validationAttributes;
    }
}
