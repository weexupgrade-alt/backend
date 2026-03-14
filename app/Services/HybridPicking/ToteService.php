<?php

namespace App\Services\HybridPicking;

use App\Models\HybridPickingOrderJob;
use App\Warehouse;
use App\Models\RobotTote;
use App\Models\RobotToteBin;
use App\Exceptions\LogicException;
use App\Models\HybridPickingOrderJobEventLog;
use Illuminate\Support\Str;
use Carbon\Carbon;
use App\Helper;
use Illuminate\Support\Facades\DB;
use App\Models\HybridPickingOrderJobTask;
use Throwable;

class ToteService
{
    private $config;
    private ?Warehouse $warehouse;
    private ?RobotTote $tote;
    private ?string $toteType = null;

    public const FIXED_JOB_NUM = 200; // 单单固定获取80个任务

    public function __construct(private OrderJobService $orderJobService)
    {
        $this->config = config('hybrid_tote');
    }

    public function getToteConfig()
    {
        $toteType = $this->getToteType();
        if (!isset($this->config['tote_types'][$toteType])) {
            throw new LogicException(Helper::trans('hybrid-picking-job.tote-service.unsupported-tote-type'));
        }
        return $this->config['tote_types'][$toteType];
    }

    public function getOrderJobService(): OrderJobService
    {
        return $this->orderJobService;
    }

    public function setWarehouse(Warehouse $warehouse): void
    {
        $this->warehouse = $warehouse;
        $this->orderJobService->setWarehouse($warehouse);
    }

    public function getWarehouse(): Warehouse
    {
        if ($this->warehouse == null) {
            throw new LogicException(Helper::trans("hybrid-picking-job.warehouse-required"));
        }
        return $this->warehouse;
    }

    /**
     * 获取拣货任务方式支持的料箱类型
     * @param string $jobMethod
     * @return array
     * @throws LogicException
     */
    public function getToteTypesByJobMethod(string $jobMethod): array
    {
        if (!isset($this->config['job_method_tote_types'][$jobMethod])) {
            throw new LogicException(Helper::trans('hybrid-picking-job.tote-service.unsupported-job-method'));
        }
        return $this->config['job_method_tote_types'][$jobMethod];
    }

    /**
     * 获取通用料箱类型
     * @return string
     */
    public function getGeneralToteType(): string
    {
        return $this->config['general_tote_type'];
    }


    public static function configMatching($config, $string)
    {
        foreach ($config as $regex) {
            if (Str::of($string)->test($regex)) {
                return true;
            }
        }
        return false;
    }

    /**
     * 检查料箱编号是否可以扫描
     * @param string $toteSn
     * @param string $type
     * @return bool
     */
    public function labelScanable(string $toteSn, string $type = 'all'): bool
    {
        // 混合拣货的料箱扫描规则和机器人不同，支持扫描 X 系列料箱
        $scanable = $this->config['scanable_' . $type];
        return self::configMatching($scanable, $toteSn);
    }

    /**
     * 获取当前料箱类型
     * @throws LogicException
     * @return string
     */
    public function getToteType(): string
    {
        if (!$this->toteType) {
            $toteSn = $this->getTote()->tote_sn;
            $toteTypes = array_keys($this->config['tote_types']);
            $toteType = null;
            foreach ($toteTypes as $toteType) {
                if (Str::startsWith($toteSn, $toteType)) {
                    $toteType = $toteType;
                    break;
                }
            }
            if ($toteType == null) {
                throw new LogicException(Helper::trans('hybrid-picking-job.tote-service.unsupported-tote-sn', ['tote_sn' => $toteSn]));
            } else {
                $this->toteType = $toteType;
            }
        }

        return $this->toteType;
    }

    /**
     * 扫描料箱，检查料箱编号格式以及是否存在
     * @param string $toteSn
     * @throws LogicException
     * @return void
     */
    public function scanTote(string $toteSn): void
    {

        if (!$this->labelScanable($toteSn, 'tote')) {
            throw new LogicException(Helper::trans('hybrid-picking-job.tote-service.tote-sn-format-error'));
        }

        $warehouseId = $this->getWarehouse()->id;

        $tote = RobotTote::where('warehouse_id', $warehouseId)->where('tote_sn', $toteSn)->first();
        if (!$tote) {
            throw new LogicException(Helper::trans('hybrid-picking-job.tote-service.tote-not-exists'));
        }
        $this->tote = $tote;
    }

