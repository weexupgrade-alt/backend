<?php

namespace App\Http\Controllers\Api\V1;

use Auth;
use App\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use App\Models\TruckInboundOrder;
use App\Exceptions\LogicException;
use App\Http\Controllers\Traits\TruckInboundOrderTrait;

class TruckInboundOrderController extends ApiController
{
    use TruckInboundOrderTrait;
    public $user_id;

    public function getUserId()
    {
        $user = Auth::user();
        if (empty($user) || !$user->can_use_truck_service) {
            throw new LogicException('尚未开通卡车服务');
        }
        return $user->id;
    }
    public function index(Request $request)
    {
        $query = TruckInboundOrder::query();
        $this->user_id = $this->getUserId();
        $res = $this->buildQuery($query, $request)->paginate(request('perPage', 50));
        return $this->response($res);
    }
    public function show($id)
    {
        $this->user_id = $this->getUserId();
        $order = $this->getOrder($id);
        if ($order->user_id != $this->user_id) {
            throw new LogicException("You don't have permission to access this order");
        }
        $order->outboundOrders;
        return $this->response($order);
    }
    public function store(Request $request)
    {
        $this->user_id = $this->getUserId();
        $order = $this->createOrder($request);
        return $this->response($order);
    }
}
