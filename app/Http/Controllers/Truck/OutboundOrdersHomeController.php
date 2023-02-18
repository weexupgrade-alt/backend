<?php

namespace App\Http\Controllers\Truck;

use Illuminate\Http\Request;
use App\Models\TruckInboundOrder;
use App\Models\TruckOutboundOrder;
use App\Exceptions\LogicException;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\TruckOutboundOrderTrait;

class OutboundOrdersHomeController extends Controller
{
    use TruckOutboundOrderTrait;

    protected $user_id;

    public function __construct()
    {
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
        return $this->response($order);
    }
    public function show($id)
    {
        $order = $this->getOrder($id);
        if ($order->user_id != $this->user_id) {
            throw new LogicException("You don't have permission to access this order");
        }
        $order->address;
        return $this->response($order);
    }
    public function update($id, Request $request)
    {
        $order = $this->getOrder($id);
        if ($order->user_id != $this->user_id) {
            throw new LogicException("You don't have permission to access this order");
        }
        $this->editOrder($order, $request);
        return $this->response();
    }
    public function destroy($id)
    {
        $order = $this->getOrder($id);
        if ($order->user_id != $this->user_id) {
            throw new LogicException("You don't have permission to access this order");
        }
        if ($order->inboundOrder->currentState() != TruckInboundOrder::STATE_DRAFT) {
            throw new LogicException("You can't delete this outbound order");
        }
        $this->deleteOrder($order);
        return $this->response();
    }
}
