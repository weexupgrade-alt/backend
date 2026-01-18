<?php

namespace App\Services\Business\OutboundOrder\Sorting\Logic;

use App\Exceptions\LogicException;
use App\Helper;
use App\OutboundOrderPickingBatch;
use App\Services\Business\OutboundOrder\Sorting\Validator\FinishSortingBatchValidate;
use App\Services\Business\ServiceAbstract;

/**
 * 完成分拣批次
 */
class FinishSortingBatchService extends ServiceAbstract
{
    public array $rules = [
        FinishSortingBatchValidate::class,
    ];

    /**
     * @throws LogicException
     */
    protected function run(): OutboundOrderPickingBatch
    {
        $id = $this->data['id'];
        /** @var OutboundOrderPickingBatch|null $batch */
        $batch = OutboundOrderPickingBatch::query()->find($id);
        if (!$batch) {
            throw new LogicException(Helper::trans('batch-outbound-orders.finish.batch-not-exist'));
        }

        if (OutboundOrderPickingBatch::SORT_WITH_ROBOT == $batch->sort_with) {
            if (!$batch->checkIsRobotCompleted()) {
                throw new LogicException(Helper::trans('batch-outbound-orders.finish.robot-unfinished-jobs'));
            }
        } elseif (OutboundOrderPickingBatch::SORT_WITH_HYBRID == $batch->sort_with) {
            if (!$batch->checkIsHybridCompleted()) {
                // @codingStandardsIgnoreLine
                throw new LogicException('拣货类型为混合拣货且有未完成的作业，不能完成批次');
            }
        }

        $batch->runEvent('finish_sort');
        return $batch;
    }
}
