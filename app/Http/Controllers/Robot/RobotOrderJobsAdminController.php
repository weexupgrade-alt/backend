<?php

namespace App\Http\Controllers\Robot;

use App\Models\RobotOrderJob;
use App\Models\RobotOrderJobTask;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\ChainQuerySearch;
use App\Http\Controllers\Traits\RobotCommonTrait;
use App\Http\Requests\Admin\Robot\RobotOrderJobsRequest;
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
            'equals' => ['state','job_method', 'warehouse_id','admin_id', 'robot_id', 'robot_sn', 'tote_id', 'tote_sn', 'batch_id', 'bin_id', 'label_sn'],
            'between' => ['job_date'],
        ];

        // tasks 查询条件
        $orderId = $request->input('orderId');
        $barcodeOrSku = $request->input('barcodeOrSku');

        $query = $this->chainQueryWithRequest(
            RobotOrderJob::query()
                ->withTrashed()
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
        $res = $query->with('tasks')->paginate(request('perPage', 20));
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
                ->orderByDesc('created_at'),
            $request,
            $searchList
        );
        $res = $query->paginate(request('perPage', 20));
        return $this->response($res);
    }
}
