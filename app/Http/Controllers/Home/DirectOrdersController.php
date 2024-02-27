<?php

namespace App\Http\Controllers\Home;

use App\DirectOrder;
use App\Http\Requests\Home\DirectOrdersController\ShowRequest;
use Illuminate\Http\Request;

class DirectOrdersController extends BaseController
{
    protected $baseQuery;

    public function __construct()
    {
        parent::__construct();
        $this->middleware(function ($request, $next) {
            $this->baseQuery = DirectOrder::query()->where('user_id', $this->user->id);
            return $next($request);
        });
    }

    // 未上架的虚拟仓订单
    public function index(Request $request)
    {
        if (!\Auth::user()->can_use_direct_order) {
            return $this->response(['redirect' => 'user.dashboard'], __("exceptions.unactivated-direct-order-service"), 422);
        }

        $queryPerPage = $request->input('perPage');

        $query = $this->baseQuery->whereNull('entry_id');

        if ($queryPerPage && is_numeric($queryPerPage)) {
            $orders = $query->paginate($queryPerPage);
        } else {
            $orders = $query->get();
        }

        return $this->response($orders);
    }

    public function create()
    {
        if (!\Auth::user()->can_use_direct_order) {
            return $this->response(['redirect' => 'user.dashboard'], __("exceptions.unactivated-direct-order-service"), 422);
        }

        return $this->response();
    }

    public function show($id, ShowRequest $request)
    {
        $order = $this->baseQuery->withTrashed()->with('items.commodity')->find($id);
        return $this->response($order);
    }
}
