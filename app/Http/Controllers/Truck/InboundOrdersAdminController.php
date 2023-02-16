<?php

namespace App\Http\Controllers\Truck;

use Illuminate\Http\Request;
use App\Models\TruckInboundOrder;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\TruckInboundOrderTrait;

class InboundOrdersAdminController extends Controller
{
    use TruckInboundOrderTrait;
    public function index(Request $request)
    {
        $query = TruckInboundOrder::query();
        $res = $this->buildQuery($query, $request)->paginate(request('perPage', 50));
        return $this->response($res);
    }
    public function show($id)
    {
        $order = $this->getOrder($id);
        $order->outboundOrders;
        return $this->response($order);
    }
    public function update(Request $request, $id)
    {
        $order = $this->getOrder($id);
        $this->editOrder($order, $request);
        return $this->response();
    }
    public function destroy($id)
    {
        $order = $this->getOrder($id);
        $this->deleteOrder($order, true);
        return $this->response();
    }
}
