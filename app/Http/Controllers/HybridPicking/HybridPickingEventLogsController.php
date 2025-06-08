<?php

namespace App\Http\Controllers\HybridPicking;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\ChainQuerySearch;
use App\Http\Controllers\Traits\RobotCommonTrait;
use App\Http\Requests\Admin\HybridPicking\HybridPickingEventLogsController\HybridPickingEventLogsRequest;
use App\Models\HybridPickingOrderJobEventLog;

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
            ],
            'between' => ['created_at'],
            'like' => ['meta'],
        ];

        $query = $this->chainQueryWithRequest(
            HybridPickingOrderJobEventLog::query()
                ->orderByDesc('created_at'),
            $request,
            $searchList
        );
        $res = $query->paginate(request('perPage', 20));
        return $this->response($res);
    }
}
