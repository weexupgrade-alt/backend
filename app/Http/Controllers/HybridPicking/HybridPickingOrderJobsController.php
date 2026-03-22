<?php

namespace App\Http\Controllers\HybridPicking;

use App\AdminUser;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\ChainQuerySearch;
use App\Http\Controllers\Traits\HybridPickingCommonTrait;
use App\Http\Requests\Admin\HybridPicking\HybridPickingOrderJobsController\HybridPickingOrderJobsRequest;
use App\Http\Requests\Admin\HybridPicking\HybridPickingOrderJobsController\HybridPickingOrderJobTasksRequest;
use App\Http\Requests\Admin\HybridPicking\HybridPickingOrderJobsController\HybridPickingScanOrderReqeust;
use App\Models\HybridPickingOrderJob;
use App\Models\HybridPickingOrderJobTask;
use App\Models\RobotToteBin;
use App\Models\RobotTote;
use App\Models\HybridPickingWall;
use App\Models\HybridPickingWallCell;
use App\Warehouse;
use App\OutboundOrder;
use App\Services\Internal\Notify\Feishu;
use App\Services\Business\Notify\NotifyServer;
use App\Services\Global\Validation\WarehouseAcl;
use App\ShippingChannel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use App\Services\Global\SnowflakeService;
use Milon\Barcode\Facades\DNS1DFacade;

class HybridPickingOrderJobsController extends Controller
{
    use ChainQuerySearch;
    use HybridPickingCommonTrait;

    public function __construct()
    {
        $this->checkWarehouseSupport();
    }

    public function index(HybridPickingOrderJobsRequest $request)
    {
        $searchList = [
            'equals' => ['id', 'state', 'job_method', 'admin_id', 'robot_id', 'robot_sn', 'tote_id', 'tote_sn', 'batch_id', 'bin_id', 'label_sn'],
            'between' => ['job_date'],
        ];

        /** @psalm-suppress UndefinedMagicMethod */
        $warehouseId = $request->inputValueEmptyDefault('warehouse_id', Commodity::currentWarehouse());

        // tasks 查询条件
        $orderId = $request->input('orderId');
        $barcodeOrSku = $request->input('barcodeOrSku');
        $withTrashed = $request->input('withTrashed', true); // 是否显示已删除的作业
        $filterFailed = $request->input('filterFailed', false); // 是否筛选已失败的作业

        $query = $this->chainQueryWithRequest(
            HybridPickingOrderJob::query()
                ->when($withTrashed, function (Builder $query) {
                    $query->withTrashed();
                })
                ->when($filterFailed, function (Builder $query) {
                    $query->whereIn('state', [
                        HybridPickingOrderJob::STATE_WAITING_FOR_MANUAL,
                        HybridPickingOrderJob::STATE_MANUAL_SORTED,
                        HybridPickingOrderJob::STATE_DESTROYED,
                    ])
                    ->orderByRaw("state = ? DESC", [
                        HybridPickingOrderJob::STATE_WAITING_FOR_MANUAL
                    ]);  // 让等待人工处理排在前面
                })
                ->orderByDesc('created_at'),
            $request,
            $searchList
        )->where('warehouse_id', $warehouseId);

        $query = $query->whereHas('tasks', function ($query) use ($orderId, $barcodeOrSku) {
            $query->withTrashed();
            $orderId && $query->where('order_sn', $orderId);
            if ($barcodeOrSku) {
                // 获取商品当前条码
                $barcodeOrSku = Commodity::getCommodityCurrentBarcode($barcodeOrSku);
                $query->where(function ($subQuery) use ($barcodeOrSku) {
                    $subQuery->where('item_no', $barcodeOrSku)
                        ->orWhere('item_upc', $barcodeOrSku); // 需要兼容旧条码搜索
                });
            }
        });

        $res = $query->with('tasks', function ($query) {
            $query->with('picks');
        })->paginate(request('perPage', 20));
        return $this->response($res);
    }

    public function task(HybridPickingOrderJobTasksRequest $request)
    {
        $searchList = [
            'equals' => ['state', 'task_type', 'job_id', 'container_id', 'storage_area', 'item_no', 'item_upc'],
            'like' => [],
            'between' => ['created_at'],
        ];

        $batchId = $request->input('batchId');
        $withTrashed = $request->input('withTrashed', true); // 是否显示已删除的子任务

        $query = $this->chainQueryWithRequest(
            HybridPickingOrderJobTask::query()
                ->with('commodity')
                ->when($withTrashed, function (Builder $query) {
                    $query->withTrashed();
                })
                ->when($batchId, function (Builder $query) use ($batchId) {
                    $query->whereHas('job', function (Builder $query) use ($batchId) {
                        $query->where('batch_id', $batchId);
                    });
                })
                ->with('picks')
                ->orderByDesc('created_at'),
            $request,
            $searchList
        );
        $res = $query->paginate(request('perPage', 20));
        return $this->response($res);
    }

