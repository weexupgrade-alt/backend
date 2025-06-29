<?php

namespace App\Http\Controllers\HybridPicking;

use App\AdminUser;
use App\BulkOutboundOrder;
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
use App\OutboundOrder;
use App\OutboundOrderPickingBatch;
use App\Scopes\OutboundOrderTypeScope;
use App\Services\Internal\Notify\Feishu;
use App\Services\Business\Notify\NotifyServer;
use App\ShippingChannel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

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
            'equals' => ['id', 'state', 'job_method', 'warehouse_id', 'admin_id', 'robot_id', 'robot_sn', 'tote_id', 'tote_sn', 'batch_id', 'bin_id', 'label_sn'],
            'between' => ['job_date'],
        ];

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
                        HybridPickingOrderJob::STATE_FAILED,
                        HybridPickingOrderJob::STATE_MANUAL_SORTED,
                        HybridPickingOrderJob::STATE_DESTROYED,
                    ]);
                })
                ->orderByDesc('created_at'),
            $request,
            $searchList
        );

        $query = $query->whereHas('tasks', function ($query) use ($orderId, $barcodeOrSku) {
            $query->withTrashed()
                ->withoutGlobalScope(OutboundOrderTypeScope::class);
            $orderId && $query->where('order_sn', $orderId);
            if ($barcodeOrSku) {
                $query->where(function ($subQuery) use ($barcodeOrSku) {
                    $subQuery->where('item_no', $barcodeOrSku)
                        ->orWhere('item_upc', $barcodeOrSku);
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
        $adminId = auth()->user()->id;
        $data = null;
        DB::transaction(function () use ($query, $searchLabelSn, $adminId, &$data) {
            $taskQuery = HybridPickingOrderJobTask::where('order_completed', false);

            // 匹配类型
            $searchType = '';

            // 优先匹配 料箱编号
            if ($searchLabelSn) {
                if (!$this->labelScanable($query)) {
                    // @codingStandardsIgnoreLine
                    throw new LogicException("不允许搜索输入的料箱编号");
                }
                $taskQuery = $taskQuery
                    ->whereIn('state', [HybridPickingOrderJobTask::STATE_SORTED, HybridPickingOrderJobTask::STATE_SCANNED])
                    ->whereHas('picks', function ($sub) use ($query) {
                        return $sub->where('label_sn', $query);
                    });

                $searchType = 'label_sn';
            } else {
                $taskQuery = $taskQuery
                    ->whereIn('state', [HybridPickingOrderJobTask::STATE_SORTED, HybridPickingOrderJobTask::STATE_SCANNED, HybridPickingOrderJobTask::STATE_PROCESSING])
                    ->whereHas('job', function ($sub) {
                        return $sub->where('single_unit', true);
                    })
                    ->where('item_upc', $query);

                $searchType = 'item_upc';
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
                    /** @var OutboundOrder|BulkOutboundOrder $order */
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
                        // 匹配类型不是商品条码或者订单不是分拣中状态，直接结束
                        if ($searchType != 'item_upc' || OutboundOrder::STATE_SORTING != $order->state) {
                            $humanState = $order->humanState();
                            throw new LogicException("订单：{$order->orderId} 状态不正确，该订单状态为：" . $humanState);
                        }

                        // 匹配类型是商品条码，完成对应的拣货作业及子任务，订单变为已分拣，返回订单
                        /** @var OutboundOrder $order */
                        $order = $task->orderable;
                        $job = $task->job;

                        // 最后一次操作是放置料箱
                        if ('TOTEINDUCT' == $task->job->last_callback_event && OutboundOrder::STATE_SORTING == $order->state) {
                            // 作业下属子任务全部更新为已分拣
                            foreach ($job->tasks as $hybridPickingOrderJobTask) {
                                $hybridPickingOrderJobTask->state = HybridPickingOrderJobTask::STATE_SORTED;
                                $hybridPickingOrderJobTask->save();
                            }

                            // 作业标记为已分拣
                            $job->state = HybridPickingOrderJob::STATE_SORTED;
                            $job->save();

                            // 订单标记为已分拣
                            if (!$order->hasSorted()) {
                                $order->runEvent('finish_sort');
                            }

                            // 检查作业所属批次的拣货作业是否全部完成
                            /** @var OutboundOrderPickingBatch $batchOutboundOrder */
                            $batchOutboundOrder = OutboundOrderPickingBatch::query()->find($job->batch_id);
                            $batchOutboundOrder->checkIsHybridCompleted();
                        }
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
                if (!$searchLabelSn) {
                    // 只针对商品条码扫码的情况上锁，料箱编码只对应一个出库单
                    // 此订单只能被一个管理员扫描，不能被其他管理员扫描
                    $task->scan_user_id = $adminId;
                }
                $task->state = HybridPickingOrderJobTask::STATE_SCANNED;
                $task->save();
                // 检查对应拣货作业是否都已扫描
                $task->job->checkTaskScaned();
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

            $data = $order->toArray();
            $newItems = [];
            // 一件代发
            if ($order->isSmallOrder()) {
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
            } elseif ($order->isBulkOrder()) {
                /** @var BulkOutboundOrder $order */
                $order = $order; // 避免静态检查报错

                // 平台自提
                if (!in_array($order->order_type, OutboundOrder::typesForScan())) {
                    // @codingStandardsIgnoreLine
                    return $this->response([], '订单类型不正确，该订单类型为：' . $order->order_type, 422);
                }

                foreach ($order->hasManyItems as $item) {
                    $exists = false;
                    foreach ($newItems as $key => $newItem) {
                        // 存在一样的商品 需要合并
                        if ($newItem['commodity_id'] == $item->commodity_id) {
                            $newItems[$key]['count'] += $item->count;
                            $exists = true;
                            break;
                        }
                    }
                    if (!$exists) {
                        $_new = [
                            'commodity_id' => $item->commodity_id,
                            'count' => $item->count,
                            'commodity' => Commodity::query()->find($item->commodity_id)
                        ];

                        // 追溯合并前的 SKU
                        /** @psalm-suppress UndefinedMagicPropertyFetch */
                        $_new['commodity']['old_barCode'] = $_new['commodity']->platformBarCodes;
                        /** @psalm-suppress UndefinedMagicPropertyFetch */
                        $_new['commodity']['old_SKU'] = $_new['commodity']->platformSKUs;

                        $newItems[] = $_new;
                    }
                }
                $data['package_type'] = $order->package_type;
                $data['label_image_url'] = $order->label_image_url;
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
        /** @var OutboundOrder|BulkOutboundOrder|null $order */
        $order = OutboundOrder::query()
            ->withoutGlobalScope(OutboundOrderTypeScope::class)
            ->with('items.commodity')
            ->find($id);

        if (!$order) {
            // @codingStandardsIgnoreLine
            throw new LogicException("未找到订单记录");
        }

        if (in_array($order->order_type, BulkOutboundOrder::supportOrderTypes())) {
            $order = BulkOutboundOrder::query()->find($id);
        } else {
            $order = OutboundOrder::query()->find($id);
        }

        return $order;
    }
}
