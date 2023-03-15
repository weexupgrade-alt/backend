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
        $this->is_user = true;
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
        return $this->response([], "成功导入{$count}条记录");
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