    public function scanOrder(HybridPickingScanOrderReqeust $request)
    {
        $query = $request->input('query');
        $searchLabelSn = RobotToteBin::where('label_sn', $query)->exists();
        $searchOrderId = OutboundOrder::where('orderId', $query)->exists();
        $adminId = auth()->user()->id;
        $warehouseId = $request->inputValueEmptyDefault('warehouse_id', Commodity::currentWarehouse());
        $searchWallCell = HybridPickingWallCell::where('name', $query)->where('warehouse_id', $warehouseId)->first();
        $data = null;
        DB::transaction(function () use ($query, $searchLabelSn, $searchOrderId, $adminId, &$data, $searchWallCell, $warehouseId) {
            $taskQuery = HybridPickingOrderJobTask::where('order_completed', false)
                ->where('warehouse_id', $warehouseId)
                ->whereIn('state', [HybridPickingOrderJobTask::STATE_SORTED, HybridPickingOrderJobTask::STATE_SCANNED]);

            // 优先匹配 料箱编号
            if ($searchLabelSn) {
                if (!$this->labelScanable($query)) {
                    // @codingStandardsIgnoreLine
                    throw new LogicException("不允许搜索输入的料箱编号");
                }
                $taskQuery = $taskQuery->whereHas('picks', function ($sub) use ($query) {
                    return $sub->where('label_sn', $query);
                });
            // 按出库订单号匹配
            } elseif ($searchOrderId) {
                $taskQuery = $taskQuery->where('order_sn', $query);
            } elseif ($searchWallCell) {
                if ($searchWallCell->current_job_id != null) {
                    $job = HybridPickingOrderJob::find($searchWallCell->current_job_id);
                    if (!in_array($job->state, [HybridPickingOrderJob::STATE_WAITING_FOR_OUTBOUND, HybridPickingOrderJob::STATE_SCANNED])) {
                        // @codingStandardsIgnoreLine
                        throw new LogicException("该分拣墙格子的订单尚未完成二次分拣");
                    }
                }
                $taskQuery = $taskQuery->whereHas('job', function ($sub) use ($query) {
                    return $sub->where('resort_wall_cell', $query);
                });
            } else {
                // 获取商品当前条码
                $query = Commodity::getCommodityCurrentBarcode($query);
                $taskQuery = $taskQuery->whereHas('job', function ($sub) {
                    return $sub->where('single_unit', true);
                })->where('item_upc', $query); // 需要兼容旧条码搜索
            }
            $taskCount = $taskQuery->count();
            if ($taskCount == 0) {
                // @codingStandardsIgnoreLine
                throw new LogicException('未找到混合拣货任务记录');
            }
            /**
             * 针对商品条码搜索的情况，同一个商品条码可能关联多个出库单
             * 在扫描时，需要找到符合条件的出库单，若找到的出库单不符合出库条件，
             * 分两种情况：
             * 1. 有且仅有一个出库单，抛出不符合条件的异常
             * 2. 仍有其他出库单，跳过不符合条件的，搜索下一个
             * 料箱条码搜索的情况，同一个料箱条码只关联一个出库单，扫多少次都是同一个
             */
            $order = null;
            $hitLock = false; // 重复扫描到被锁的订单
            $allLabelSn = [];
            $exceptionArr = [];
            /** @var HybridPickingOrderJobTask  $task */
            foreach ($taskQuery->orderBy('id')->cursor() as $task) {
                try {
                    /** @var OutboundOrder $order */
                    $order = $this->getOneOrder($task->orderable_id);

                    $lockAdminId = $task->scan_user_id;
                    if ($lockAdminId) {
                        /** @var AdminUser $lockAdmin */
                        $lockAdmin = AdminUser::find($lockAdminId);
                        if ($lockAdminId != $adminId) {
                            // 同一个订单可以被锁定它的管理员多次扫出，但不能被其他管理员扫出
                            throw new LogicException("订单：{$order->orderId} 已被 {$lockAdmin->name} 锁定");
                        } else {
                            // 提醒管理员这是个已被锁定的订单,被重复扫描出来
                            $hitLock = true;
                            NotifyServer::sendInfo("混合拣货出库单：{$order->orderId} 被 {$lockAdmin->name} 重复扫描。", [Feishu::TAG_HYBRID_PICKING], Feishu::LEVEL_INFO, false);
                        }
                    }
                    if (!$order->isState(OutboundOrder::STATE_SORTED)) {
                        $humanState = $order->humanState();
                        throw new LogicException("订单：{$order->orderId} 状态不正确，该订单状态为：" . $humanState);
                    }
                    if ($order->scan_order_at) {
                        // https://github.com/zipto/backend-app/issues/2280#issuecomment-2201508198
                        // 已经扫描出库贴上LABEL的订单不允许再次扫描，这个时候订单因为缺货等其他原因，可能还没有被标记为完成
                        throw new LogicException("订单：{$order->orderId} 已被扫描并已打印LABEL。");
                    }

                    // 去掉渠道显性判断 PAC_SS 11. 是否允许执行扣费
                    // PAC_SS 渠道,未填写价格不允许执行扣费
                    /** @var ShippingChannel|null $shippingChannel */
                    $shippingChannel = $order->getShippingChannel();
                    if ($shippingChannel && !$shippingChannel->canExecCharge($order)) {
                        throw new LogicException("订单：{$order->orderId} 为 {$order->shipping_channel_key} 渠道，未添加费用，不能扫描出库。");
                    }
                } catch (LogicException $e) {
                    // 找到的出库单不符合出库条件
                    if ($taskCount == 1) {
                        // 若只剩一个订单，抛出异常
                        throw $e;
                    }
                    $exceptionArr[] = $e->getMessage();
                    // 若还有其他出库单，跳过当前订单，寻找下一个符合条件的
                    $order = null;
                    continue;
                }
                if (!$searchLabelSn && !$searchWallCell) {
                    // 只针对商品条码扫码的情况上锁，料箱编码只对应一个出库单
                    // 此订单只能被一个管理员扫描，不能被其他管理员扫描
                    $task->scan_user_id = $adminId;
                    $task->save();
                }

                // 所有相关的料箱编码都获取出来
                $task->picks()->each(function ($pick) use (&$allLabelSn) {
                    // 合并重复的料箱编码
                    if (!in_array($pick->label_sn, $allLabelSn)) {
                        $allLabelSn[] = $pick->label_sn;
                    }
                });
                // 符合条件，跳出搜索循环
                break;
            }
            // 所有的关联出库单都扫描过一次了，仍未找到符合条件的出库单
            // 有可能所有出库单都已经被锁定，输出所有异常提示信息
            if (!$order) {
                // @codingStandardsIgnoreLine
                $msg = '未找到符合条件的出库单:' . join(';', $exceptionArr);
                Helper::writeLog('hybrid_picking_scan_order', 'Query:' . $query . 'taskCount:' . $taskCount . ' , ' . $msg);
                throw new LogicException($msg);
            }

            // 检查订单所在仓库与当前登录仓库是否一致
            WarehouseAcl::validateOrderWarehouseOwnership($order->warehouse_id);

            // 标记对应混合拣货作业为已扫描
            HybridPickingOrderJobTask::orderScanned($order->id);

            $order->append('is_sf_order');
            $data = $order->toArray();
            $newItems = [];
            // 存在一样的商品 需要合并
            foreach ($data['items'] as $item) {
                // 追溯合并前的 SKU
                $item['commodity']['old_barCode'] = $item['commodity']['platformBarCodes'];
                $item['commodity']['old_SKU'] = $item['commodity']['platformSKUs'];

                if (isset($newItems[$item['commodity_id']])) {
                    $newItems[$item['commodity_id']]['count'] += $item['count'];
                } else {
                    $newItems[$item['commodity_id']] = $item;
                }
            }
            $data['items'] = array_values($newItems);
            $data['all_label_sn'] = $allLabelSn;
            $data['hit_lock'] = $hitLock;
        });
        Helper::writeLog('hybrid_picking_scan_order', 'Query:' . $query . ',Result:' . json_encode($data));
        return $this->response($data);
    }

