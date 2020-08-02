<?php

namespace App\Http\Controllers\Home;

use App\DirectOrder;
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
            return $this->response([], '未开通虚拟仓服务', 400);
        }

        $queryPerPage = $request->input('perPage');

        $query = $this->baseQuery->whereNull('entry_id');

        if ($queryPerPage && is_numeric($queryPerPage)) {
            $orders = $query->paginate($queryPerPage)->appends(['actions', 'show_state']);
        } else {
            $orders = $query->get()->appends(['actions', 'show_state']);
        }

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
