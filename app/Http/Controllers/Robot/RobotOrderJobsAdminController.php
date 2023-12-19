<?php

namespace App\Http\Controllers\Robot;

use App\OutboundOrder;
use Illuminate\Support\Str;
use App\Models\RobotOrderJob;
use App\Models\RobotOrderJobTask;
use App\Exceptions\LogicException;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\ChainQuerySearch;
use App\Http\Controllers\Traits\RobotCommonTrait;
use App\Http\Requests\Admin\Robot\RobotOrderJobsRequest;
use App\Http\Requests\Admin\Robot\RobotScanOrderReqeust;
use App\Http\Requests\Admin\Robot\RobotOrderJobTasksRequest;
use App\Models\RobotTote;
use App\Models\RobotToteBin;
use Illuminate\Database\Eloquent\Builder;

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
            'equals' => ['state','job_method', 'warehouse_id','admin_id', 'robot_id', 'robot_sn', 'tote_id', 'tote_sn', 'batch_id', 'bin_id', 'label_sn'],
            'between' => ['job_date'],
        ];

        // tasks 查询条件
        $orderId = $request->input('orderId');
        $barcodeOrSku = $request->input('barcodeOrSku');
        $withTrashed = $request->input('withTrashed', true); // 是否显示已删除的作业
        $filterFailed = $request->input('filterFailed', false); // 是否筛选已失败的作业（失败、已取消、被拒绝）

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

        $query = $query->whereHas('tasks', function ($query) use ($orderId, $barcodeOrSku) {
            $query->withTrashed();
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
            'equals' => ['state','task_type','job_id','container_id','storage_area'],
            'like' => ['item_no','item_upc'],
            'between' => ['created_at'],
        ];
        $query = $this->chainQueryWithRequest(
            RobotOrderJobTask::query()
                ->withTrashed()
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
        // 优先匹配 料箱编号
        if ($searchLabelSn) {
            if (!$this->labelScanable($query)) {
                throw new LogicException("不允许搜索输入的料箱编号");
            }
            /** @phpstan-ignore-next-line */
            $taskQuery = $taskQuery->whereHas('job', function ($sub) use ($query) {
                return $sub->where('label_sn', $query);
            });
        } else {
            /** @phpstan-ignore-next-line */
            $taskQuery = $taskQuery->whereHas('job', function ($sub) {
                return $sub->where('single_unit', true);
            })->where('item_upc', $query);
        }
        $task = $taskQuery->first();
        if (!$task) {
            throw new LogicException('未找到机器人任务记录');
        }
        $order = OutboundOrder::where('id', $task->orderable_id)->with('items.commodity')->first();
        if (!$order) {
            throw new LogicException('未找到订单记录');
        }
        if (!$order->isState(OutboundOrder::STATE_SORTED)) {
            $humanState = $order->humanState();
            throw new LogicException('订单状态不正确，该订单状态为：' . $humanState);
        }
        // PAC_SS 渠道,未填写价格不允许执行扣费
        if ('PAC_SS' == $order->shipping_channel_key && !$order->getRawOriginal('price_table')) {
            throw new LogicException("订单：" . $order->orderId . ' 为 PAC_SS 渠道，未添加费用，不能扫描出库。');
        }

        $data = $order->toArray();

        $newItems = [];

        foreach ($data['items'] as $item) {
            $exists = false;

            foreach ($newItems as $key => $newItem) {
                // 存在一样的商品 需要合并
                if ($newItem['commodity_id'] == $item['commodity_id']) {
                    $newItems[$key]['count'] += $item['count'];
                    $exists = true;
                    break;
                }
            }
            if (!$exists) {
                $newItems[] = $item;
            }
        }

        $data['items'] = $newItems;
        return $this->response($data);
    }
}