    /**
     * 按实际订单类型返回一个订单
     */
    private function getOneOrder($id)
    {
        /** @var OutboundOrder|null $order */
        $order = OutboundOrder::query()
            ->with('items.commodity')
            ->find($id);

        if (!$order) {
            // @codingStandardsIgnoreLine
            throw new LogicException("未找到订单记录");
        }

        return $order;
    }


    public function resortStatus()
    {
        $perPage = 10; // 固定10个，这个接口不需要传入分页参数
        // 二次分拣任务情况统计
        $orderJobTableName = (new HybridPickingOrderJob())->getTable();
        $orderJobTaskTableName = (new HybridPickingOrderJobTask())->getTable();
        $commodityTableName = (new Commodity())->getTable();

        $data = DB::table($orderJobTaskTableName . ' as task')
            ->join($orderJobTableName . ' as job', 'task.job_id', '=', 'job.id')
            ->join($commodityTableName . ' as commodity', 'task.commodity_id', '=', 'commodity.id')
            ->select(
                'task.item_upc',
                'commodity.platformBarCodes as old_barcodes',
                DB::raw('SUM(task.exec_qty) as total')
            )
            ->where('task.state', HybridPickingOrderJobTask::STATE_PICKCOMPLETED)
            ->where('job.state', HybridPickingOrderJob::STATE_RESORTING)
            ->where('job.job_method', HybridPickingOrderJob::JOB_METHOD_STANDARD)
            ->groupBy('task.item_upc', 'commodity.platformBarCodes')
            ->orderByDesc('total')
            ->paginate($perPage);
        return $this->response($data);
    }

