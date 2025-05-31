<?php

namespace App\Http\Controllers\Truck;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\TruckInboundOrderTrait;
use App\Models\TruckInboundOrder;
use Illuminate\Http\Request;
use App\Helper;

class InboundOrdersHomeController extends Controller
{
    use TruckInboundOrderTrait;

    protected $userId;

    public function __construct()
    {
        $this->isUser = true;
        $this->userId = auth()->id();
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
        $order->outboundOrders->flatMap(function ($order) {
            $order->address;
        });
        return $this->response($order);
    }
    public function store(Request $request)
    {
        $order = $this->createOrder($request);
        return $this->response($order);
    }
    public function batchStore(Request $request)
    {
        $count = $this->importFromExcel($request);
        return $this->response([], Helper::trans('truck.inbound-orders-home.batch-store.import-success', ['count' => $count]));
    }
    public function update($id, Request $request)
    {
        $order = $this->getOrder($id);
        $this->editOrder($order, $request);
        return $this->response();
    }
    public function destroy($id)
    {
        $order = $this->getOrder($id);
        $this->deleteOrder($order);
        return $this->response();
    }
}
