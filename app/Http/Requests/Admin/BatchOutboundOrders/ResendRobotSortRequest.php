<?php

namespace App\Http\Requests\Admin\BatchOutboundOrders;

use App\BatchOutboundOrder;
use App\Http\Requests\Request;
use App\Models\RobotOrderJob;
use App\OutboundOrder;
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
                        !$batchOutboundOrder = BatchOutboundOrder::query()
                            ->where([
                                ['id', $value],
                                ['batchable_type', OutboundOrder::class],
                            ])
                            ->first()
                    ) {
                        return $fail($this->attributes()[$attribute] . '不存在');
                    }

                    if (BatchOutboundOrder::SORT_WITH_ROBOT != $batchOutboundOrder->sort_with) {
                        return $fail($this->attributes()[$attribute] . '不是「机器人拣货」不支持重新推送');
                    }

                    if (BatchOutboundOrder::STATE_SORTING != $batchOutboundOrder->state) {
                        return $fail($this->attributes()[$attribute] . '不是「分拣中状态」不支持重新推送');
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
                        /** @var BatchOutboundOrder $batchOutboundOrder */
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
                            return $fail($this->attributes()['robotJobId'] . '-' . $orderJob->id . '-不是「推送中」状态不支持重新推送');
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
        return BatchOutboundOrder::$validationAttributes;
    }
}
