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
            return view('bulk.index.deny');
        }

        return view('home.direct-orders.create');
    }

    public function show($id)
    {
        $order = $this->baseQuery->withTrashed()->with('items.commodity')->find($id);
        $html  = view('home.outbound-orders.show', compact('order'))->render();
        return response()->json($html);
    }
}
