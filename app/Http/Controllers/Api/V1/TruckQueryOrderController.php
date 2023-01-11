<?php

namespace App\Http\Controllers\Api\V1;

use Auth;
use App\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use App\Models\TruckQueryOrder;
use App\Http\Controllers\Traits\TruckQueryOrderTrait;
use App\Exceptions\LogicException;

class TruckQueryOrderController extends ApiController
{
    use TruckQueryOrderTrait;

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
            $query = TruckQueryOrder::where('userId', $userId);
            $queryOrders = $this->buildQuery($query, $request)->paginate(request('limit'));
            return response()->json($queryOrders);
        } catch (LogicException $e) {
            return response()->json(['message'=>$e->getMessage()], 400);
        }
    }

    public function store(Request $request)
    {
        try {
            $userId = $this->getUserId();
            $validatedData = $request->validate(TruckQueryOrder::$rules);
            $validatedData['dock'] = $this->matchPires($validatedData['dock']);
            $order = new TruckQueryOrder($validatedData);
            $order->userId = $userId;
            $order->fillDefault()->checkDate()->save();
            return response()->json(['orderId'=>$order->id,'querySN'=>$order->querySN]);
        } catch (LogicException $e) {
            return response()->json(['message'=>$e->getMessage()], 400);
        }
    }
    public function submit(Request $request)
    {
        // 提交询价单草稿
        try {
            $userId = $this->getUserId();
            $order = null;
            $id = $request->input('orderId');
            $sn = $request->input('querySN');
            if ($id) {
                if (!is_numeric($id)) {
                    throw new LogicException("Order ID must be numeric");
                }
                $order = TruckQueryOrder::find($id);
            } elseif ($sn) {
                $order = TruckQueryOrder::where('querySN', $sn)->first();
            }
            if (empty($order)) {
                throw new LogicException("Can't find query order");
            }
            if ($order->userId != $userId) {
                throw new LogicException("You don't have permission to access this order");
            }
            if ($order->status != TruckQueryOrder::STATE_DRAFT) {
                throw new LogicException("Query order already submitted");
            }
            $order->runEvent('query');
            return response()->json($order);
        } catch (LogicException $e) {
            return response()->json(['message'=>$e->getMessage()], 400);
        }
    }
    protected function matchPires($piers)
    {
        $list = array_keys(config('truck_dock_pier'));
        foreach ($list as $item) {
            $sublist = explode('/', $item);
            foreach ($sublist as $subitem) {
                $subitem_match = strtolower(str_replace(" ", "", $subitem));
                $pier_match =strtolower(str_replace(" ", "", $piers));
                if ($subitem_match === $pier_match) {
                    return $item;
                }
            }
        }
        return $piers;
    }
}
