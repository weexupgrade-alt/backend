<?php

namespace App\Http\Requests\Admin\BatchOutboundOrders;

use App\Helper;
use App\OutboundOrderPickingBatch;
use App\Rules\SnowflakeId;
use Illuminate\Foundation\Http\FormRequest;

class FinishRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'id' => [
                'required',
                'integer',
                'min:1',
                'bail',
                new SnowflakeId('id'),
                function ($attribute, $value, $fail) {
                    /** @var OutboundOrderPickingBatch $batch */
                    $batch = OutboundOrderPickingBatch::query()->find($value);
                    if (!$batch) { /** @phpstan-ignore-line */
                        return $fail(Helper::trans('batch-outbound-orders.finish.batch-not-exist'));
                    }

                    // 拣货类型为机器人且有未完成作业时不支持完成
                    if (OutboundOrderPickingBatch::SORT_WITH_ROBOT == $batch->sort_with) {
                        // 检查是否可以点完成
                        if (!$batch->checkIsRobotCompleted()) {
                            return $fail(Helper::trans('batch-outbound-orders.finish.robot-unfinished-jobs'));
                        }
                    } elseif (OutboundOrderPickingBatch::SORT_WITH_HYBRID == $batch->sort_with) {
                        // 拣货类型为机器人且有未完成作业时不支持完成
                        if (!$batch->checkIsHybridCompleted()) {
                            return $fail('拣货类型为混合拣货且有未完成的作业，不能完成批次'); // @codingStandardsIgnoreLine
                        }
                    } else {
                        // 人工拣货批次需要检查批次是否打印标签，机器人拣货批次打印标签是每个订单扫描出库时打印
                        // if ($batch->batchable_type == BulkOutboundOrder::class && $batch->bulk_print_state != OutboundOrderPickingBatch::BULK_PRINT_SUCCESS) {
                        //     return $fail('完成批次前，请先打印标签');
                        // }
                    }

                    $this->offsetSet('batch', $batch);
                }
            ]
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'id' => $this->route('id'),
        ]);
    }
}
