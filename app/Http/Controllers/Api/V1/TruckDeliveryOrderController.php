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
use App\Helper;

class TruckDeliveryOrderController extends ApiController
{
    use TruckDeliveryOrderTrait;

    public function __construct()
    {
        $this->is_user = true;
    }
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
            $this->userId = $this->getUserId();
            $data = [
                'queryId' => $request->input('query_id'),
                'email' => $request->input('email'),
                'arrivedAt' => $request->input('arrived_at'),
                'freeChargeUntil' => $request->input('free_charge_until'),
                'freePerDiemUntil' => $request->input('free_per_diem_until'),
                'shipUnloadAt' => $request->input('ship_unload_at'),
            ];
            $vali = validator($data, TruckDeliveryOrder::$rules);
            if ($vali->fails()) {
                throw new LogicException($vali->errors()->first());
            }
            $order = $this->createOrder($data);
            $base64 = $request->input('do_base64');
            if ($base64) {
                $year = date('Y');
                $month = date('m');
                $key = "delivery-files/{$year}/{$month}/" . Helper::createUuid();
                $doUrl = Helper::uploadBase64Image($base64, $key);
                $order->saveDourl($doUrl);
                $order->save();
            }
            return response()->json($order);
        } catch (LogicException $e) {
            return response()->json(['message'=>$e->getMessage()], 400);
        }
    }
}
