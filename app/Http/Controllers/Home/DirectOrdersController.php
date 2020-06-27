<?php

namespace App\Http\Controllers\Home;

use App\DirectOrder;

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
    public function index()
    {
        if (!\Auth::user()->can_use_direct_order) {
            return $this->response([], '未开通虚拟仓服务', 400);
        }

        $orders = $this->baseQuery->whereNull('entry_id')->get();
        return $this->response($orders);
    }

    public function create()
    {
        if (!\Auth::user()->can_use_direct_order) {
            return $this->response([], '未开通虚拟仓服务', 400);
        }

        return $this->response();
    }

    public function show($id)
    {
        $order = $this->baseQuery->withTrashed()->with('items.commodity')->find($id);
        return $this->response($order);
    }
}
