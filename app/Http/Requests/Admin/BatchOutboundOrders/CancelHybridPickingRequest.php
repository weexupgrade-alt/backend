<?php

namespace App\Http\Requests\Admin\BatchOutboundOrders;

use App\Helper;
use App\Http\Requests\Request;
use App\Models\HybridPickingOrderJob;
use App\OutboundOrderPickingBatch;
use App\Rules\ArrayOrEmpty;

// @codingStandardsIgnoreStart
class CancelHybridPickingRequest extends Request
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
                        return $fail($this->attributes()[$attribute] . '不存在');
                    }

                    if (OutboundOrderPickingBatch::SORT_WITH_HYBRID != $batchOutboundOrder->sort_with) {
                        return $fail($this->attributes()[$attribute] . '不是「混合拣货」不支持取消');
                    }

                    if (OutboundOrderPickingBatch::STATE_SORTING != $batchOutboundOrder->state) {
                        return $fail($this->attributes()[$attribute] . '不是「分拣中状态」不支持取消');
                    }
                    $this->offsetSet('batchOutboundOrder', $batchOutboundOrder);
                },
                new ArrayOrEmpty($this->attributes()['hybridPickingJobIds'], $this->input('hybridPickingJobIds'))
            ],
            'hybridPickingJobIds' => [
                'array',
                'bail',
                function ($attribute, $value, $fail) {
                    $hybridPickingOrderJobs = HybridPickingOrderJob::query()->whereIn('id', $value)->orderBy('id')->get();
                    // 不指定则取消所有作业（已创建、处理中）
                    if (0 == $hybridPickingOrderJobs->count()) {
                        /** @var OutboundOrderPickingBatch $batchOutboundOrder */
                        $batchOutboundOrder = $this->input('batchOutboundOrder');
                        if ($batchOutboundOrder) { /** @phpstan-ignore-line */
                            $hybridPickingOrderJobs =  $batchOutboundOrder->hybridPickingOrderJobs()
                                ->whereIn('state', [HybridPickingOrderJob::STATE_PROCESSING, HybridPickingOrderJob::STATE_WAITING_FOR_PICKING])
                                ->get();
                        }
                        if (0 == $hybridPickingOrderJobs->count()) {
                            return $fail(Helper::trans('batch-outbound-orders.cancel-hybrid-picking.not-can-cancel-jobs'));
                        }
                    }
                    foreach ($hybridPickingOrderJobs as $orderJob) {
                        // 判断状态
                        if (
                            !\in_array(
                                $orderJob->state,
                                [HybridPickingOrderJob::STATE_PROCESSING, HybridPickingOrderJob::STATE_WAITING_FOR_PICKING]
                            )
                        ) {
                            return $fail($this->attributes()['hybridPickingJobId'] . '-' . $orderJob->id . '-不是「已创建」或「处理中」状态不支持取消');
                        }

                        // 是否收到过 pickcomplete 处理
                        if ($orderJob->picks->count() > 0) {
                            return $fail($this->attributes()['hybridPickingJobId'] . '-' . $orderJob->id . '-已收到 PICKCOMPLETE 处理，不支持取消');
                        }
                    }
                    $this->offsetSet('hybridPickingOrderJobs', $hybridPickingOrderJobs);
                    $this->offsetSet('hybridPickingOrderJobIds', $hybridPickingOrderJobs->pluck('id')->toArray());
                }
            ]
        ];
    }

    public function attributes(): array
    {
        return OutboundOrderPickingBatch::$validationAttributes;
    }
}
// @codingStandardsIgnoreEnd
