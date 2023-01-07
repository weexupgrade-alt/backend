<?php

namespace App\Http\Controllers\Truck;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\TruckQueryOrder;
use App\Exceptions\LogicException;
use Carbon\Carbon;

class QueryOrdersHomeController extends Controller
{
    public function __construct()
    {
        $this->userId = auth()->id();
    }

    protected function buildQuery($query, $request)
    {
        if ($request->input('status')) {
            // 查询单状态
            if ($request->input('status') == TruckQueryOrder::STATE_ANSWERED) {
                $query->where(function ($subq) {
                    return $subq->where('status', TruckQueryOrder::STATE_ANSWERED)
                        ->orWhere('status', TruckQueryOrder::STATE_AUTO_RESPONSED);
                });
            } else {
                $query->where('status', $request->input('status'));
            }
        }
        if ($request->input('querySN')) {
            // 查询单号
            $query->where('querySN', 'like', '%'.$request->input('querySN').'%');
        }

        if ($request->input('liveOrDrop')) {
            $query->where('liveOrDrop', $request->input('liveOrDrop'));
        }

        if ($request->input('valid')) {
            // 查询单有效期
            $query->where('validBefore', '>', Carbon::now());
        }

        if ($request->input('predictedDeliveryStart')) {
            // 预计送达开始时间
            $query->where('predictedDeliveryStart', '>=', $request->input('predictedDeliveryStart'));
        }

        if ($request->input('predictedDeliveryEnd')) {
            // 预计送达结束时间
            $query->where('predictedDeliveryEnd', '<=', $request->input('predictedDeliveryEnd'));
        }

        return $query;
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        $query = TruckQueryOrder::where('userId', $this->userId);
        $res = $this->buildQuery($query, $request)->paginate(request('perPage', 20));
        $res->append('charge_items');
        return $this->response($res);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create(Request $request)
    {
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $validatedData = $request->validate(TruckQueryOrder::$rules);
        $order = new TruckQueryOrder($validatedData);
        $order->userId = $this->userId;
        $order->fillDefault()->checkDate()->save();
        return $this->response(['orderId'=>$order->id,'querySN'=>$order->querySN]);
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        return $this->response($this->getOrder($id));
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
    public function update($id, Request $request)
    {
        $order = $this->getOrder($id);
        if ($order->currentState() != TruckQueryOrder::STATE_DRAFT) {
            throw new LogicException("Can't update order in state ".$order->currentState());
        }
        foreach ($order->getFillable() as $key) {
            if ($request->input($key)) {
                if ($key == 'predictedDeliveryStart' || $key == 'predictedDeliveryEnd') {
                    $order->$key = Carbon::parse($request->input($key));
                } else {
                    $order->$key = $request->input($key);
                }
            }
        }

        $vali = validator($order->toArray(), TruckQueryOrder::$rules);
        if ($vali->fails()) {
            throw new LogicException($vali->errors()->first());
        }
        if ($request->input('event')) {
            $order->runEvent($request->input('event'));
        }
        $order->checkdate()->save();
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

    public function search(Request $request)
    {
        $query = TruckQueryOrder::where('userId', $this->userId);
        $res = $this->buildQuery($query, $request)->first();
        return $this->response($res);
    }

    public function getOrder($id)
    {
        $order = TruckQueryOrder::find($id);
        if (empty($order)) {
            throw new LogicException("Order not found");
        }
        if ($order->userId != $this->userId) {
            throw new LogicException("You don't have permission to access this order");
        }

        $order->append('charge_items');
        return $order;
    }
}