    public function resortGet(Request $request)
    {
        // // 输入条码，生成二次分拣批次
        $barcode = $request->input('barcode');
        if (!$barcode) {
            // @codingStandardsIgnoreLine
            throw new LogicException("请输入商品条码");
        }

        // 设备类型 web/网页, pda/手持设备
        $deviceType = $request->input('deviceType', 'web');

        $orderJobTableName = (new HybridPickingOrderJob())->getTable();
        $orderJobTaskTableName = (new HybridPickingOrderJobTask())->getTable();
        $commodityTableName = (new Commodity())->getTable();

        $baseQuery = DB::table($orderJobTaskTableName . ' as task')
            ->join($orderJobTableName . ' as job', 'task.job_id', '=', 'job.id')
            ->join($commodityTableName . ' as commodity', 'task.commodity_id', '=', 'commodity.id')
            ->select(
                ['task.id', 'task.commodity_id', 'commodity.platformBarCodes as old_barcodes', 'task.item_upc', 'task.exec_qty', 'task.job_id as job_id', 'task.resort_batch_id', 'job.label_sn','task.resort_user_id']
            )
            ->where('task.state', HybridPickingOrderJobTask::STATE_PICKCOMPLETED)
            ->where('job.state', HybridPickingOrderJob::STATE_RESORTING)
            ->where('job.job_method', HybridPickingOrderJob::JOB_METHOD_STANDARD)
            ->where('task.item_upc', $barcode);

        // 查询未完成的历史数据
        $remainTasksQuery = (clone $baseQuery)
            ->where('task.resort_user_id', auth()->user()->id)
            ->orderByDesc('task.exec_qty');

        // 手持设备只返回第一个任务
        if ('pda' === $deviceType) {
            $remainTasks = $remainTasksQuery->limit(1)->get();
        } else {
            $remainTasks = $remainTasksQuery->get();
        }

        if ($remainTasks->isNotEmpty()) {
            /** @psalm-suppress InvalidPropertyFetch */
            $resortBatchId = $remainTasks->first()->resort_batch_id;
            $tasks = $remainTasks;
        } else {
            $tasksQuery = (clone $baseQuery)->whereNull('task.resort_batch_id')
                ->orderByDesc('task.exec_qty');

            if ($deviceType === 'pda') {
                $tasks = $tasksQuery->limit(1)->get();
            } else {
                $tasks = $tasksQuery->get();
            }

            if ($tasks->isEmpty()) {
                // @codingStandardsIgnoreLine
                throw new LogicException("未找到可二次分拣的任务");
            }
            $resortBatchId = SnowflakeService::getInstance()->snowflake->id();
            $ids = $tasks->pluck('id');
            // 更新二次分拣批次ID
            DB::transaction(function () use ($ids, $resortBatchId) {
                HybridPickingOrderJobTask::whereIn('id', $ids)->update(
                    [
                        'resort_batch_id' => $resortBatchId,
                        'resort_user_id' => auth()->user()->id
                    ]
                );
            });
        }
        /** @psalm-suppress UndefinedDocblockClass */
        $data = [
            'resort_batch_id' => $resortBatchId,
            'tasks' => $tasks,
            'resort_batch_id_dns1' => DNS1DFacade::getBarcodePNG((string)$resortBatchId, "C128B", 1, 50),
        ];
        return $this->response($data);
    }

