<?php

namespace App\Http\Controllers\Truck;

use Illuminate\Http\Request;
use App\Models\TruckOutboundOrder;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\TruckOutboundOrderTrait;

class OutboundOrdersHomeController extends Controller
{
    use TruckOutboundOrderTrait;

    protected $user_id;

    public function __construct()
    {
        $this->is_user = true;
        $this->user_id = auth()->id();
    }
    public function index(Request $request)
    {
        $query = TruckOutboundOrder::query();
        $res = $this->buildQuery($query, $request)->paginate(request('perPage', 50));
        return $this->response($res);
    }
    public function store(Request $request)
    {
        $order = $this->createOrder($request);
        $order->address;
        return $this->response($order);
    }
    public function show($id)
    {
        $order = $this->getOrder($id);
        $order->address;
        return $this->response($order);
    }
    public function update($id, Request $request)
    {
        $order = $this->getOrder($id);
        $this->editOrder($order, $request);
        return $this->response($order);
    }
    public function destroy($id)
    {
        $order = $this->getOrder($id);
        $this->deleteOrder($order);
        return $this->response();
    }
}
