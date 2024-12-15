<?php

namespace App\Http\Controllers\Truck;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\TruckOutboundOrderTrait;
use App\Models\TruckOutboundOrder;
use Illuminate\Http\Request;

class OutboundOrdersAdminController extends Controller
{
    use truckOutboundOrderTrait;

    public function index(Request $request)
    {
        $query = TruckOutboundOrder::query();
        $res = $this->buildQuery($query, $request)->paginate(request('perPage', 50));
        return $this->response($res);
    }
    public function update($id, Request $request)
    {
        $order = $this->getOrder($id);
        $this->editOrder($order, $request);
        return $this->response($order);
    }
    public function show($id)
    {
        $order = $this->getOrder($id);
        $order->address;
        return $this->response($order);
    }
    public function destroy($id)
    {
        $order = $this->getOrder($id);
        $this->deleteOrder($order);
        return $this->response();
    }
}