    public function resortQuery(Request $request)
    {
        // // 输入条码，生成二次分拣批次
        $resortBatchId = $request->input('resort_batch_id');
        if (!$resortBatchId) {
            // @codingStandardsIgnoreLine
            throw new LogicException("请输入二次分拣批次ID");
        }

        // 设备类型 web/网页, pda/手持设备
        $deviceType = $request->input('deviceType', 'web');

        $orderJobTableName = (new HybridPickingOrderJob())->getTable();
        $orderJobTaskTableName = (new HybridPickingOrderJobTask())->getTable();
        $commodityTableName = (new Commodity())->getTable();
        $tasksQuery = DB::table($orderJobTaskTableName . ' as task')
            ->join($orderJobTableName . ' as job', 'task.job_id', '=', 'job.id')
            ->join($commodityTableName . ' as commodity', 'task.commodity_id', '=', 'commodity.id')
            ->select(
                ['task.id', 'task.commodity_id', 'commodity.platformBarCodes as old_barcodes', 'task.item_upc', 'task.exec_qty', 'task.job_id as job_id', 'task.resort_batch_id', 'job.resort_wall_cell']
            )
            ->where('task.state', HybridPickingOrderJobTask::STATE_PICKCOMPLETED)
            ->where('job.state', HybridPickingOrderJob::STATE_RESORTING) // 查询「二次分拣中」的作业
            ->where('job.job_method', HybridPickingOrderJob::JOB_METHOD_STANDARD)
            ->where('task.resort_batch_id', $resortBatchId)
            ->orderByDesc('task.exec_qty');

        // 手持设备只返回第一个任务
        if ('pda' === $deviceType) {
            $tasks = $tasksQuery->limit(1)->get();
        } else {
            $tasks = $tasksQuery->get();
        }

        if ($tasks->isEmpty()) {
            // @codingStandardsIgnoreLine
            throw new LogicException("未找到对应批次的二次分拣的任务");
        }
        $data = [
            'resort_batch_id' => $resortBatchId,
            'tasks' => $tasks
        ];
        return $this->response($data);
        // 输入二次分拣批次编号，查询分拣任务
    }


    public function resortScanTote(Request $request)
    {
        // 料箱编号
        $toteSn = $request->input('tote_sn');
        if (!$toteSn) {
            // @codingStandardsIgnoreLine
            throw new LogicException("请输入料箱编号");
        }

        $warehouseId = $request->inputValueEmptyDefault('warehouse_id', Commodity::currentWarehouse());
        $warehouse = Warehouse::find($warehouseId) ?? throw new LogicException(Helper::trans('hybrid-picking-job.warehouse-not-found'));

        $tote = RobotTote::where('tote_sn', $toteSn)->where('warehouse_id', $warehouseId)->first();
        if (!$tote) {
            // @codingStandardsIgnoreLine
            throw new LogicException("料箱编号不存在");
        }

        $orderJobTableName = (new HybridPickingOrderJob())->getTable();
        $orderJobTaskTableName = (new HybridPickingOrderJobTask())->getTable();
        $commodityTableName = (new Commodity())->getTable();

        $tasksQuery = DB::table($orderJobTaskTableName . ' as task')
            ->join($orderJobTableName . ' as job', 'task.job_id', '=', 'job.id')
            ->join($commodityTableName . ' as commodity', 'task.commodity_id', '=', 'commodity.id')
            ->select(
                ['task.id', 'task.commodity_id', 'task.item_upc', 'commodity.platformBarCodes as old_barcodes', 'task.exec_qty', 'task.job_id as job_id', 'task.resort_batch_id', 'job.tote_sn','job.resort_wall_cell','task.resort_qty']
            )
            ->where('job.warehouse_id', $warehouseId)
            ->where('task.state', HybridPickingOrderJobTask::STATE_PICKCOMPLETED)
            ->whereIn('job.state', [HybridPickingOrderJob::STATE_WAITING_FOR_RESORT, HybridPickingOrderJob::STATE_RESORTING]) // 查询「等待二次分拣」和「二次分拣中」的作业
            ->where('job.job_method', HybridPickingOrderJob::JOB_METHOD_STANDARD)
            ->where('job.tote_sn', $toteSn)
            ->orderByDesc('task.exec_qty');

        $tasks = $tasksQuery->get();

        if ($tasks->isEmpty()) {
            // @codingStandardsIgnoreLine
            throw new LogicException("该料箱没有二次分拣的任务");
        }

        $resortBatchId = $tasks->first()->resort_batch_id;

        $wall = HybridPickingWall::query()->where('warehouse_id', $warehouse->id)
            ->where('current_tote_id', $tote->id)
            ->first();

        $data = [
            'total_amount' => $tasks->sum('exec_qty'),
            'resort_amount' => $tasks->sum('resort_qty'),
            'wall' => $wall,
            'resort_batch_id' => $resortBatchId,
            'resort_batch_id_dns1' => DNS1DFacade::getBarcodePNG((string)$resortBatchId, "C128B", 1, 50),
            'tasks' => $tasks,
        ];
        return $this->response($data);
        // 输入二次分拣批次编号，查询分拣任务
    }

