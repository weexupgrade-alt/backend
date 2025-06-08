<?php

namespace App\Http\Controllers\HybridPicking;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\HybridPickingCommonTrait;
use App\Http\Requests\Admin\HybridPicking\ScanToteController\IndexRequest;
use App\Http\Requests\Admin\HybridPicking\ScanToteController\ScanToteRequest;
use App\Warehouse;
use App\Commodity;
use App\Models\HybridPickingOrderJob;
use App\Services\HybridPicking\ToteService;
use LogicException;

class ScanToteController extends Controller
{
    use HybridPickingCommonTrait;

    public function __construct(
        private ToteService $toteService,
    ) {
        $this->checkWarehouseSupport();
    }
    /**
     * 显示当前仓库待拣货混合作业数量
     * 与推荐扫描的料箱类型
     */
    public function orderJobStatus(IndexRequest $request)
    {
        /** @psalm-suppress UndefinedMagicMethod */
        $warehouseId = $request->inputValueEmptyDefault('warehouse_id', Commodity::currentWarehouse());
        $warehouse = Warehouse::find($warehouseId) ?? throw new LogicException("仓库不存在");
        // 扫描料箱
        $total = HybridPickingOrderJob::where('state', HybridPickingOrderJob::STATE_CREATED)
            ->where('warehouse_id', $warehouse->id)
            ->count();
        $groupByToteType = HybridPickingOrderJob::where('state', HybridPickingOrderJob::STATE_CREATED)
            ->where('warehouse_id', $warehouse->id)
            ->selectRaw('tote_type, count(*) as total')
            ->groupBy('tote_type')
            ->get();
        return $this->response(['total' => $total, 'types' => $groupByToteType]);
        // return ['total' => $total, ];
    }

    /**
     * 扫描料箱获取拣货任务
     * 领取新任务或返回已领取的任务
     */
    public function getOrderJobs(ScanToteRequest $request)
    {
        $toteSn = $request->input('tote_sn');
        /** @psalm-suppress UndefinedMagicMethod */
        $warehouseId = $request->inputValueEmptyDefault('warehouse_id', Commodity::currentWarehouse());
        $warehouse = Warehouse::find($warehouseId) ?? throw new LogicException("仓库不存在");

        $this->toteService->setWarehouse($warehouse);
        // 扫描料箱
        $this->toteService->scanTote($toteSn);
        // 检查料箱是否绑定了任务，绑定了则直接返回
        $orderJobs = $this->toteService->getOrderJobs();
        if (count($orderJobs) == 0) {
            // 料箱没有绑定任务，获取推荐的拣货任务
            $orderJobs = $this->toteService->newOrderJobs();
        }
        return $this->response(['order_jobs' => $orderJobs]);
    }
}
