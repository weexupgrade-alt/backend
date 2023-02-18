<?php

namespace App\Http\Controllers\Truck;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Exceptions\LogicException;
use App\Models\TruckDeliveryOrder;
use App\Models\TruckQueryOrder;
use Auth;
use Carbon\Carbon;
use App\Http\Controllers\Traits\TruckDeliveryOrderTrait;

class DeliveryOrdersAdminController extends Controller
{
    use TruckDeliveryOrderTrait;
    protected $adminId;

    public function __construct()
    {
        $this->adminId = Auth::guard('admin')->id();
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        $query = TruckDeliveryOrder::query();
        $res = $this->buildQuery($query, $request)->paginate(request('perPage', 20));
        return $this->response($res);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        //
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
            throw new LogicException($vali->errors()->first());
        }
        $order = $this->createOrder($data);
        return $this->response(['orderId'=>$order->id,'deliverySN'=>$order->deliverySN]);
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
        return $this->response($order);
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        //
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
        $order->adminId = $this->adminId;
        $this->editOrder($order, $request);
        return $this->response();
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        //
    }

    public function duplicate(Request $request)
    {
        $id = $request->input('delivery_id');
        $originOrder = $this->getOrder($id);
        if (!$originOrder->queryOrder) {
            throw new LogicException("关联的询价单未找到");
        }
        $originOrder->queryOrder->valid();
        $new = new TruckDeliveryOrder([
            'queryId' => $originOrder->queryId,
            'adminId' => $this->adminId,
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
