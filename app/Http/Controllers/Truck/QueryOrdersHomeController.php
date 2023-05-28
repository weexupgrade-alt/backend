<?php

namespace App\Http\Controllers\Truck;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\TruckQueryOrder;
use App\Exceptions\LogicException;
use App\Http\Controllers\Traits\TruckQueryOrderTrait;

class QueryOrdersHomeController extends Controller
{
    use TruckQueryOrderTrait;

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
        return $this->response(['orderId' => $order->id,'querySN' => $order->querySN]);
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
    public function update($id, Request $request)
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

    public function search(Request $request)
    {
        $query = TruckQueryOrder::where('userId', $this->userId);
        $res = $this->buildQuery($query, $request)->first();
        return $this->response($res);
    }
}
