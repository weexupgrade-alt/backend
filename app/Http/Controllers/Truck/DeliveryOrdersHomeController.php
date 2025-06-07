<?php

namespace App\Http\Controllers\Truck;

use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\TruckDeliveryOrderTrait;
use App\Models\TruckDeliveryOrder;
use Illuminate\Http\Request;

class DeliveryOrdersHomeController extends Controller
{
    use TruckDeliveryOrderTrait;

    public function __construct()
    {
        $this->isUser = true;
        $this->userId = auth()->id();
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        $query = TruckDeliveryOrder::where('userId', $this->userId);
        $res = $this->buildQuery($query, $request)->paginate(request('perPage', 20));
        return $this->response($res);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $data = $request->toArray();
        $vali = validator($data, TruckDeliveryOrder::$rules);
        if ($vali->fails()) {
            throw new LogicException(Helper::trans('truck.delivery-orders-home.store.validation-error', ['error' => $vali->errors()->first()]));
        }
        $order = $this->createOrder($data);
        return $this->response(['orderId' => $order->id,'deliverySN' => $order->deliverySN]);
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        $order = $this->getOrder($id);
        $order->queryOrder;
        $order->makeVisible('deliveryFiles');
        if ($order->isState(TruckDeliveryOrder::STATE_DRAFT)) {
            $order->checkdetails()->save(); // 草稿状态可能更新价格表
        }
        $order->chargeTable = $order->old_charge_table;
        return $this->response($order);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        $order = $this->getOrder($id);
        $this->editOrder($order, $request);
        return $this->response();
    }

    /**
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function getExternalCode($id)
    {
        $order = $this->getOrder($id);
        return $this->response($order->sendEmail());
    }

    public function duplicate(Request $request)
    {
        $id = $request->input('delivery_id');
        $originOrder = $this->getOrder($id);
        $originOrder->queryOrder->valid();
        $new = new TruckDeliveryOrder([
            'queryId' => $originOrder->queryId,
            'email' => $originOrder->email,
            'chargeTable' => $originOrder->chargeTable,
            'shipUnloadAt' => $originOrder->shipUnloadAt,
            'freeChargeUntil' => $originOrder->freeChargeUntil,
            'freePerDiemUntil' => $originOrder->freePerDiemUntil,
            'containerNumber' => $originOrder->containerNumber,
            'punumber' => $originOrder->punumber,
            'history_change' => $originOrder->history_change,
            'extra_files' => $originOrder->extra_files,
        ]);
        $new->userId = $originOrder->userId;
        $new->arrivedAt = $originOrder->arrivedAt;
        $new->deliverySN = TruckDeliveryOrder::generateSN($originOrder->userId);
        $new->checkDetails()->save();
        $originOrder->queryOrder->checkUse();
        return $this->response($new);
    }
}
