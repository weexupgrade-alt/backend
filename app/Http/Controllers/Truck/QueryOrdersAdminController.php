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
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update($id, Request $request)
    {
        $order = $this->getOrder($id);
        if ($request->has('host_remark')) {
            $order->host_remark = $request->input('host_remark');
            $order->save();
            return $this->response();
        }
        if (
            $order->currentState() != TruckQueryOrder::STATE_QUERING &&
            $order->currentState() != TruckQueryOrder::STATE_AUTO_RESPONSED
        ) {
            throw new LogicException("不能修改这个询价单");
        }
        $order->adminId = $this->adminId;
        if ($request->has('validBefore')) {
            $order->validBefore = Carbon::parse($request->input('validBefore'))->endOfDay();
        }
        if ($request->has('drayage')) {
            $drayage = round($request->input('drayage'), 2);
            if ($drayage <= 0 || $drayage > 100000) {
                throw new LogicException("运费填写有误");
            }
            $order->drayage = $drayage;
        }
        $order->checkdate()->save();

        if ($request->has('event') && $request->input('event') == 'answer') {
            $order->runEvent('answer');
        }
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
        return $this->response();
    }
}
