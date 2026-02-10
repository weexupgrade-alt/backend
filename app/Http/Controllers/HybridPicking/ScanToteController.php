<?php

namespace App\Http\Controllers\HybridPicking;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\HybridPickingCommonTrait;
use App\Http\Requests\Admin\HybridPicking\ScanToteController\IndexRequest;
use App\Http\Requests\Admin\HybridPicking\ScanToteController\ScanToteRequest;
use App\Warehouse;
use App\Commodity;
use App\Helper;
use App\Models\HybridPickingOrderJob;
use App\Models\HybridPickingWall;
use App\Models\RobotTote;
use App\Services\HybridPicking\ToteService;
use App\Exceptions\LogicException;
use Milon\Barcode\Facades\DNS1DFacade;
use App\Services\Global\SnowflakeService;
use Illuminate\Support\Facades\Cache;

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
        $warehouse = Warehouse::find($warehouseId) ?? throw new LogicException(Helper::trans('hybrid-picking-job.warehouse-not-found'));
        // 扫描料箱
        $total = HybridPickingOrderJob::where('state', HybridPickingOrderJob::STATE_WAITING_FOR_PICKING)
            ->where('warehouse_id', $warehouse->id)
            ->count();
        $groupByToteType = HybridPickingOrderJob::where('state', HybridPickingOrderJob::STATE_WAITING_FOR_PICKING)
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
        $pickingBatchId = $request->input('picking_batch_id');
        /** @psalm-suppress UndefinedMagicMethod */
        $warehouseId = $request->inputValueEmptyDefault('warehouse_id', Commodity::currentWarehouse());
        $warehouse = Warehouse::find($warehouseId) ?? throw new LogicException(Helper::trans('hybrid-picking-job.warehouse-not-found'));



        if ($pickingBatchId != null) {
            $orderJob = HybridPickingOrderJob::select('tote_sn')->where('warehouse_id', $warehouseId)
                ->where('picking_batch_id', $pickingBatchId)
                ->where('state', HybridPickingOrderJob::STATE_PROCESSING)
                ->first();
            if (!$orderJob) {
                throw new LogicException(Helper::trans('hybrid-picking-job.picking-batch-not-found'));
            }
            $toteSn = $orderJob->tote_sn;
        }

        $tote = RobotTote::where('tote_sn', $toteSn)->where('warehouse_id', $warehouseId)->first();
        if (!$tote) {
            // @codingStandardsIgnoreLine
            throw new LogicException("料箱编号不存在");
        }

        $this->toteService->setWarehouse($warehouse);
        // 扫描料箱
        $this->toteService->scanTote($toteSn);
        // 检查料箱是否绑定了任务，绑定了则直接返回
        $orderJobs = $this->toteService->getOrderJobs();
        if (count($orderJobs) == 0) {
            // 检查有没有占用分拣墙
            $wall = HybridPickingWall::query()->where('warehouse_id', $warehouse->id)
            ->where('current_tote_id', $tote->id)
            ->first();
            if ($wall) {
                // @codingStandardsIgnoreLine
                throw new LogicException("当前料箱已与分拣墙绑定，请先完成分拣墙出库");
            }

            // 料箱没有绑定任务，获取推荐的拣货任务
            // 生成拣货ID
            $pickingBatchId = SnowflakeService::getInstance()->snowflake->id();
            // 防止并发领取任务
            $lock = Cache::lock('get_hybrid_picking_order_jobs_' . $warehouseId, 10);
            if ($lock->block(5)) {
                try {
                    $orderJobs = $this->toteService->newOrderJobs($pickingBatchId);
                } finally {
                    $lock->release();
                }
            } else {
                // 没有拿到锁
                throw new LogicException(Helper::trans('hybrid-picking-job.get-lock-failed'));
            }
        } else {
            $pickingBatchId = $orderJobs->first()->picking_batch_id;
        }
        return $this->response(['order_jobs' => $orderJobs, 'picking_batch_id' => $pickingBatchId, 'picking_batch_id_dns1' => DNS1DFacade::getBarcodePNG((string)$pickingBatchId, "C128B", 1, 50)]);
    }
}
