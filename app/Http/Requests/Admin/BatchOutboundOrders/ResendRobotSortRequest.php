<?php

namespace App\Http\Requests\Admin\BatchOutboundOrders;

use App\BulkOutboundOrder;
use App\Helper;
use App\Http\Requests\Request;
use App\Models\RobotOrderJob;
use App\OutboundOrder;
use App\OutboundOrderPickingBatch;
use App\Rules\ArrayOrEmpty;

class ResendRobotSortRequest extends Request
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
                        return $fail(Helper::trans('batch-outbound-orders.resend-robot-sort.not-exist', [
                            'attribute' => $this->attributes()[$attribute]
                        ]));
                    }

                    if (OutboundOrderPickingBatch::SORT_WITH_ROBOT != $batchOutboundOrder->sort_with) {
                        return $fail(Helper::trans('batch-outbound-orders.resend-robot-sort.not-robot-picking', [
                            'attribute' => $this->attributes()[$attribute]
                        ]));
                    }

                    if (OutboundOrderPickingBatch::STATE_SORTING != $batchOutboundOrder->state) {
                        return $fail(Helper::trans('batch-outbound-orders.resend-robot-sort.not-sorting-state', [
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
                    // 不指定则重新推送所有处理中作业
                    if (0 == $robotOrderJobs->count()) {
                        /** @var OutboundOrderPickingBatch $batchOutboundOrder */
                        $batchOutboundOrder = $this->input('batchOutboundOrder');
                        if ($batchOutboundOrder) { /** @phpstan-ignore-line */
                            $robotOrderJobs =  $batchOutboundOrder->robotOrderJobs()
                                ->where('state', RobotOrderJob::STATE_SENDING)
                                ->orderBy('id')
                                ->get();
                        }
                    }
                    foreach ($robotOrderJobs as $orderJob) {
                        if (RobotOrderJob::STATE_SENDING != $orderJob->state) {
                            return $fail(Helper::trans('batch-outbound-orders.resend-robot-sort.not-sending-state', [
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
