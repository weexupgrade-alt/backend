<?php

namespace App\Http\Controllers\Truck;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Exceptions\LogicException;
use App\Models\TruckDeliveryOrder;
use App\Models\TruckQueryOrder;
use Auth;
use Carbon\Carbon;

class DeliveryOrdersAdminController extends Controller
{
    public function __construct()
    {
        $this->adminId = Auth::guard('admin')->id();
    }
    protected function buildQuery($query, $request)
    {
        if ($request->input('state')) {
            // 送货单状态
            $query->where('state', $request->input('state'));
        }

        if ($request->input('userId')) {
            // 关联的 CLIENT_ID
            $query->where('userId', $request->input('userId'));
        }

        if ($request->input('deliverySN')) {
            // 送货单号
            $query->where('deliverySN', 'like', '%'.$request->input('deliverySN').'%');
        }
        $query->with('queryOrder:id,querySN');

        return $query;
    }
    public function getOrder($id)
    {
        $order = TruckDeliveryOrder::find($id);
        if (empty($order)) {
            throw new LogicException("Order not found");
        }

        return $order;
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
        $validatedData = $request->validate(TruckDeliveryOrder::$rules);
        $query = TruckQueryOrder::find($validatedData['queryId']);
        if (empty($query)) {
            throw new LogicException("Query order not found");
        }
        if (!$query->isAnswered()) {
            throw new LogicException("Query order must be answered");
        }
        $query->valid();

        $emailVali = validator(['emails' =>explode(',', $validatedData['email'])], ['emails.*'=>'required|email']);
        if ($emailVali->fails()) {
            throw new LogicException('Invalid email address');
        }
        $order = new TruckDeliveryOrder($validatedData);
        if (isset($validatedData['arrivedAt'])) {
            $order->arrivedAt = Carbon::parse($validatedData['arrivedAt']);
        }
        if (isset($validatedData['shipUnloadAt'])) {
            $order->shipUnloadAt = Carbon::parse($validatedData['shipUnloadAt']);
        }
        if (isset($validatedData['freeChargeUntil'])) {
            $order->freeChargeUntil = Carbon::parse($validatedData['freeChargeUntil']);
        }
        if (isset($validatedData['dourl'])) {
            $order->saveDourl($validatedData['dourl']);
        }
        $order->chargeTable = $query->charge_items;
        $order->adminId = $this->adminId;
        $order->userId = $query->userId;
        $order->deliverySN = TruckDeliveryOrder::generateSN($query->userId);
        $order->checkDetails()->save();
        $query->checkUse();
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

        foreach ($order->getFillable() as $key) {
            if ($request->input($key)) {
                $tmp = $request->input($key);
                if ($key == 'arrivedAt' || $key == 'shipUnloadAt' || $key == 'freeChargeUntil') {
                    $tmp = Carbon::parse($request->input($key));
                }
                if ($key == 'email') {
                    $emailVali = validator(['emails' =>explode(',', $request->input('email'))], ['emails.*'=>'required|email']);
                    if ($emailVali->fails()) {
                        throw new LogicException('Invalid email address');
                    }
                }
                $order->editable($key)->setAttribute($key, $tmp);
            }
        }
        if ($request->input('dourl')) {
            $order->saveDourl($request->input('dourl'));
        }
        $vali = validator($order->toArray(), TruckDeliveryOrder::$rules);
        if ($vali->fails()) {
            throw new LogicException($vali->errors()->first());
        }
        if ($request->input('event')) {
            $order->runEvent($request->input('event'));
        }
        $order->checkDetails()->save();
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
}
