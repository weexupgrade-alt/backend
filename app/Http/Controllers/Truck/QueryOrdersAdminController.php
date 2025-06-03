<?php

namespace App\Http\Controllers\Truck;

use App\Exceptions\LogicException;
use App\Http\Controllers\Controller;
use App\Helper;
use App\Http\Controllers\Traits\TruckQueryOrderTrait;
use App\Models\TruckQueryOrder;
use Auth;
use Carbon\Carbon;
use Illuminate\Http\Request;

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
            throw new LogicException(Helper::trans("query-orders-admin.update.cannot-modify"));
        }
        $order->adminId = $this->adminId;
        if ($request->has('validBefore')) {
            $order->validBefore = Carbon::parse($request->input('validBefore'))->endOfDay();
        }
        if ($request->has('drayage')) {
            $drayage = round($request->input('drayage'), 2);
            if ($drayage <= 0 || $drayage > 100000) {
                throw new LogicException(Helper::trans("query-orders-admin.update.invalid-freight"));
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
            throw new LogicException(Helper::trans("query-orders-admin.destroy.cannot-cancel"));
        }
        $order->delete();
        return $this->response();
    }
}
