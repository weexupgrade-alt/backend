<?php

namespace App\Http\Controllers\Home;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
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

        return $this->response(compact('order'));
    }
}
