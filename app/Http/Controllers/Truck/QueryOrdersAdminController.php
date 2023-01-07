<?php

namespace App\Http\Controllers\Truck;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Exceptions\LogicException;
use Auth;
use App\Models\TruckQueryOrder;
use App\Models\TruckChargeItem;
use Carbon\Carbon;

class QueryOrdersAdminController extends Controller
{
    public function __construct()
    {
        $this->adminId = Auth::guard('admin')->id();
    }

    protected function buildQuery($query, $request)
    {
        if ($request->input('status')) {
            // 查询单状态
            $query->where('status', $request->input('status'));
        }
        if ($request->input('querySN')) {
            // 查询单号
            $query->where('querySN', 'like', '%'.$request->input('querySN').'%');
        }

        if ($request->input('liveOrDrop')) {
            $query->where('liveOrDrop', $request->input('liveOrDrop'));
        }

        if ($request->input('predictedDeliveryStart')) {
            // 预计送达开始时间
            $query->where('predictedDeliveryStart', '>=', $request->input('predictedDeliveryStart'));
        }

        if ($request->input('predictedDeliveryEnd')) {
            // 预计送达结束时间
            $query->where('predictedDeliveryEnd', '<=', $request->input('predictedDeliveryEnd'));
        }

        return $query;
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        $query = TruckQueryOrder::Query();
        $res = $this->buildQuery($query, $request)->paginate(request('perPage', 20));
        $res->append('charge_items');
        return $this->response($res);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create(Request $request)
    {
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        return $this->response($this->getOrder($id));
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update($id, Request $request)
    {
        $order = $this->getOrder($id);
        if ($order->currentState() != TruckQueryOrder::STATE_QUERING &&
         $order->currentState() != TruckQueryOrder::STATE_AUTO_RESPONSED) {
            throw new LogicException("Can't update order in state ".$order->currentState());
        }

        $order->adminId = $this->adminId;

        if ($request->input('chargeItemId')) {
            $chargeItem = TruckChargeItem::find($request->input('chargeItemId'));
            if (empty($chargeItem)) {
                throw new LogicException("ChargeItemId is required");
            }
            $order->chargeItemId= $chargeItem->id;
            $order->validBefore = $chargeItem->validBefore;
        } else {
            $order->validBefore = Carbon::parse($request->input('validBefore'));
            $order->drayage = $request->input('drayage');
        }

        $vali = validator($order->toArray(), TruckQueryOrder::$rules);
        if ($vali->fails()) {
            throw new LogicException($vali->errors()->first());
        }
        $order->runEvent('answer');
        $order->checkdate()->save();
        return $this->response();
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        //
    }

    public function getOrder($id)
    {
        $order = TruckQueryOrder::find($id);
        if (empty($order)) {
            throw new LogicException("Order not found");
        }
        $order->append('charge_items');
        return $order;
    }
}
