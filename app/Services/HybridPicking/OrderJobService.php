<?php

namespace App\Services\HybridPicking;

use App\Models\HybridPickingOrderJob;
use App\Warehouse;
use App\Helper;
use App\Exceptions\LogicException;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Support\Facades\Redis;

class OrderJobService
{
    public const REDIS_KEY_PREFIX = Helper::REDIS_KEY_PREFIX . 'hybrid_picking_order_job_';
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
            throw new LogicException("请先设置仓库");// @codingStandardsIgnoreLine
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
        $toteType = $orderJob->tote_type;
        $redisKey = $this->getRedisKeyByToteType($orderJob->tote_type);
        $jobId = $orderJob->id;
        Redis::lpush($redisKey, $jobId);
        Helper::writeLog('hybrid-picking-order-job-service', ['method' => 'addJob', 'job_id' => $jobId, 'redis_key' => $redisKey, 'job_count' => $this->jobCount($toteType)]);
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
        Helper::writeLog('hybrid-picking-order-job-service', ['method' => 'getJob', 'job_id' => $jobId, 'redis_key' => $redisKey, 'job_count' => $this->jobCount($toteType)]);
        if (empty($jobId)) {
            // 防御性编程，理论上不会通过数据库直接查询作业
            $orderJobFromDB = HybridPickingOrderJob::query()
                ->where('warehouse_id', $this->getWarehouse()->id)
                ->where('tote_type', $toteType)
                ->where('state', HybridPickingOrderJob::STATE_WAITING_FOR_PICKING)->first();
            if ($orderJobFromDB) {
                Helper::writeLog('hybrid-picking-order-job-service', ['method' => 'getJobFromDB', 'job_id' => $orderJobFromDB->id, 'redis_key' => $redisKey, 'job_count' => $this->jobCount($toteType)]);
                Feishu::sendNotifyText("混合拣货作业 {$orderJobFromDB->id} 直接通过数据库被获取，正常情况下应当是从 Redis 列表进行获取", Feishu::LEVEL_WARN);
            }
            return $orderJobFromDB;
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
        Helper::writeLog('hybrid-picking-order-job-service', ['method' => 'returnJob', 'job_id' => $jobId, 'redis_key' => $redisKey, 'job_count' => $this->jobCount($toteType)]);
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
        Helper::writeLog('hybrid-picking-order-job-service', ['method' => 'deleteJob', 'job_id' => $jobId, 'redis_key' => $redisKey, 'job_count' => $this->jobCount($toteType)]);
    }

    /**
     * 获取料箱队列里面有多少个任务
     */
    public function jobCount($toteType): int
    {
        $redisKey = $this->getRedisKeyByToteType($toteType);
        return Redis::llen($redisKey);
    }
}
