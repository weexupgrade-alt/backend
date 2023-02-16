<?php

namespace App\Http\Controllers\Truck;

use Illuminate\Http\Request;
use App\Models\TruckInboundOrder;
use App\Exceptions\LogicException;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\TruckInboundOrderTrait;

class InboundOrdersHomeController extends Controller
{
    use TruckInboundOrderTrait;

    protected $user_id;

    public function __construct()
    {
        $this->user_id = auth()->id();
    }

    public function index(Request $request)
    {
        $query = TruckInboundOrder::query();
        $res = $this->buildQuery($query, $request)->paginate(request('perPage', 50));
        return $this->response($res);
    }
    public function show($id)
    {
        $order = $this->getOrder($id);
        if ($order->user_id != $this->user_id) {
            throw new LogicException("You don't have permission to access this order");
        }
        $order->outboundOrders;
        return $this->response($order);
    }
    public function store(Request $request)
    {
        $order = $this->createOrder($request);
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
        if ($order->currentState() != TruckInboundOrder::STATE_DRAFT) {
            throw new LogicException("You can't delete this order");
        }
        $this->deleteOrder($order);
        return $this->response();
    }
}
