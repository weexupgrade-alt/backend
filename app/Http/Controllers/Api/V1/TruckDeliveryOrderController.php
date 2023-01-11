<?php

namespace App\Http\Controllers\Api\V1;

use Auth;
use App\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use App\Models\TruckQueryOrder;
use App\Models\TruckDeliveryOrder;
use App\Http\Controllers\Traits\TruckDeliveryOrderTrait;
use App\Exceptions\LogicException;

class TruckDeliveryOrderController extends ApiController
{
    use TruckDeliveryOrderTrait;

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
        try {
            $userId = $this->getUserId();
            $query = TruckDeliveryOrder::where('userId', $userId);
            $deliveryOrders = $this->buildQuery($query, $request)->paginate(request('limit'));
            return response()->json($deliveryOrders);
        } catch (LogicException $e) {
            return response()->json(['message'=>$e->getMessage()], 400);
        }
    }

    public function store(Request $request)
    {
        try {
            $userId = $this->getUserId();
            $order = $this->createOrder($request);
            return response()->json(['orderId'=>$order->id,'querySN'=>$order->querySN]);
        } catch (LogicException $e) {
            return response()->json(['message'=>$e->getMessage()], 400);
        }
    }
}