    /**
     * 获取当前扫描的料箱
     * @throws LogicException
     * @return RobotTote
     */
    public function getTote(): RobotTote
    {
        if ($this->tote == null) {
            throw new LogicException(Helper::trans('hybrid-picking-job.tote-service.tote-scan-required'));
        }
        return $this->tote;
    }

    /**
     * 根据料箱编号获取已分配的拣货任务
     * @throws LogicException
     */
    public function getOrderJobs()
    {
        $toteSn = $this->getTote()->tote_sn;
        $warehouseId = $this->getTote()->warehouse_id;
        // 获取当前仓库的所有拣货任务
        /** @psalm-suppress TooManyArguments */
        return HybridPickingOrderJob::where('warehouse_id', $warehouseId)
            ->where('tote_sn', $toteSn)
            ->whereIn('state', [HybridPickingOrderJob::STATE_PICKING, HybridPickingOrderJob::STATE_WAITING_FOR_RESORT, HybridPickingOrderJob::STATE_RESORTING])
            ->with('tasks', function ($query) {
                $query->with('picks')
                    // 只查询未提交的任务
                    ->whereIn('state', [HybridPickingOrderJobTask::STATE_PROCESSING, HybridPickingOrderJobTask::STATE_PICKED]);
            })
            ->get();
    }

    public function getOrderJobsByType($toteType)
    {
        // SINGLE 类型获得固定数量的作业
        $warehouseId = $this->getTote()->warehouse_id;

        // 按仓库返回不同的作业数量
        $jobLimitByWarehouse = [
            1 => 400,
            2 => 50
        ];
        $jobLimit = $jobLimitByWarehouse[$warehouseId] ?? self::FIXED_JOB_NUM;

        // 获取当前仓库的所有拣货任务
        $tasks =  HybridPickingOrderJobTask::where('warehouse_id', $warehouseId)
            ->where('state', HybridPickingOrderJobTask::STATE_CREATED)
            ->whereHas('job', function ($query) use ($toteType) {
                $query->where('tote_type', $toteType); // 可选的过滤条件
            })
            ->orderBy('storage_area')
            ->orderBy('container_id')
            ->limit($jobLimit)
            ->lockForUpdate() // 悲观锁
            ->get();
        return HybridPickingOrderJob::whereIn('id', $tasks->pluck('job_id')->toArray())->get();
    }

    /**
     * 根据料箱类型和格子分配拣货任务
     * @return HybridPickingOrderJob[]
     * @throws LogicException
     */
    public function newOrderJobs($pickingBatchId)
    {
        $orderJobs = [];

        $toteType = $this->getToteType();
        $toteConfig = $this->getToteConfig();
        // 动态任务数量，如果是动态任务数量，则返回固定 200 个作业
        $dynamicJobs = $toteConfig['dynamic_jobs'];

        $toteBins = $this->getTote()->bins;

        $warehouseId = $this->getTote()->warehouse_id;
        // 按仓库返回不同的作业数量
        $jobLimitByWarehouse = [
            1 => 45,
            2 => 20
        ];
        $jobLimit = $jobLimitByWarehouse[$warehouseId] ?? 45;
        $jobCount = 0;
        // 给料箱格子分配任务
        try {
            DB::transaction(function () use ($toteBins, $toteType, $dynamicJobs, &$orderJobs, $pickingBatchId, $jobCount, $jobLimit) {
                foreach ($toteBins as $toteBin) {
                    if ($dynamicJobs) {
                        $orderJobs = $this->getOrderJobsByType($toteType);
                        foreach ($orderJobs as $orderJob) {
                            $orderJob->picking_batch_id = $pickingBatchId;
                            $orderJob->save();
                            $this->toteInduct($toteBin, $orderJob);
                        }
                        // 数据库操作成功后，再操作 Redis
                        DB::afterCommit(function () use ($orderJobs) {
                            foreach ($orderJobs as $orderJob) {
                                $this->getOrderJobService()->deleteJob($orderJob);
                            }
                        });
                    } else {
                        $jobCount++;
                        if ($jobCount > $jobLimit) {
                            break;
                        }
                        $orderJob =  $this->getOrderJobService()->getJob($toteType);
                        if ($orderJob == null) {
                            break;
                        }
                        $orderJobs[] = $orderJob;
                        $orderJob->picking_batch_id = $pickingBatchId;
                        $orderJob->save();
                        $this->toteInduct($toteBin, $orderJob);
                    }
                }
            });
        } catch (\Throwable $e) {
            if (!$dynamicJobs) {
                // 如果事务回滚，把已经拿出的任务都送回队列
                foreach ($orderJobs as $orderJob) {/** @phpstan-ignore-line */
                    $this->getOrderJobService()->returnJob($orderJob);
                }
            }
            Helper::writeLog('hybrid-picking-tote-service', json_encode([
                'method' => 'newOrderJobs',
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'tote_type' => $toteType,
                'tote_sn' => $this->getTote()->tote_sn,
                'picking_batch_id' => $pickingBatchId
            ], JSON_UNESCAPED_UNICODE));
            throw new LogicException(Helper::trans('hybrid-picking-job.get-new-jobs-failed'));
        }

        if (count($orderJobs) == 0) {
            throw new LogicException(Helper::trans('hybrid-picking-job.tote-service.no-more-order-job'));
        }
        return $orderJobs;
    }