    public function resortScanWall(Request $request)
    {
        // 料箱编号
        $toteSn = $request->input('tote_sn');
        if (!$toteSn) {
            // @codingStandardsIgnoreLine
            throw new LogicException("请输入料箱编号");
        }

        $warehouseId = $request->inputValueEmptyDefault('warehouse_id', Commodity::currentWarehouse());
        $warehouse = Warehouse::find($warehouseId) ?? throw new LogicException(Helper::trans('hybrid-picking-job.warehouse-not-found'));

        $tote = RobotTote::where('tote_sn', $toteSn)->where('warehouse_id', $warehouseId)->first();
        if (!$tote) {
            // @codingStandardsIgnoreLine
            throw new LogicException("料箱编号不存在");
        }

        // 分拣墙编号
        $wallSn = $request->input('wall_sn');
        if (!$wallSn) {
            // @codingStandardsIgnoreLine
            throw new LogicException("请输入分拣墙编号");
        }


        $wall = HybridPickingWall::query()->where('warehouse_id', $warehouse->id)
            ->where('name', $wallSn)
            ->first();
        if (!$wall) {
            // @codingStandardsIgnoreLine
            throw new LogicException("分拣墙不存在");
        }

        $alreadyBindWall = false;
        $bindWall = HybridPickingWall::query()->where('warehouse_id', $warehouse->id)
            ->where('current_tote_id', $tote->id)
            ->first();
        if ($bindWall) {
            if ($bindWall->name != $wallSn) {
                // @codingStandardsIgnoreLine
                throw new LogicException("该料箱已绑定其它分拣墙，请勿重复绑定");
            } else {
                // 已绑定过该分拣墙
                $alreadyBindWall = true;
            }
        }

        if ($wall->current_tote_id && $wall->current_tote_id != $tote->id) {
            // @codingStandardsIgnoreLine
            throw new LogicException("当前分拣墙已绑定其他料箱");
        }

        $orderJobTableName = (new HybridPickingOrderJob())->getTable();
        $orderJobTaskTableName = (new HybridPickingOrderJobTask())->getTable();
        $commodityTableName = (new Commodity())->getTable();

        $incompleteTasks = DB::table($orderJobTaskTableName . ' as task')
            ->join($orderJobTableName . ' as job', 'task.job_id', '=', 'job.id')
            ->select(
                ['task.id', 'task.item_upc', 'task.exec_qty', 'task.job_id as job_id', 'task.resort_batch_id', 'job.tote_sn', 'job.picking_batch_id']
            )
            ->where('job.warehouse_id', $warehouseId)
            ->whereIn('task.state', [HybridPickingOrderJobTask::STATE_PROCESSING, HybridPickingOrderJobTask::STATE_PICKED])
            ->where('job.state', HybridPickingOrderJob::STATE_PICKING)
            ->where('job.job_method', HybridPickingOrderJob::JOB_METHOD_STANDARD)
            ->where('job.tote_sn', $toteSn)
            ->get();
        if ($incompleteTasks->isNotEmpty()) {
            $pickingBatchId = $incompleteTasks->first()->picking_batch_id;
            // @codingStandardsIgnoreLine
            throw new LogicException("该料箱未完成全部拣货任务，无法二次分拣，拣货批次编号：".$pickingBatchId);
        }

        $tasksQuery = DB::table($orderJobTaskTableName . ' as task')
            ->join($orderJobTableName . ' as job', 'task.job_id', '=', 'job.id')
            ->join($commodityTableName . ' as commodity', 'task.commodity_id', '=', 'commodity.id')
            ->select(
                ['task.id', 'task.commodity_id', 'task.item_upc', 'commodity.platformBarCodes as old_barcodes', 'task.exec_qty', 'task.job_id as job_id', 'task.resort_batch_id', 'job.tote_sn','job.resort_wall_cell']
            )
            ->where('job.warehouse_id', $warehouseId)
            ->where('task.state', HybridPickingOrderJobTask::STATE_PICKCOMPLETED)
            ->whereIn('job.state', [HybridPickingOrderJob::STATE_WAITING_FOR_RESORT, HybridPickingOrderJob::STATE_RESORTING]) // 查询「等待二次分拣」和「二次分拣中」的作业
            ->where('job.job_method', HybridPickingOrderJob::JOB_METHOD_STANDARD)
            ->where('job.tote_sn', $toteSn)
            ->orderByDesc('task.exec_qty');

        $tasks = $tasksQuery->get();

        if ($tasks->isEmpty()) {
            // @codingStandardsIgnoreLine
            throw new LogicException("该料箱没有二次分拣的任务");
        }

        if ($alreadyBindWall) {
            $resortBatchId = $tasks->first()->resort_batch_id;
        } else {
            $resortBatchId = SnowflakeService::getInstance()->snowflake->id();

            DB::transaction(function () use (&$wall, $tote, &$tasks, $resortBatchId) {
                $wall = HybridPickingWall::lockForUpdate()->find($wall->id);

                $jobIds = $tasks->pluck('job_id')->unique()->values();

                // 获取并锁定可用的单元格
                $availableCells = HybridPickingWallCell::where('wall_id', $wall->id)
                    ->lockForUpdate()
                    ->orderBy('id')
                    ->get();
                // 分配任务
                foreach ($availableCells as $index => $cell) {
                    if (!isset($jobIds[$index])) {
                        break;
                    }
                    $cell->current_job_id = $jobIds[$index];
                    $cell->save();
                    foreach ($tasks as $task) {
                        if ($task->job_id == $jobIds[$index]) {
                            $task->resort_wall_cell = $cell->name;
                            $job = HybridPickingOrderJob::lockForUpdate()->find($task->job_id);
                            // 更新拣货作业状态为「二次分拣中」
                            if ($job->state != HybridPickingOrderJob::STATE_RESORTING) {
                                $job->state = HybridPickingOrderJob::STATE_RESORTING;
                                $job->resort_wall_cell = $cell->name;
                                $job->save();
                                $job->resortEvent($resortBatchId);
                            }
                        }
                    }
                }
                $wall->current_tote_id = $tote->id;
                $wall->save();

                $ids = $tasks->pluck('id');
                // 更新二次分拣批次ID
                HybridPickingOrderJobTask::whereIn('id', $ids)->update(
                    [
                        'resort_batch_id' => $resortBatchId,
                        'resort_user_id' => auth()->user()->id
                    ]
                );
            });
        }

        $data = [
            'total_amount' => $tasks->sum('exec_qty'),
            'resort_amount' => $tasks->sum('resort_qty'),
            'wall' => $wall,
            'alreadyBindWall' => $alreadyBindWall,
            'resort_batch_id' => $resortBatchId,
            'resort_batch_id_dns1' => DNS1DFacade::getBarcodePNG((string)$resortBatchId, "C128B", 1, 50),
            'tasks' => $tasks,
        ];
        return $this->response($data);
        // 输入二次分拣批次编号，查询分拣任务
    }



