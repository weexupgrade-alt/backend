<?php

namespace App\Http\Controllers\Traits;

use App\Exceptions\LogicException;
use App\Helper;
use App\Models\TruckInboundOrder;
use App\Models\TruckOutboundOrder;
use App\OrderAddress;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

trait TruckOutboundOrderTrait
{
    protected $isUser = false;
    protected $userId = null;
    protected function getOrder($id)
    {
        $order = TruckOutboundOrder::find($id);
        if (empty($order)) {
            throw new LogicException(Helper::trans('truck-outbound-order.get-order.not-found'));
        }
        if ($this->isUser && $order->user_id != $this->userId) {
            throw new LogicException(Helper::trans('truck-outbound-order.get-order.access-denied'));
        }
        return $order;
    }
    protected function buildQuery($query, Request $request)
    {
        $valid = $request->validate(
            [
            'user_id' => 'numeric|gte:80000',
            'state' => 'string|in:draft,waiting_for_sort,sorted,request_pause,paused,waiting_for_ship,waiting_confirm_custom_pick,rejected_custom_pick,confirmed_custom_pick,finished,uncharged',
            'container_number' => 'alpha_num|max:11',
            'outbound_type' => 'string|in:express,truck,other,hold',
            'outbound_dest' => 'string|in:amazon,zipto,private',
            'shipping_mark' => 'alpha_num|max:30',
            'warehouse_id' => 'numeric|gt:0',
            'orderDir' => 'string|in:asc,desc',
            'orderBy' => 'string|in:state,created_at',
            ]
        );
        // 关联的 CLIENT_ID
        if (isset($this->userId) || isset($valid['user_id'])) {
            $userId =  isset($this->userId) ? $this->userId : $valid['user_id'] ;
            $query->where('user_id', $userId);
        }
        // 状态
        if (isset($valid['state'])) {
            $query->where('state', $valid['state']);
        }
        // 柜号
        if (isset($valid['container_number'])) {
            $query->where('container_number', $valid['container_number']);
        }
        // 配送类型
        if (isset($valid['outbound_type'])) {
            $query->where('outbound_type', $valid['outbound_type']);
        }
        // 配送地址
        if (isset($valid['outbound_dest'])) {
            $query->where('outbound_dest', $valid['outbound_dest']);
        }
        // 外箱唛
        if (isset($valid['shipping_mark'])) {
            $query->where('shipping_mark', $valid['shipping_mark']);
        }
        // 按仓库筛选
        if (isset($valid['warehouse_id'])) {
            $query->where('warehouse_id', $valid['warehouse_id']);
        }
        if (isset($valid['orderBy'])) {
            $query->orderBy($valid['orderBy'], $valid['orderDir'] ?? 'desc');
        } else {
            $query->orderBy('created_at', 'desc');
        }
        return $query;
    }
    protected function createOrder(Request $request)
    {
        if (!$this->userId) {
            throw new LogicException(Helper::trans('truck-outbound-order.create-order.user-not-found'));
        }
        $inboundId = $request->input('inbound_id');
        if (!is_numeric($inboundId)) {
            throw new LogicException(Helper::trans('truck-outbound-order.create-order.invalid-inbound-id'));
        }
        $order = TruckInboundOrder::find($inboundId);
        if (!$order) {
            throw new LogicException(Helper::trans('truck-outbound-order.create-order.inbound-order-not-found'));
        }
        $data = $request->all();
        $data['user_id'] = $this->userId;
        $data['inbound_id'] = $order->id;
        $data['container_number'] = $order->container_number;
        $data['warehouse_id'] = $order->warehouse_id;

        $vali = validator($data, TruckOutboundOrder::$rules);
        if ($vali->fails()) {
            throw new LogicException(Helper::trans('truck-outbound-order.create-order.validation-error', [
                'message' => $vali->errors()->first()
            ]));
        }
        $order = null;
        DB::transaction(
            function () use ($data, &$order) {
                $order = TruckOutboundOrder::create($data);
                if ($order->requireAddress()) {
                    $order->storeAddress($data);
                }
            }
        );
        return $order;
    }
    protected function editOrder(TruckOutboundOrder $order, Request $request)
    {
        if ($order->currentState() == TruckOutboundOrder::STATE_FINISHED) {
            throw new LogicException(Helper::trans('truck-outbound-order.edit-order.cannot-edit'));
        }
        foreach ($order->getFillable() as $key) {
            if ($request->has($key)) { // 传过来的值可能是 false
                $tmp = $request->input($key);
                if (!is_null($tmp)) {
                    if (ends_with($key, '_time')) {
                        $tmp = Carbon::parse($request->input($key))->timezone(config('app.timezone'));
                    }
                    if ($key == 'pallet_time' && Carbon::now()->isAfter($tmp)) {
                        throw new LogicException(Helper::trans('truck-outbound-order.edit-order.pallet-time-later'));
                    }
                    $order->setAttribute($key, $tmp);
                }
            }
        }
        if ($this->isUser) { // CLIENT
            if ($order->isDirty()) {
                $allowState = [
                    TruckOutboundOrder::STATE_DRAFT,
                    TruckOutboundOrder::STATE_WAITING_FOR_SHIP,
                    TruckOutboundOrder::STATE_REJECTED_CUSTOM_PICK,
                    TruckOutboundOrder::STATE_PAUSED,
                ];
                if (!in_array($order->currentState(), $allowState)) {
                    throw new LogicException(Helper::trans('truck-outbound-order.edit-order.cannot-edit-operation'));
                }
                $changes = [];
                if ($order->isState(TruckOutboundOrder::STATE_PAUSED)) {
                    $allowParam = ['outbound_type','country','state','city','street1','street2','postal_code','phone','email'];
                    $changes = array_diff(array_keys($order->getDirty()), $allowParam);
                }
                if (
                    $order->isState(TruckOutboundOrder::STATE_WAITING_FOR_SHIP)
                    || $order->isState(TruckOutboundOrder::STATE_REJECTED_CUSTOM_PICK)
                ) {
                    $changes = array_diff(array_keys($order->getDirty()), ['custom_pick_time','custom_contact','custom_mobile']);
                }
                if (count($changes) > 0) {
                    throw new LogicException(Helper::trans('truck-outbound-order.edit-order.cannot-edit-other-fields'));
                }
            }
        } else { // HOST
            if ($order->isDirty('outbound_type')) {
                if ($order->outbound_type == TruckOutboundOrder::TYPE_HOLD) {
                    throw new LogicException(Helper::trans('truck-outbound-order.edit-order.hold-requires-client'));
                }
                $order->checkOutboundTypeChange();
            }
            if ($order->isDirty('is_custom')) {
                $order->checkIsCustomChange();
            }
            if ($request->has('shipping_fee')) {
                $shippingFee = round($request->input('shipping_fee'), 2);
                if ($shippingFee <= 0 || $shippingFee > 100000) {
                    throw new LogicException(Helper::trans('truck-outbound-order.edit-order.invalid-shipping-fee'));
                }
                $order->shipping_fee = $shippingFee;
            }
        }
        $vali = validator($order->toArray(), TruckOutboundOrder::$rules);
        if ($vali->fails()) {
            throw new LogicException(Helper::trans('truck-outbound-order.edit-order.validation-error', [
                'message' => $vali->errors()->first()
            ]));
        }
        $order->checkChargeTable()->save();
        if ($order->address) {  /** @phpstan-ignore-line */
            $addressData = $request->only('country', 'state', 'city', 'street1', 'street2', 'postal_code', 'phone', 'email');
            $vali = validator(
                $addressData,
                [
                'country' => 'string|max:2',
                'state' => 'string|max:2',
                'city' => 'string|max:30',
                'street1' => 'string|max:255',
                'street2' => 'nullable|string|max:255',
                'postal_code' => 'alpha_num|between:5,10',
                'phone' => 'nullable|regex:/.*/|max:15',
                'email' => 'nullable|email',
                ]
            );
            if ($vali->fails()) {
                throw new LogicException(Helper::trans('truck-outbound-order.edit-order.validation-error', [
                    'message' => $vali->errors()->first()
                ]));
            }
            $address = OrderAddress::where('orderable_id', $order->id)->where('orderable_type', TruckOutboundOrder::class)->first();
            $address->update($addressData);
        } elseif ($request->has('street1')) {
            $addressData = $request->only('country', 'state', 'city', 'street1', 'street2', 'postal_code', 'phone', 'email');
            $order->storeAddress($addressData);
        }
        if ($request->has('event')) {
            $event = $request->validate(
                [
                'event' => 'string|in:submit,sort,request_pause,confirm_pause,continue,ready,finish,request_custom_pick,reject_custom_pick,confirm_custom_pick'
                ]
            )['event'];
            $forbidden = ['sort','confirm_pause','ready','finish','reject_custom_pick','confirm_custom_pick'];
            if ($this->isUser && in_array($event, $forbidden)) {
                throw new LogicException(Helper::trans('truck-outbound-order.edit-order.cannot-trigger-event'));
            }
            if ($event == 'sort') {
                $order->sortEventOnType();
            } else {
                $order->runEvent($event);
            }
        }
    }
    protected function deleteOrder(TruckOutboundOrder $order)
    {
        if ($this->isUser && $order->currentState() != TruckOutboundOrder::STATE_DRAFT) {
            throw new LogicException(Helper::trans('truck-outbound-order.delete-order.cannot-delete'));
        }
        if (
            $order->currentState() == TruckOutboundOrder::STATE_UNCHARGED
            || $order->currentState() == TruckOutboundOrder::STATE_FINISHED
        ) {
            throw new LogicException(Helper::trans('truck-outbound-order.delete-order.cannot-delete'));
        }
        DB::transaction(
            function () use ($order) {
                if ($order->address) {  /** @phpstan-ignore-line */
                    // TruckOutboundOrder address 属性中限制了不返回 id (前端需求)，故不能以传统方式删除
                    OrderAddress::where('orderable_id', $order->id)->where('orderable_type', TruckOutboundOrder::class)->delete();
                }
                $order->delete();
            }
        );
    }
}
