<?php

namespace App\Http\Controllers\Truck;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Exceptions\LogicException;
use Auth;
use App\Models\TruckQueryOrder;
use Carbon\Carbon;
use App\Http\Controllers\Traits\TruckQueryOrderTrait;

class QueryOrdersAdminController extends Controller
{
    use TruckQueryOrderTrait;

    protected $adminId;

    public function __construct()
    {
        $this->adminId = Auth::guard('admin')->id();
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
        $order->validBefore = Carbon::parse($request->input('validBefore'));
        $drayage = round($request->input('drayage'), 2);
        if ($drayage <= 0) {
            throw new LogicException("运费必须大于0");
        }
        $order->drayage = $drayage;
        if ($request->has('host_remark')) {
            $order->host_remark = $request->input('host_remark');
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
        $order = $this->getOrder($id);
        if (count($order->deliveryOrders) > 0) {
            throw new LogicException("该询价单不能作废");
        }
        $order->delete();
    }
}