    public function resortScanBarcode(Request $request)
    {
        // 料箱编号
        $toteSn = $request->input('tote_sn');
        if (!$toteSn) {
            // @codingStandardsIgnoreLine
            throw new LogicException("请输入料箱编号");
        }

        /** @psalm-suppress UndefinedMagicMethod */
        $warehouseId = $request->inputValueEmptyDefault('warehouse_id', Commodity::currentWarehouse());
        $warehouse = Warehouse::find($warehouseId) ?? throw new LogicException(Helper::trans('hybrid-picking-job.warehouse-not-found'));

        $tote = RobotTote::where('tote_sn', $toteSn)->where('warehouse_id', $warehouseId)->first();
        if (!$tote) {
            // @codingStandardsIgnoreLine
            throw new LogicException("料箱编号不存在");
        }

        // 产品条码
        $barcode = $request->input('barcode');
        if (!$barcode) {
            // @codingStandardsIgnoreLine
            throw new LogicException("请输入产品条码");
        }

        // 获取商品当前条码
        $barcode = Commodity::getCommodityCurrentBarcode($barcode);

        $wall = HybridPickingWall::query()->where('warehouse_id', $warehouse->id)
        ->where('current_tote_id', $tote->id)
        ->first();

        if (!$wall) {
            // @codingStandardsIgnoreLine
            throw new LogicException("该料箱未绑定分拣墙，请先绑定分拣墙");
        }

        $orderJobTableName = (new HybridPickingOrderJob())->getTable();
        $orderJobTaskTableName = (new HybridPickingOrderJobTask())->getTable();
        $commodityTableName = (new Commodity())->getTable();

        $tasksQuery = DB::table($orderJobTaskTableName . ' as task')
            ->join($orderJobTableName . ' as job', 'task.job_id', '=', 'job.id')
            ->join($commodityTableName . ' as commodity', 'task.commodity_id', '=', 'commodity.id')
            ->select(
                ['task.id', 'task.commodity_id', 'commodity.platformBarCodes as old_barcodes', 'task.item_upc', 'task.exec_qty', 'task.job_id as job_id', 'task.resort_batch_id', 'job.tote_sn','job.resort_wall_cell']
            )
            ->where('job.warehouse_id', $warehouseId)
            ->where('task.state', HybridPickingOrderJobTask::STATE_PICKCOMPLETED)
            ->where('job.state', HybridPickingOrderJob::STATE_RESORTING) // 查询「二次分拣中」的作业
            ->where('job.job_method', HybridPickingOrderJob::JOB_METHOD_STANDARD)
            ->where('job.tote_sn', $toteSn)
            ->where('task.item_upc', $barcode) // 需要兼容旧条码搜索
            ->orderByDesc('task.exec_qty');

        $task = $tasksQuery->first();
        if (!$task) {
            // @codingStandardsIgnoreLine
            throw new LogicException("该条码没有二次分拣任务");
        }

        $data = [
            'wall' => $wall,
            'task' => $task,
        ];
        return $this->response($data);
        // 输入二次分拣批次编号，查询分拣任务
    }