    /** 料箱放置 */
    public function toteInduct(RobotToteBin $toteBin, HybridPickingOrderJob $orderJob): void
    {
        $requestData = [
            'EventType' => 'TOTEINDUCT',
            'EventInfo' => '开始拣货', // @codingStandardsIgnoreLine
            'JobId' => $orderJob->id,
            'JobStatus' => $orderJob->state,
            'JobDate' => Carbon::now(),
            'ToteId' => $toteBin->label_sn,
            'ToteName' => $toteBin->tote->tote_sn,
            'PickingBatchId' => $orderJob->picking_batch_id,
            'RequestId' => HybridPickingOrderJob::createRequestId(),
        ];
        $eventLogId = HybridPickingOrderJob::createEventLog(
            $requestData,
            'WAREHOUSE'
        );
        $orderJob->jobCallback(
            $requestData,
            HybridPickingOrderJobEventLog::find($eventLogId),
        );
    }


    /**
     * 根据拣货任务计算可放置的料箱类型
     * @param HybridPickingOrderJob $orderJob
     * @return mixed
     */
    public function getToteTypeByOrderJob(HybridPickingOrderJob $orderJob)
    {
        // 混合拣货料箱类型忽略体积，固定按作业类型返回 #4696
        if ($orderJob->job_method == 'SINGLE') {
            // 如果是 SINGLE 任务，直接返回 X1 料箱
            return 'X1';
        } else {
            // 如果是 STANDARD 任务，直接返回 W9X 料箱
            return 'M1';
        }
//        $toteTypes = $this->getToteTypesByJobMethod($orderJob->job_method);
//        $orderJobToteType = null;
//        // 从小到大依次匹配料箱类型
//        foreach ($toteTypes as $toteType) {
//            $remianSpace = $this->getInnerSpaceByType($toteType);
//            if ($this->canFitJob($remianSpace, $orderJob)) {
//                $orderJobToteType = $toteType;
//                break;
//            }
//        }
//
//        // 如果没有匹配到料箱，以通用料箱 T 系列兜底
//        if ($orderJobToteType == null) {
//            $orderJobToteType = $this->getGeneralToteType();
//        }
//        return $orderJobToteType;
    }

    /**
     * 获取料箱类型的内部空间
     * @param $type
     * @return array
     */
    public function getInnerSpaceByType($type)
    {
        $tote = $this->config['tote_types'][$type];
        // 添加等比例缩放逻辑 (80%空间利用率)
        // 改为 100% 空间利用率 #4670
        $scale_factor = pow(1, 1 / 3);
        $innerSpace = [
            [
                'x' => 0,
                'y' => 0,
                'z' => 0,
                'length' => round($tote['inner_length'] * $scale_factor, 2),
                'width' =>  round($tote['inner_width'] * $scale_factor, 2),
                'height' =>  round($tote['inner_height'] * $scale_factor, 2)
            ]
        ];
        Helper::writeLog('hybrid-picking-tote-service', json_encode(['type' => $type, 'innerSpace' => $innerSpace, 'tote' => $tote], JSON_UNESCAPED_UNICODE));
        return $innerSpace;
    }

    /**
     * 计算剩余空间的总体积
     * @param array $spaces
     * @return float
     */
    private function calculateTotalVolume(array $spaces): float
    {
        $totalVolume = 0;
        foreach ($spaces as $space) {
            $totalVolume += $space['length'] * $space['width'] * $space['height'];
        }
        return $totalVolume;
    }

