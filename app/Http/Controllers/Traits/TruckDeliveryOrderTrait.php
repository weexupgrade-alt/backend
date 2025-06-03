<?php

namespace App\Http\Controllers\Traits;

use App\Exceptions\LogicException;
use App\Helper;
use App\Models\TruckDeliveryOrder;
use App\Models\TruckQueryOrder;
use Carbon\Carbon;
use Illuminate\Http\Request;

trait TruckDeliveryOrderTrait
{
    protected $userId;
    protected $isUser = false;
    protected function buildQuery($query, Request $request)
    {
        $request->validate([
            'state' => 'string|in:draft,submitted,appointed,loaded,delivered,unloaded,returned,finished,uncharged',
            'userId' => 'numeric|gte:80000',
            'user_id' => 'numeric|gte:80000',
            'deliverySN' => 'alpha_num|max:18',
            'delivery_sn' => 'alpha_num|max:18',
            'containerNumber' => 'alpha_num|max:11',
            'container_number' => 'alpha_num|max:11',
            'arrivedAtRange' => 'string|max:23',
            'arrived_at_range' => 'string|max:23',
            'orderBy' => 'string|in:state,created_at,arrivedAt,shipUnloadAt,freeChargeUntil',
            'orderDir' => 'string|in:asc,desc'
        ]);
        // 送货单状态
        $state = $request->input('state');
        if ($state) {
            $query->where('state', $state);
        }
        // 关联的 CLIENT_ID
        $userId = $request->input('userId') ?? $request->input('user_id');
        if ($userId) {
            $query->where('userId', $userId);
        }
        // 送货单号
        $deliverySN = $request->input('deliverySN') ?? $request->input('delivery_sn');
        if ($deliverySN) {
            $query->where('deliverySN', $deliverySN);
        }
        // 柜号
        $containerNumber = $request->input('containerNumber') ?? $request->input('container_number');
        if ($containerNumber) {
            $query->where('containerNumber', $containerNumber);
        }
        // 到港时间
        $arrivedAtRange = $request->input('arrivedAtRange') ?? $request->input('arrived_at_range');
        if ($arrivedAtRange) {
            list($startDate, $endDate) = explode(' - ', $arrivedAtRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();
            $query->whereBetween('arrivedAt', [$from, $to]);
        }
        $query->with('queryOrder:id,querySN');

        if ($request->has('orderBy')) {
            $query->orderBy($request->input('orderBy'), $request->input('orderDir', 'desc'));
        } else {
            $query->orderBy('created_at', 'desc');
        }

        return $query;
    }
    protected function getOrder($id)
    {
        $order = TruckDeliveryOrder::find($id);
        if (empty($order)) {
            throw new LogicException(Helper::trans("truck-delivery-order.get-order.not-found"));
        }
        if ($this->isUser && $order->userId != $this->userId) {
            throw new LogicException(Helper::trans("truck-delivery-order.get-order.no-permission"));
        }
        return $order;
    }
    protected function editOrder(TruckDeliveryOrder $order, Request $request)
    {
        foreach ($order->getFillable() as $key) {
            if ($request->has($key)) {
                $tmp = $request->input($key);
                if (!is_null($tmp)) {
                    if ($key == 'freeChargeUntil' || ends_with($key, '_at') || ends_with($key, 'At')) {
                        $tmp = Carbon::parse($request->input($key))->timezone(config('app.timezone'));
                    }
                    if ($key == 'email') {
                        $emailVali = validator(['emails' => explode(',', $request->input('email'))], ['emails.*' => 'required|email']);
                        if ($emailVali->fails()) {
                            throw new LogicException(Helper::trans('truck-delivery-order.edit-order.invalid-email'));
                        }
                    }
                }
                $order->editable($key)->updateAndSaveHistory($key, $tmp);
            }
        }
        if ($request->input('dourl')) {
            $order->saveDourl($request->input('dourl'));
        }
        $order->checkDetails();
        $vali = validator($order->toArray(), TruckDeliveryOrder::$rules);
        if ($vali->fails()) {
            throw new LogicException(Helper::trans('exceptions.common.message', ['message' => $vali->errors()->first()]));
        }
        if ($request->input('extra_files') === []) {
            // extra_files 不能提交空数组
            throw new LogicException(Helper::trans('truck-delivery-order.edit-order.empty-overweight-file'));
        }
        if ($order->requireOverweightFile()) {
            throw new LogicException(Helper::trans('truck-delivery-order.edit-order.require-overweight-file'));
        }
        if ($request->has('event')) {
            $event = $request->input('event');
            if (!in_array($event, ['submit','appoint','load','deliver','unload','return','finish'])) {
                throw new LogicException(Helper::trans('truck-delivery-order.edit-order.invalid-event'));
            }
            $order->runEvent($event);
        }
        $order->save();
    }
    protected function createOrder($validatedData)
    {
        $query = TruckQueryOrder::find($validatedData['queryId']);
        if (empty($query)) {
            throw new LogicException(Helper::trans("truck-delivery-order.create-order.query-not-found"));
        }
        $query->valid();
        $emailVali = validator(['emails' => explode(',', $validatedData['email'])], ['emails.*' => 'required|email']);
        if ($emailVali->fails()) {
            throw new LogicException(Helper::trans('truck-delivery-order.create-order.invalid-email'));
        }
        $order = new TruckDeliveryOrder($validatedData);
        if (isset($validatedData['arrivedAt'])) {
            $order->arrivedAt = Carbon::parse($validatedData['arrivedAt']);
        }
        if (isset($validatedData['shipUnloadAt'])) {
            $order->shipUnloadAt = Carbon::parse($validatedData['shipUnloadAt']);
        }
        $order->chargeTable = $query->charge_items;
        $order->userId = $query->userId;
        $order->deliverySN = TruckDeliveryOrder::generateSN($query->userId);
        $order->checkDetails()->save();
        $query->checkUse();
        return $order;
    }
}
