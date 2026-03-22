<?php

namespace App\Http\Controllers\HybridPicking;

use App\Commodity;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\ChainQuerySearch;
use App\Http\Controllers\Traits\RobotCommonTrait;
use App\Http\Requests\Admin\HybridPicking\HybridPickingEventLogsController\HybridPickingEventLogsRequest;
use App\Models\HybridPickingOrderJobEventLog;
use Illuminate\Database\Eloquent\Builder;

class HybridPickingEventLogsController extends Controller
{
    use ChainQuerySearch;
    use RobotCommonTrait;

    public function __construct()
    {
        $this->checkWarehouseSupport();
    }

    public function index(HybridPickingEventLogsRequest $request)
    {
        $searchList = [
            'equals' => [
                'jobable_id',
                'jobable_type',
                'event_name',
                'event_info',
                'request_id',
                'originator',
                'event_result',
                'is_exception',
                'exception_code',
                'exception_reason',
                'request_source',
            ],
            'between' => ['created_at'],
            'like' => ['meta'],
        ];
        /** @psalm-suppress UndefinedMagicMethod */
        $warehouseId = $request->inputValueEmptyDefault('warehouse_id', Commodity::currentWarehouse());

        $query = $this->chainQueryWithRequest(
            HybridPickingOrderJobEventLog::query()
                ->with('jobable')
                ->with('admin:id,username,default_warehouse')
                ->whereHas('jobable', function (Builder $query) use ($warehouseId) {
                    $query->where('warehouse_id', $warehouseId);
                })
                ->orderByDesc('created_at'),
            $request,
            $searchList
        );

        $res = $query->paginate(request('perPage', 20));
        return $this->response($res);
    }
}