    public function status(Request $request)
    {
        $warehouseId = $request->inputValueEmptyDefault('warehouse_id', Commodity::currentWarehouse());
        $warehouse = Warehouse::find($warehouseId) ?? throw new LogicException(Helper::trans('hybrid-picking-job.warehouse-not-found'));

        $singleStates = [
            HybridPickingOrderJob::STATE_WAITING_FOR_PICKING,
            HybridPickingOrderJob::STATE_PICKING,
            HybridPickingOrderJob::STATE_WAITING_FOR_OUTBOUND,
            HybridPickingOrderJob::STATE_WAITING_FOR_MANUAL
        ];

        // 按照作业类型统计不同状态的混合拣货作业数量
        $singleStatus = HybridPickingOrderJob::query()
            ->selectRaw('state, COUNT(*) as count')
            ->where('warehouse_id', $warehouseId)
            ->where('job_method', HybridPickingOrderJob::JOB_METHOD_SINGLE)
            ->groupBy('state')
            ->get()
            ->pluck('count', 'state')
            ->toArray();
        $singleStatus = collect($singleStates)->mapWithKeys(function ($state) use ($singleStatus) {
            return [$state => $singleStatus[$state] ?? 0];
        });
        $standardStates = [
            HybridPickingOrderJob::STATE_WAITING_FOR_PICKING,
            HybridPickingOrderJob::STATE_PICKING,
            HybridPickingOrderJob::STATE_WAITING_FOR_RESORT,
            HybridPickingOrderJob::STATE_RESORTING,
            HybridPickingOrderJob::STATE_WAITING_FOR_OUTBOUND,
            HybridPickingOrderJob::STATE_WAITING_FOR_MANUAL
        ];
        // 按照作业类型统计不同状态的混合拣货作业数量
        $standardStatus = HybridPickingOrderJob::query()
            ->selectRaw('state, COUNT(*) as count')
            ->where('warehouse_id', $warehouseId)
            ->where('job_method', HybridPickingOrderJob::JOB_METHOD_STANDARD)
            ->groupBy('state')
            ->get()
            ->pluck('count', 'state')
            ->toArray();
        $standardStatus = collect($standardStates)->mapWithKeys(function ($state) use ($standardStatus) {
            return [$state => $standardStatus[$state] ?? 0];
        });

        // 返回分拣墙和对应的料箱
        $walls = HybridPickingWall::query()
            ->select(['name', 'current_tote_id'])
            ->where('warehouse_id', $warehouseId)
            ->with('tote')
            ->orderByRaw("substring(name from 2)::int")
            ->get()
            ->toBase()
            ->map(function ($wall) {
                return [
                    'name' => $wall->name,
                    'tote_name' =>  $wall->tote?->tote_sn ?? null
                ];
            });

        return $this->response(
            [
                'jobs' =>
                [
                    HybridPickingOrderJob::JOB_METHOD_SINGLE => $singleStatus,
                    HybridPickingOrderJob::JOB_METHOD_STANDARD => $standardStatus
                ],
                'walls' => $walls
            ]
        );
    }
}
