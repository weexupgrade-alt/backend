<?php

namespace App\Http\Controllers\HybridPicking;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\ChainQuerySearch;
use App\Http\Controllers\Traits\HybridPickingCommonTrait;
use App\Http\Requests\Admin\HybridPicking\HybridPickingOrderJobsController\HybridPickingOrderJobsRequest;
use App\Http\Requests\Admin\HybridPicking\HybridPickingOrderJobsController\HybridPickingOrderJobTasksRequest;
use App\Models\HybridPickingOrderJob;
use App\Models\HybridPickingOrderJobTask;
use App\Services\DataType\Scopes\OutboundOrderTypeScope;
use Illuminate\Database\Eloquent\Builder;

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
}
