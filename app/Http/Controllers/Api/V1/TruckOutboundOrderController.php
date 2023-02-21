<?php

namespace App\Http\Controllers\Api\V1;

use Auth;
use App\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use App\Exceptions\LogicException;
use App\Models\TruckOutboundOrder;
use App\Http\Controllers\Traits\TruckOutboundOrderTrait;

class TruckOutboundOrderController extends ApiController
{
    use TruckOutboundOrderTrait;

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
        $this->user_id = $this->getUserId();
        $query = TruckOutboundOrder::query();
        $res = $this->buildQuery($query, $request)->paginate(request('perPage', 50));
        return $this->response($res);
    }
    public function show($id)
    {
        $this->user_id = $this->getUserId();
        $order = $this->getOrder($id);
        $order->address;
        return $this->response($order);
    }
    public function store(Request $request)
    {
        $this->user_id = $this->getUserId();
        $order = $this->createOrder($request);
        return $this->response($order);
    }
}
