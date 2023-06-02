<?php

namespace App\Http\Controllers\Truck;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Exceptions\LogicException;
use App\Models\TruckDeliveryOrder;
use App\Models\TruckQueryOrder;
use Auth;
use Carbon\Carbon;
use App\Http\Controllers\Traits\TruckDeliveryOrderTrait;

class DeliveryOrdersAdminController extends Controller
{
    use TruckDeliveryOrderTrait;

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
        $query = TruckDeliveryOrder::query();
        $res = $this->buildQuery($query, $request)->paginate(request('perPage', 20));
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
        $order = $this->getOrder($id);
        $order->queryOrder;
        $order->makeVisible('deliveryFiles');
        $order->chargeTable = $order->old_charge_table;
        return $this->response($order);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        $order = $this->getOrder($id);
        $order->adminId = $this->adminId;
        $this->editOrder($order, $request);
        return $this->response();
    }
}
