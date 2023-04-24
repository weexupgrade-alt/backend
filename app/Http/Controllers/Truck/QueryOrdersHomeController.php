<?php

namespace App\Http\Controllers\Truck;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\TruckQueryOrder;
use App\Exceptions\LogicException;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Traits\TruckQueryOrderTrait;

class QueryOrdersHomeController extends Controller
{
    use TruckQueryOrderTrait;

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
        $query = TruckQueryOrder::where('userId', $this->userId);
        $res = $this->buildQuery($query, $request)->paginate(request('perPage', 20));
        $res->append('charge_items');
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
        $validatedData = $request->validate(TruckQueryOrder::$rules);
        $order = new TruckQueryOrder($validatedData);
        $order->userId = $this->userId;
        $order->fillDefault()->checkDate()->save();
        return $this->response(['orderId' => $order->id,'querySN' => $order->querySN]);
    }

    public function batchStore(Request $request)
    {
        $count = $this->importFromExcel($request);
        return $this->response([], "成功导入{$count}条记录");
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
        return $this->response($order);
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
        $order = $this->getOrder($id);
        if ($order->currentState() != TruckQueryOrder::STATE_DRAFT) {
            throw new LogicException("该询价单不能作废");
        }
        $order->delete();
        return $this->response();
    }

    public function batchDelete(Request $request)
    {
        $ids = array_get($request->validate(['ids.*' => 'numeric']), 'ids');
        $count = 0;
        if ($ids) {
            TruckQueryOrder::whereIn('id', $ids)->chunkById(100, function ($orders) use (&$count) {
                foreach ($orders as $queryOrder) {
                    if ($queryOrder->currentState() != TruckQueryOrder::STATE_DRAFT) {
                        continue;
                    }
                    $queryOrder->delete();
                    $count++;
                }
            });
        }
        return $this->response([], "成功作废{$count}条记录");
    }
}
