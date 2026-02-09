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
        /** @var OutboundOrderPickingBatch $batch */
        $batch = OutboundOrderPickingBatch::query()->find($id);

        $batch->runEvent('finish_sort');
        return $batch;
    }
}