    /**
     * 计算拣货任务是否能放入指定的空间
     * @param $remainingSpaces
     * @param HybridPickingOrderJob $orderJob
     * @return bool|array
     */
    public function canFitJob($remainingSpaces, HybridPickingOrderJob $orderJob)
    {


        $tasks = $orderJob->tasks;
        Helper::writeLog('hybrid-picking-tote-service', json_encode([
            'job_id' => $orderJob->id,
            'remainingSpaces' => $remainingSpaces,
            'remainingVolume' => $this->calculateTotalVolume($remainingSpaces)
        ], JSON_UNESCAPED_UNICODE));
        // // 按体积从大到小排序任务
        // usort($tasks, function ($a, $b) {
        //     $volumeA = $a->item_length * $a->item_width * $a->item_height;
        //     $volumeB = $b->item_length * $b->item_width * $b->item_height;
        //     return $volumeB <=> $volumeA;
        // });

        foreach ($tasks as $task) {
            Helper::writeLog('hybrid-picking-tote-service', json_encode([
                'job_id' => $orderJob->id,
                'task' => $task,
                'remainingVolume' => $this->calculateTotalVolume($remainingSpaces)
            ], JSON_UNESCAPED_UNICODE));
            for ($i = 0; $i < $task->task_qty; $i++) {
                // 生成所有可能的旋转方向（6种）
                $orientations = [
                    [$task->item_length, $task->item_width, $task->item_height],
                    [$task->item_length, $task->item_height, $task->item_width],
                    [$task->item_width, $task->item_length, $task->item_height],
                    [$task->item_width, $task->item_height, $task->item_length],
                    [$task->item_height, $task->item_length, $task->item_width],
                    [$task->item_height, $task->item_width, $task->item_length],
                ];

                $itemPacked = false;

                // 尝试在每一个剩余空间中放置物品
                foreach ($remainingSpaces as $spaceIndex => $space) {
                    foreach ($orientations as $orientation) {
                        $itemLength = $orientation[0];
                        $itemWidth = $orientation[1];
                        $itemHeight = $orientation[2];

                        // 检查是否能放入当前空间
                        if (
                            $itemLength <= $space['length'] &&
                            $itemWidth <= $space['width'] &&
                            $itemHeight <= $space['height']
                        ) {
                            // 物品放置后的新剩余空间（最大剩余空间法）
                            $newSpaces = [];

                            // 长度方向剩余空间
                            if ($space['length'] > $itemLength) {
                                $newSpaces[] = [
                                    'x' => $space['x'] + $itemLength,
                                    'y' => $space['y'],
                                    'z' => $space['z'],
                                    'length' => $space['length'] - $itemLength,
                                    'width' => $space['width'],
                                    'height' => $space['height']
                                ];
                            }

                            // 宽度方向剩余空间
                            if ($space['width'] > $itemWidth) {
                                $newSpaces[] = [
                                    'x' => $space['x'],
                                    'y' => $space['y'] + $itemWidth,
                                    'z' => $space['z'],
                                    'length' => $itemLength,
                                    'width' => $space['width'] - $itemWidth,
                                    'height' => $space['height']
                                ];
                            }

                            // 高度方向剩余空间
                            if ($space['height'] > $itemHeight) {
                                $newSpaces[] = [
                                    'x' => $space['x'],
                                    'y' => $space['y'],
                                    'z' => $space['z'] + $itemHeight,
                                    'length' => $itemLength,
                                    'width' => $itemWidth,
                                    'height' => $space['height'] - $itemHeight
                                ];
                            }

                            // 更新剩余空间列表
                            unset($remainingSpaces[$spaceIndex]);
                            $remainingSpaces = array_merge($remainingSpaces, $newSpaces);
                            $itemPacked = true;
                            Helper::writeLog('hybrid-picking-tote-service', json_encode([
                                'job_id' => $orderJob->id,
                                'item_upc' => $task->item_upc,
                                'item_seq' => $i + 1, //产品顺序
                                'orientation' => $orientation,
                                'remainingVolume' => $this->calculateTotalVolume($remainingSpaces)
                            ], JSON_UNESCAPED_UNICODE));
                            break 2; // 跳出方向和空间循环
                        }
                    }
                }

                if (!$itemPacked) {
                    Helper::writeLog('hybrid-picking-tote-service', json_encode([
                        'id' => $orderJob->id,
                        'itemPacked' => $itemPacked,
                        'remainingSpaces' => $remainingSpaces,
                        'remainingVolume' => $this->calculateTotalVolume($remainingSpaces)
                    ], JSON_UNESCAPED_UNICODE));
                    return false; // 有一个物品无法放入，直接返回失败
                }
            }
        }
        Helper::writeLog('hybrid-picking-tote-service', json_encode([
            'id' => $orderJob->id,
            'remainingSpaces' => $remainingSpaces,
            'remainingVolume' => $this->calculateTotalVolume($remainingSpaces)
        ], JSON_UNESCAPED_UNICODE));
        return $remainingSpaces; // 所有物品都能放入
    }
}
