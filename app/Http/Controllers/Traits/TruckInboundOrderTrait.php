<?php

namespace App\Http\Controllers\Traits;

use App\Exceptions\LogicException;
use App\Helper;
use App\Models\TruckInboundOrder;
use App\Models\TruckOutboundOrder;
use App\OrderAddress;
use App\Services\Business\AsyncTask\ExcelReader\Service\TruckInboundOrderReader;
use App\Warehouse;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

trait TruckInboundOrderTrait
{
    protected $isUser = false;
    protected $userId = null;
    protected function getOrder($id)
    {
        $order = TruckInboundOrder::find($id);
        if (empty($order)) {
            throw new LogicException(Helper::trans('truck-inbound-order-trait.get-order.not-found'));
        }
        if ($this->isUser && $order->user_id != $this->userId) {
            throw new LogicException(Helper::trans('truck-inbound-order-trait.get-order.access-denied'));
        }
        return $order;
    }
    protected function buildQuery($query, Request $request)
    {
        $valid = $request->validate([
            'user_id' => 'numeric|gte:80000',
            'state' => 'string|in:draft,submitted,processing,finished,uncharged',
            'inbound_type' => 'string|in:express,partly,full',
            'inboundType' => 'string|in:express,partly,full',
            'inbound_sn' => 'alpha_num|max:18',
            'inboundSn' => 'alpha_num|max:18',
            'container_number' => 'alpha_num|max:11',
            'containerNumber' => 'alpha_num|max:11',
            'warehouse_id' => 'numeric|gt:0',
            'warehouseId' => 'numeric|gt:0',
            'shipping_mark' => 'alpha_num|max:30',
            'shippingMark' => 'alpha_num|max:30',
            'orderDir' => 'string|in:asc,desc',
            'orderBy' => 'string|in:state,created_at',
        ]);
        // 关联的 CLIENT_ID
        if (isset($this->userId) || isset($valid['user_id'])) {
            $userId =  isset($this->userId) ? $this->userId : $valid['user_id'] ;
            $query->where('user_id', $userId);
        }
        // 状态
        if (isset($valid['state'])) {
            $query->where('state', $valid['state']);
        }
        // 来货方式
        if (isset($valid['inbound_type']) || isset($valid['inboundType'])) {
            $query->where('inbound_type', $valid['inbound_type'] ?? $valid['inboundType']);
        }
        // 库内操作单号
        if (isset($valid['inbound_sn']) || isset($valid['inboundSn'])) {
            $query->where('inbound_sn', $valid['inbound_sn'] ?? $valid['inboundSn']);
        }
        // 柜号
        if (isset($valid['container_number']) || isset($valid['containerNumber'])) {
            $query->where('container_number', $valid['container_number'] ?? $valid['containerNumber']);
        }
        // 仓库ID
        if (isset($valid['warehouse_id']) || isset($valid['warehouseId'])) {
            $query->where('warehouse_id', $valid['warehouse_id'] ?? $valid['warehouseId']);
        }
        // 外箱唛
        if (isset($valid['shipping_mark']) || isset($valid['shippingMark'])) {
            $query->whereHas('outboundOrders', function ($sub) use ($valid) {
                $sub->where('shipping_mark', $valid['shipping_mark'] ?? $valid['shippingMark']);
            });
        }
        if (isset($valid['orderBy'])) {
            $query->orderBy($valid['orderBy'], $valid['orderDir'] ?? 'desc');
        } else {
            $query->orderBy('created_at', 'desc');
        }
        $query->with('outboundOrders');
        return $query;
    }
    protected function createOrder(Request $request)
    {
        if (!$this->userId) {
            throw new LogicException(Helper::trans('truck-inbound-order-trait.create-order.user-not-found'));
        }
        $validatedData = array_except($request->validate(TruckInboundOrder::$rules), ['plan_shipping_time','actual_shipping_time']);
        $validatedData['user_id'] = $this->userId;
        $outboundOrders = $validatedData['outbound_orders'] ?? ($validatedData['outboundOrders'] ?? []);
        if (count($outboundOrders) < 1) {
            throw new LogicException(Helper::trans('truck-inbound-order-trait.create-order.at-least-one-item'));
        }
        $order = null;
        DB::transaction(function () use ($validatedData, $outboundOrders, &$order) {
            $order = TruckInboundOrder::create($validatedData);
            foreach ($outboundOrders as $outboundOrder) {
                $outboundOrder['inbound_id'] = $order->id;
                $outboundOrder['user_id'] = $order->user_id;
                $outboundOrder['container_number'] = $order->container_number;
                $outboundOrder['warehouse_id'] = $order->warehouse_id;
                $vali = validator($outboundOrder, TruckOutboundOrder::$rules);
                if ($vali->fails()) {
                    throw new LogicException(Helper::trans('exceptions.common.message', ['message' => $vali->errors()->first()]));
                }
                $created = TruckOutboundOrder::create($outboundOrder);
                if ($created->requireAddress() || isset($outboundOrder['street1'])) {
                    $created->storeAddress($outboundOrder);
                }
            }
        });
        return $order;
    }
    protected function editOrder(TruckInboundOrder $order, Request $request)
    {
        foreach ($order->getFillable() as $key) {
            if ($this->isUser && in_array($key, ['plan_shipping_time', 'actual_shipping_time'])) {
                continue;
            }
            if ($request->has($key)) {
                $tmp = $request->input($key);
                if (!is_null($tmp)) {
                    if (ends_with($key, '_time')) {
                        $tmp = Carbon::parse($request->input($key))->timezone(config('app.timezone'));
                    }
                    $order->setAttribute($key, $tmp);
                }
            }
        }
        if ($request->has('tracking_number')) {
            $order->container_number = $request->input('tracking_number');
        }

        $vali = validator($order->toArray(), TruckInboundOrder::$rules);
        if ($vali->fails()) {
            throw new LogicException(Helper::trans('exceptions.common.message', ['message' => $vali->errors()->first()]));
        }
        if ($order->isDirty()) {
            if (
                $order->currentState() == TruckInboundOrder::STATE_FINISHED ||
                $order->currentState() == TruckInboundOrder::STATE_UNCHARGED
            ) {
                throw new LogicException(Helper::trans('truck-inbound-order-trait.edit-order.cannot-edit'));
            }
            if (
                ($order->isDirty('container_number') || $order->isDirty('warehouse_id')) &&
                $order->currentState() !== TruckInboundOrder::STATE_DRAFT
            ) {
                throw new LogicException(Helper::trans('truck-inbound-order-trait.edit-order.cannot-edit-submitted'));
            }
            DB::transaction(function () use ($order) {
                if ($order->isDirty('container_number')) {
                    if (
                        $order->inbound_type === TruckInboundOrder::TYPE_FULL &&
                        !preg_match("/^[a-zA-Z]{4}\d{7}$/", $order->container_number)
                    ) {
                        throw new LogicException(Helper::trans('truck-inbound-order-trait.edit-order.invalid-container-number'));
                    }
                    if (
                        !empty($order->container_number) &&
                        TruckInboundOrder::where('container_number', $order->container_number)->count() > 0
                    ) {
                        throw new LogicException(Helper::trans('truck-inbound-order-trait.edit-order.duplicate-container-number'));
                    }

                    TruckOutboundOrder::where('inbound_id', $order->id)
                        ->each(function ($item) use ($order) {
                            $item->container_number = $order->container_number;
                            $item->save();
                        });
                }
                if ($order->isDirty('warehouse_id')) {
                    $warehouse = Warehouse::find($order->warehouse_id);
                    if (!$warehouse || $warehouse->has_truck_service === false) {
                        throw new LogicException(Helper::trans('truck-inbound-order-trait.edit-order.warehouse-not-found'));
                    }
                    TruckOutboundOrder::where('inbound_id')
                        ->each(function ($item) use ($warehouse) {
                            $item->warehouse_id = $warehouse->id;
                            $item->save();
                        });
                }
                $order->save();
            });
        }
        if ($request->has('event')) {
            $event = $request->validate(['event' => 'string|in:submit,finish'])['event'];
            $order->runEvent($event);
        }
    }
    protected function deleteOrder(TruckInboundOrder $order)
    {
        if ($this->isUser && $order->currentState() != TruckInboundOrder::STATE_DRAFT) {
            throw new LogicException(Helper::trans('truck-inbound-order-trait.delete-order.cannot-delete'));
        }
        if (
            $order->currentState() == TruckInboundOrder::STATE_UNCHARGED ||
            $order->currentState() == TruckInboundOrder::STATE_FINISHED
        ) {
            throw new LogicException(Helper::trans('truck-inbound-order-trait.delete-order.cannot-delete-completed'));
        }
        DB::transaction(function () use ($order) {
            foreach ($order->outboundOrders as $outbound) {  /** @phpstan-ignore-line */
                if ($outbound->address) {
                    // TruckOutboundOrder address 属性中限制了不返回 id (前端需求)，故不能以传统方式删除
                    OrderAddress::where('orderable_id', $outbound->id)->where('orderable_type', TruckOutboundOrder::class)->delete();
                }
                $outbound->delete();
            }
            $order->delete();
        });
    }

