<?php

namespace App\Http\Controllers\Traits;

use App\Models\TruckDeliveryOrder;
use App\Models\TruckQueryOrder;
use App\Exceptions\LogicException;
use Carbon\Carbon;
use Illuminate\Http\Request;

trait TruckDeliveryOrderTrait
{
    protected $userId;
    protected $is_user = false;
    protected function buildQuery($query, Request $request)
    {
        $request->validate([
            'state' => 'string|in:draft,submitted,appointed,loaded,delivered,unloaded,returned,finished,uncharged',
            'userId' => 'numeric|gte:80000',
            'user_id' => 'numeric|gte:80000',
            'deliverySN' => 'alpha_num|max:16',
            'delivery_sn' => 'alpha_num|max:16',
            'containerNumber' => 'string|max:31',
            'container_number' => 'string|max:31',
            'arrivedAtRange' => 'string|max:23',
            'arrived_at_range' => 'string|max:23',
        ]);
        // 送货单状态
        $state = $request->input('state');
        if ($state) {
            $query->where('state', $state);
        }
        // 关联的 CLIENT_ID
        $user_id = $request->input('userId') ?? $request->input('user_id');
        if ($user_id) {
            $query->where('userId', $user_id);
        }
        // 送货单号
        $delivery_sn = $request->input('deliverySN') ?? $request->input('delivery_sn');
        if ($delivery_sn) {
            $query->where('deliverySN', 'like', '%'.$delivery_sn.'%');
        }
        // 柜号
        $container_number = $request->input('containerNumber') ?? $request->input('container_number');
        if ($container_number) {
            $query->where('containerNumber', 'like', '%'.$container_number.'%');
        }
        // 到港时间
        $arrived_at_range = $request->input('arrivedAtRange') ?? $request->input('arrived_at_range');
        if ($arrived_at_range) {
            list($startDate, $endDate) = explode(' - ', $arrived_at_range);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();
            $query->whereBetween('arrivedAt', [$from, $to]);
        }
        $query->with('queryOrder:id,querySN');

        return $query->orderBy('created_at', 'desc')->orderBy('state');
    }
    protected function getOrder($id)
    {
        $order = TruckDeliveryOrder::find($id);
        if (empty($order)) {
            throw new LogicException("Order not found");
        }
        if ($this->is_user && $order->userId != $this->userId) {
            throw new LogicException("You don't have permission to access this order");
        }
        return $order;
    }
    protected function editOrder(TruckDeliveryOrder $order, Request $request)
    {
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
                $order->editable($key)->updateAndSaveHistory($key, $tmp);
            }
        }
        if ($request->input('dourl')) {
            $order->saveDourl($request->input('dourl'));
        }
        $vali = validator($order->toArray(), TruckDeliveryOrder::$rules);
        if ($vali->fails()) {
            throw new LogicException($vali->errors()->first());
        }
        if ($request->input('extra_files') === []) {
            // extra_files 不能提交空数组
            throw new LogicException('Overweight extra files must be specified');
        }
        if ($order->isOverWeight() && empty($order->extra_files)) {
            throw new LogicException('Overweight extra files required');
        }
        if (!$order->isOverWeight()) {
            // 送货单不超重清空extra_files
            $order->extra_files = null;
        }
        if ($request->input('event')) {
            $order->runEvent($request->input('event'));
        }
        $order->checkDetails()->save();
    }
    protected function createOrder($validatedData)
    {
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
        if (isset($validatedData['dourl'])) {
            $order->saveDourl($validatedData['dourl']);
        }
        $tmp_charge = $query->charge_items;
        // 送货单必收的费用
        $must_charge = ['TRUCK_CHASSIS','TRUCK_PORT_CONGESTION'];
        foreach ($tmp_charge as &$chargeItem) {
            if (in_array($chargeItem['name'], $must_charge)) {
                $chargeItem['amount'] = 1;
                $chargeItem['final'] = round($chargeItem['price']*$chargeItem['amount'], 2);
            }
        }
        $order->chargeTable = $tmp_charge;
        $order->userId = $query->userId;
        $order->deliverySN = TruckDeliveryOrder::generateSN($query->userId);
        $order->checkDetails()->save();
        $query->checkUse();
        return $order;
    }
}
