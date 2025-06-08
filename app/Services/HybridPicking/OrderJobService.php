<?php

namespace App\Services\HybridPicking;

use App\Models\HybridPickingOrderJob;
use App\Warehouse;
use App\Exceptions\LogicException;
use Illuminate\Support\Facades\Redis;

class OrderJobService
{
    public const REDIS_KEY_PREFIX = 'hybrid_picking_order_job_';
    private ?Warehouse $warehouse;

    public function __construct()
    {
    }

    public function setWarehouse(Warehouse $warehouse): void
    {
        $this->warehouse = $warehouse;
    }

    public function getWarehouse(): Warehouse
    {
        if ($this->warehouse == null) {
            throw new LogicException("请先设置仓库");
        }
        return $this->warehouse;
    }

    public function getRedisKeyByToteType($toteType): string
    {
        $warehouseId = $this->getWarehouse()->id;
        return self::REDIS_KEY_PREFIX . $warehouseId . '_' . $toteType;
    }


    /**
     * 将拣货任务推送到对应的料箱队列
     */
    public function addJob(HybridPickingOrderJob $orderJob)
    {
        Redis::lpush($this->getRedisKeyByToteType($orderJob->tote_type), $orderJob->id);
    }


    /**
     * 根据料箱类型获取任务
     * @param $toteType
     * @return HybridPickingOrderJob|null
     */
    public function getJob($toteType): HybridPickingOrderJob|null
    {
        $redisKey = $this->getRedisKeyByToteType($toteType);
        $jobId = Redis::rpop($redisKey);
        if (empty($jobId)) {
            return null;
        }

        /** @var HybridPickingOrderJob $orderJob */
        $orderJob = HybridPickingOrderJob::query()->with('tasks')->find($jobId);
        return $orderJob;
    }

    /**
     * 将拣货任务推送到对应的料箱队列
     */
    public function returnJob(HybridPickingOrderJob $orderJob): void
    {
        $toteType = $orderJob->tote_type;
        $redisKey = $this->getRedisKeyByToteType($toteType);
        $jobId = $orderJob->id;
        Redis::rpush($redisKey, $jobId);
    }

    /**
     * 将拣货任务从料箱队列里面删除
     */
    public function deleteJob(HybridPickingOrderJob $orderJob): void
    {
        $toteType = $orderJob->tote_type;
        $redisKey = $this->getRedisKeyByToteType($toteType);
        $jobId = $orderJob->id;
        Redis::lrem($redisKey, 0, $jobId);
    }
}
