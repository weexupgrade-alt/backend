<?php

namespace App\Http\Controllers\Robot;

use App\BulkOutboundOrder;
use App\OutboundOrder;
use App\Models\RobotToteBin;
use App\Models\RobotOrderJob;
use App\Models\RobotOrderJobTask;
use App\Exceptions\LogicException;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Database\Eloquent\Builder;
use App\Http\Controllers\Traits\ChainQuerySearch;
use App\Http\Controllers\Traits\RobotCommonTrait;
use App\Http\Requests\Admin\Robot\RobotOrderJobsRequest;
use App\Http\Requests\Admin\Robot\RobotScanOrderReqeust;
use App\Http\Requests\Admin\Robot\RobotOrderJobTasksRequest;

class RobotOrderJobsAdminController extends Controller
{
    use ChainQuerySearch;
    use RobotCommonTrait;

    public function __construct()
    {
        $this->checkWarehouseSupport();
    }

    public function index(RobotOrderJobsRequest $request)
    {
        $searchList = [
            'equals' => ['id', 'state','job_method', 'warehouse_id','admin_id', 'robot_id', 'robot_sn', 'tote_id', 'tote_sn', 'batch_id', 'bin_id', 'label_sn'],
            'between' => ['job_date'],
        ];

        // tasks 查询条件
        $orderId = $request->input('orderId');
        $barcodeOrSku = $request->input('barcodeOrSku');
        $withTrashed = $request->input('withTrashed', true); // 是否显示已删除的作业
        $filterFailed = $request->input('filterFailed', false); // 是否筛选已失败的作业
        $isBulk = $request->input('isBulk', false); // 区分大宗小包的作业

        $query = $this->chainQueryWithRequest(
            RobotOrderJob::query()
                ->when($withTrashed, function (Builder $query) {
                    $query->withTrashed();
                })
                ->when($filterFailed, function (Builder $query) {
                    $query->whereIn('state', [
                        RobotOrderJob::STATE_FAILED,
                        RobotOrderJob::STATE_MANUAL_SORTED,
                        RobotOrderJob::STATE_DESTROYED,
                    ]);
                })
                ->orderByDesc('created_at'),
            $request,
            $searchList
        );

        $query = $query->whereHas('tasks', function ($query) use ($orderId, $barcodeOrSku, $isBulk) {
            $outboundOrderClass = $isBulk ? BulkOutboundOrder::class : OutboundOrder::class;
            $query->withTrashed()->where('orderable_type', $outboundOrderClass);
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
    public function task(RobotOrderJobTasksRequest $request)
    {
        $searchList = [
            'equals' => ['state','task_type','job_id','container_id','storage_area','item_no','item_upc'],
            'like' => [],
            'between' => ['created_at'],
        ];

        $batchId = $request->input('batchId');
        $withTrashed = $request->input('withTrashed', true); // 是否显示已删除的子任务

        $query = $this->chainQueryWithRequest(
            RobotOrderJobTask::query()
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

    public function scanOrder(RobotScanOrderReqeust $request)
    {
        $query = $request->input('query');
        $searchLabelSn = RobotToteBin::where('label_sn', $query)->exists();

        $taskQuery = RobotOrderJobTask::where('order_completed', false)
                            ->where('state', RobotOrderJobTask::STATE_COMPLETED);
        // 区分大宗/小包
        $isBulk = $this->isBulkRoute();
        /** @var OutboundOrder|BulkOutboundOrder $outboundOrderClass */
        $outboundOrderClass = $isBulk ? BulkOutboundOrder::class : OutboundOrder::class;
        // 优先匹配 料箱编号
        if ($searchLabelSn) {
            if (!$this->labelScanable($query)) {
                throw new LogicException("不允许搜索输入的料箱编号");
            }
            $taskQuery = $taskQuery->whereHas('picks', function ($sub) use ($query) {
                return $sub->where('label_sn', $query);
            });
        } else {
            $taskQuery = $taskQuery->whereHas('job', function ($sub) {
                return $sub->where('single_unit', true);
            })->where('item_upc', $query);
        }
        $taskCount = $taskQuery->count();
        if ($taskCount == 0) {
            throw new LogicException('未找到机器人任务记录');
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
        $allLabelSn = [];
        foreach ($taskQuery->cursor() as $task) {
            $lockKey = 'ROBOT_SCAN_OUTBOUNDORDER_' . $outboundOrderClass . $task->orderable_id;
            try {
                if (Cache::get($lockKey)) {
                    throw new LogicException('该订单已被扫描，请勿重复扫描。');
                }
                $order = $outboundOrderClass::where('id', $task->orderable_id)->with('items.commodity')->first();
                if (!$order) {
                     throw new LogicException('未找到订单记录');
                }
                if (!$order->isState($outboundOrderClass::STATE_SORTED)) {
                    $humanState = $order->humanState();
                    throw new LogicException('订单状态不正确，该订单状态为：' . $humanState);
                }
                // PAC_SS 渠道,未填写价格不允许执行扣费
                if ('PAC_SS' == $order->shipping_channel_key && !$order->getRawOriginal('price_table')) {
                    throw new LogicException("订单：" . $order->orderId . ' 为 PAC_SS 渠道，未添加费用，不能扫描出库。');
                }
            } catch (LogicException $e) {
                // 找到的出库单不符合出库条件
                if ($taskCount == 1) {
                    // 若只剩一个订单，抛出异常
                    throw $e;
                }
                // 若还有其他出库单，跳过当前订单，寻找下一个符合条件的
                $order = null;
                continue;
            }
            if (!$searchLabelSn) {
                // 只针对商品条码扫码的情况上锁，料箱编码只对应一个出库单
                Cache::put($lockKey, true, 20);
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
        // 有可能所有出库单都已经被锁定
        if (!$order) {
            throw new LogicException('未找到符合条件的出库单');
        }

        $data = $order->toArray();
        $newItems = [];
        // 存在一样的商品 需要合并
        foreach ($data['items'] as $item) {
            if (isset($newItems[$item['commodity_id']])) {
                $newItems[$item['commodity_id']]['count'] += $item['count'];
            } else {
                $newItems[$item['commodity_id']] = $item;
            }
        }

        $data['items'] = array_values($newItems);
        $data['all_label_sn'] = $allLabelSn;
        return $this->response($data);
    }
}
