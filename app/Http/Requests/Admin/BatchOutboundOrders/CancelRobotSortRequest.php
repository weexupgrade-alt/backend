<?php

namespace App\Http\Requests\Admin\BatchOutboundOrders;

use App\OutboundOrderPickingBatch;
use App\BulkOutboundOrder;
use App\Http\Requests\Request;
use App\Models\RobotOrderJob;
use App\OutboundOrder;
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
                            ->whereIn('batchable_type', [OutboundOrder::class,BulkOutboundOrder::class])
                            ->first()
                    ) {
                        return $fail($this->attributes()[$attribute] . '不存在');
                    }

                    if (OutboundOrderPickingBatch::SORT_WITH_ROBOT != $batchOutboundOrder->sort_with) {
                        return $fail($this->attributes()[$attribute] . '不是「机器人拣货」不支持取消');
                    }

                    if (OutboundOrderPickingBatch::STATE_SORTING != $batchOutboundOrder->state) {
                        return $fail($this->attributes()[$attribute] . '不是「分拣中状态」不支持取消');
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
                    }
                    foreach ($robotOrderJobs as $orderJob) {
                        // 判断状态
                        if (
                            !\in_array(
                                $orderJob->state,
                                [RobotOrderJob::STATE_HOLD, RobotOrderJob::STATE_PROCESSING, RobotOrderJob::STATE_ACCEPT]
                            )
                        ) {
                            return $fail($this->attributes()['robotJobId'] . '-' . $orderJob->id . '-不是「暂停」、「处理中」或「已接受」状态不支持取消');
                        }

                        // 是否收到过 pick,pickcomplete 回调
                        if ($orderJob->picks->count() > 0) {
                            return $fail($this->attributes()['robotJobId'] . '-' . $orderJob->id . '-已收到 PICK 回调，不支持取消');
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