    protected function importFromExcel(Request $request)
    {
        if (!$this->userId) {
            throw new LogicException(Helper::trans('truck-inbound-order-trait.import-order.user-not-found'));
        }
        $count = 0;
        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $data = new TruckInboundOrderReader();
            Excel::import($data, $file);
            DB::transaction(function () use ($data, &$count) {
                $warehouse = Warehouse::where('code', $data->getZiptoWarehouse())->where('has_truck_service', true)->first();
                if (!$warehouse) {
                    throw new LogicException(Helper::trans('truck-inbound-order-trait.import-order.warehouse-not-found'));
                }
                $order = TruckInboundOrder::create([
                    'inbound_type' => 'full',
                    'container_number' => $data->getContainerNumber(),
                    'warehouse_id' => $warehouse->id,
                    'user_id' => $this->userId,
                ]);
                if (count($data->getSheetData()) < 1) {
                    throw new LogicException(Helper::trans('truck-inbound-order-trait.import-order.at-least-one-item'));
                }
                foreach ($data->getSheetData() as $outboundOrder) {
                    $count++;
                    $outboundOrder['inbound_id'] = $order->id;
                    $outboundOrder['user_id'] = $order->user_id;
                    $outboundOrder['container_number'] = $order->container_number;
                    $outboundOrder['warehouse_id'] = $order->warehouse_id;
                    $created = TruckOutboundOrder::create($outboundOrder);
                    if (empty($outboundOrder['zipto_ref'])) {
                        $created->storeAddress($outboundOrder);
                    }
                }
            });
        }
        return $count;
    }
}
