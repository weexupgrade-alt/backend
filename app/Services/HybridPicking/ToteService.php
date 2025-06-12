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

class ToteService
{
    private $config;
    private ?Warehouse $warehouse;
    private ?RobotTote $tote;
    private ?string $toteType = null;

    public function __construct(private OrderJobService $orderJobService)
    {
        $this->config = config('hybrid_tote');
    }

    public function getToteConfig()
    {
        $toteType = $this->getToteType();
        if (!isset($this->config['tote_types'][$toteType])) {
            throw new LogicException("不支持的料箱类型");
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
            throw new LogicException("请先设置仓库");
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
            throw new LogicException("不支持的拣货任务方式");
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
                throw new LogicException("无法识别的料箱类型，编号: {$toteSn}");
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
            throw new LogicException("料箱编号格式错误");
        }

        $warehouseId = $this->getWarehouse()->id;

        $tote = RobotTote::where('warehouse_id', $warehouseId)->where('tote_sn', $toteSn)->first();
        if (!$tote) {
            throw new LogicException("料箱不存在");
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
            throw new LogicException("请先扫描料箱");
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
        return HybridPickingOrderJob::where('warehouse_id', $warehouseId)
            ->where('tote_sn', $toteSn)
            ->where('state', HybridPickingOrderJob::STATE_PROCESSING)
            ->with('tasks', function ($query) {
                $query->with('picks');
            })
            ->get();
    }

    /**
     * 根据料箱类型和格子分配拣货任务
     * @return HybridPickingOrderJob[]
     * @throws LogicException
     */
    public function newOrderJobs()
    {
        $orderJobs = [];

        $toteType = $this->getToteType();
        $toteConfig = $this->getToteConfig();
        // 动态任务数量，如果是动态任务数量，则需要检查任务是否可以放入
        $dynamicJobs = $toteConfig['dynamic_jobs'];

        $toteRemainSpace = $this->getInnerSpaceByType($toteType);
        $toteBins = $this->getTote()->bins;
        // 给料箱格子分配任务
        foreach ($toteBins as $toteBin) {
            do {
                $orderJob =  $this->getOrderJobService()->getJob($toteType);

                if ($orderJob == null) {
                    break;
                }
                // 动态作业数量
                if ($dynamicJobs) { // X1 料箱需要检查任务中的产品是否可以放入
                    $toteRemainSpace = $this->canFitJob($toteRemainSpace, $orderJob);
                    if ($toteRemainSpace === false) {
                        // 料箱已放满，放不下新的任务，丢回队列中
                        $this->getOrderJobService()->returnJob($orderJob);
                        $dynamicJobs = false;
                        break;
                    }
                }
                // 放置料箱
                $this->toteInduct($toteBin, $orderJob);
                $orderJobs[] = $orderJob;
            } while ($dynamicJobs);
        }
        if (count($orderJobs) == 0) {
            throw new LogicException("没有可分配的拣货任务");
        }
        return $orderJobs;
    }

    /** 料箱放置 */
    public function toteInduct(RobotToteBin $toteBin, HybridPickingOrderJob $orderJob): void
    {
        $requestData = [
            'EventType' => 'TOTEINDUCT',
            'JobId' => $orderJob->id,
            'JobStatus' => "COMPLETED",
            'JobDate' => Carbon::now(),
            'RequestId' => Str::uuid(),
            'ToteId' => $toteBin->label_sn,
            "JobRobot" => null,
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
        $toteTypes = $this->getToteTypesByJobMethod($orderJob->job_method);
        $orderJobToteType = null;
        // 从小到大依次匹配料箱类型
        foreach ($toteTypes as $toteType) {
            $remianSpace = $this->getInnerSpaceByType($toteType);
            if ($this->canFitJob($remianSpace, $orderJob)) {
                $orderJobToteType = $toteType;
                break;
            }
        }

        // 如果没有匹配到料箱，以通用料箱 T 系列兜底
        if ($orderJobToteType == null) {
            $orderJobToteType = $this->getGeneralToteType();
        }
        return $orderJobToteType;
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
        $scale_factor = pow(0.8, 1 / 3); // 缩放因子为 0.8 的立方根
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
