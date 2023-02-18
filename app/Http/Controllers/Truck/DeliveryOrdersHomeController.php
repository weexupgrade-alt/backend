<?php

namespace App\Http\Controllers\Truck;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Exceptions\LogicException;
use App\Models\TruckDeliveryOrder;
use App\Models\TruckQueryOrder;
use Carbon\Carbon;
use App\Http\Controllers\Traits\TruckDeliveryOrderTrait;

class DeliveryOrdersHomeController extends Controller
{
    use TruckDeliveryOrderTrait;
    protected $userId;

    public function __construct()
    {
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
        if ($order->userId != $this->userId) {
            throw new LogicException("You don't have permission to access this order");
        }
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
        if ($order->userId != $this->userId) {
            throw new LogicException("You don't have permission to access this order");
        }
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
    /**
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function getExternalCode($id)
    {
        $order = $this->getOrder($id);
        return $this->response($order->sendEmail());
    }
}
