<?php

namespace App\Http\Requests\Admin\BatchOutboundOrders;

use App\BulkOutboundOrder;
use App\Helper;
use App\Http\Requests\Request;
use App\Models\RobotOrderJob;
use App\OutboundOrder;
use App\OutboundOrderPickingBatch;
use App\Rules\ArrayOrEmpty;

class RemoveOrderFromRobotSortRequest extends Request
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
                        return $fail(Helper::trans('batch-outbound-orders.remove-order-from-robot-sort.not-exist', [
                            'attribute' => $this->attributes()[$attribute]
                        ]));
                    }

                    if (OutboundOrderPickingBatch::SORT_WITH_ROBOT != $batchOutboundOrder->sort_with) {
                        return $fail(Helper::trans('batch-outbound-orders.remove-order-from-robot-sort.not-robot-picking', [
                            'attribute' => $this->attributes()[$attribute]
                        ]));
                    }

                    if (OutboundOrderPickingBatch::STATE_SORTING != $batchOutboundOrder->state) {
                        return $fail(Helper::trans('batch-outbound-orders.remove-order-from-robot-sort.not-sorting-state', [
                            'attribute' => $this->attributes()[$attribute]
                        ]));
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
                    // 不指定则移除所有作业（已取消、失败、被拒绝的作业）
                    if (0 == $robotOrderJobs->count()) {
                        /** @var OutboundOrderPickingBatch $batchOutboundOrder */
                        $batchOutboundOrder = $this->input('batchOutboundOrder');
                        if ($batchOutboundOrder) { /** @phpstan-ignore-line */
                            $robotOrderJobs =  $batchOutboundOrder->robotOrderJobs()
                                ->whereIn('state', [
                                    RobotOrderJob::STATE_CANCELED,
                                    RobotOrderJob::STATE_FAILED,
                                    RobotOrderJob::STATE_REJECT
                                ])
                                ->get();
                        }
                    }

                    if (0 == $robotOrderJobs->count()) {
                        return $fail(Helper::trans('batch-outbound-orders.remove-order-from-robot-sort.no-jobs-to-remove', [
                            'attribute' => $this->attributes()[$attribute]
                        ]));
                    }

                    foreach ($robotOrderJobs as $orderJob) {
                        if (
                            !\in_array(
                                $orderJob->state,
                                [RobotOrderJob::STATE_CANCELED, RobotOrderJob::STATE_FAILED, RobotOrderJob::STATE_REJECT]
                            )
                        ) {
                            return $fail(Helper::trans('batch-outbound-orders.remove-order-from-robot-sort.invalid-state-to-remove', [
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
