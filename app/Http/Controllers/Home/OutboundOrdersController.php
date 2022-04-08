<?php

namespace App\Http\Controllers\Home;

use App\Commodity;
use App\DirectOrder;
use App\Exceptions\LogicException;
use App\Http\Controllers\Traits\PrintAction;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\Services\ExcelReader\DirectOrderReader;
use App\Services\ExcelReader\MutipleSheetReader;
use App\Services\ExcelReader\OutboundOrderReader;
use App\Services\ExcelWriter\OutboundOrderWriter;
use App\ShippingChannel;
use Auth;
use Carbon\Carbon;
use DB;
use Excel;
use Illuminate\Http\Request;

class OutboundOrdersController extends BaseController
{
    use PrintAction;

    protected $baseQuery;

    public function __construct()
    {
        parent::__construct();
        $this->middleware(function ($request, $next) {
            $this->baseQuery = OutboundOrder::query()->where('user_id', $this->user->id);

            return $next($request);
        });

        view()->share('routeNameSpace', 'home.outbound-orders');
    }

    protected function getResourceQuery()
    {
        return $this->baseQuery;
    }

    public function edit($id)
    {
        $order = $this->baseQuery->with(['items', 'shipTo'])->find($id);

        return $this->response($order);
    }

    public function show($id)
    {
        $json = request()->input('json');

        $order = $this->baseQuery->withTrashed()->with('items.commodity')->find($id);

        if ($json) {
            return $this->response($order);
        }

        $html = view('home.outbound-orders.show', compact('order'))->render();

        return response($html);
    }

    public function batchRevert()
    {
        $ids = request()->input('ids');
        $orders = $this->baseQuery->whereIn('id', $ids)->get();

        $res = [
            'success' => 0,
            'fail' => 0,
        ];

        foreach ($orders as $order) {
            if ($order->isState(OutboundOrder::STATE_WAITING_FOR_SORT)) {
                $order->runEvent('cancel_confirm');
                $res['success']++;
            } else {
                $res['fail']++;
            }
        }

        return $this->response(['meta' => $res]);
    }

    public function batchConfirm()
    {
        $id = request()->input('id');
        $order = $this->findById($id);

        $res = [
            'success' => 0,
            'fail' => 0,
        ];

        try {
            $order->runEvent('confirm');
            $res['success']++;
        } catch (LogicException $e) {
            $res['fail']++;
        }

        return $this->response(['meta' => $res]);
    }

    public function batchDelete()
    {
        $ids = request()->input('ids');
        $orders = $this->baseQuery->withTrashed()->canDeleted()->whereIn('id', $ids)->get();

        foreach ($orders as $order) {
            $order->delete();
        }

        return $this->response();
    }

    public function index(Request $request)
    {
        $queryMultiOrderId = $request->input('queryMultiOrderId');
        $currentState = $request->input('currentState');
        $queryShopName = $request->input('queryShopName');
        $queryChannel = $request->input('queryChannel');
        $queryDateRange = $request->input('queryDateRange');
        $queryRefNo = $request->input('queryRefNo');
        $queryContactName = $request->input('queryContactName');
        $SKU = $request->input('SKU');
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());

        $exportExcel = $request->input('exportExcel', false);
        $isOutOfStock = $request->input('isOutOfStock', false);
        $ids = $request->input('ids', null);

        $ordersQuery = $this->baseQuery
            ->with(['items', 'shipTo'])
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc');

        if (!$exportExcel || ($exportExcel && !$ids)) {
            $ordersQuery->where('warehouse_id', $warehouseId);
        }

        if ($SKU) {
            $ordersQuery->whereHas('items.commodity', function ($query) use ($SKU) {
                $query->where('SKU', 'like', '%' . $SKU . '%')->orWhere('barCode', 'like', '%' . $SKU . '%');
            });
        }

        if ($queryShopName) {
            $ordersQuery->where('shop_name', 'like', '%' . $queryShopName . '%');
        }

        if ($queryChannel) {
            $ordersQuery->where('shipping_channel_key', $queryChannel);
        }

        if ($queryMultiOrderId) {
            $queryOrderIds = explode(',', $queryMultiOrderId);
            if (count($queryOrderIds) > 1) {
                $ordersQuery->where(function ($_query) use ($queryOrderIds) {
                    $_query->byMultiTrackings($queryOrderIds)->orWhereIn('erp_order_id', $queryOrderIds);
                });

            }else if (count($queryOrderIds) == 1) {
                $qOrderId = array_pop($queryOrderIds);
                $ordersQuery->where(function ($_query) use ($qOrderId) {
                    $_query->byTracking($qOrderId)->orWhere('erp_order_id', $qOrderId);
                });
            }
        }

        if ($queryRefNo) {
            $ordersQuery->byRefNo($queryRefNo);
        }

        if ($queryContactName) {
            $ordersQuery->whereHas('shipTo', function ($query) use ($queryContactName) {
                $query->where('contact_name', 'like', '%' . $queryContactName . '%');
            });
        }

        $startDate = null;
        $endDate = null;

        if ($queryDateRange) {
            [$startDate, $endDate] = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();

            $ordersQuery->whereBetween('created_at', [$from, $to]);
        }

        if ($currentState == 'confirmed') {
            $ordersQuery->confirmed();
        } else {
            if ($currentState == 'deleted') {
                $ordersQuery->withTrashed()->whereNotNull('deleted_at');
            } else {
                if ($currentState) {
                    $ordersQuery->where('state', $currentState);
                } else {
                    $ordersQuery->withTrashed();
                }
            }
        }

        if ($isOutOfStock) {
            $orderIds = OutboundOrder::select('outbound_orders.orderId', 'outbound_orders.id', 'outbound_orders.user_id', 'outbound_orders.shipping_channel_key')
                ->leftJoin('order_items', function ($join) {
                    $join->on('order_items.orderable_id', '=', 'outbound_orders.id')
                        ->where('orderable_type', '=', "App\OutboundOrder");
                })
                ->leftJoin('commodity_warehouses', function ($join) use ($warehouseId) {
                    $join->on('commodity_warehouses.commodity_id', '=', 'order_items.commodity_id')
                        ->where('commodity_warehouses.warehouse_id', $warehouseId);
                })
                ->leftJoin('warehouse_storage_rakes', function ($join) use ($warehouseId) {
                    $join->on('warehouse_storage_rakes.commodity_id', '=', 'order_items.commodity_id')
                        ->where('warehouse_storage_rakes.warehouse_id', $warehouseId);
                })
                ->leftJoin('warehouse_storage_stacks', function ($join) use ($warehouseId) {
                    $join->on('warehouse_storage_stacks.commodity_id', '=', 'order_items.commodity_id')
                        ->where('warehouse_storage_stacks.warehouse_id', $warehouseId);
                })
                ->where('outbound_orders.user_id', \Auth::user()->id)
                ->whereIn('outbound_orders.state', [
                    OutboundOrder::STATE_WAITING_FOR_SORT,
                ])
                ->where('order_items.count', '>', DB::raw('COALESCE(warehouse_storage_stacks.count, 0) + COALESCE(warehouse_storage_rakes.count, 0) - COALESCE(commodity_warehouses.sorting_count, 0)'))
                ->groupBy(['outbound_orders.id'])
                ->pluck('id');

            $ordersQuery->whereIn('id', $orderIds);
        }

        if ($exportExcel) {
            $startDate = Carbon::parse($startDate);
            $endDate = Carbon::parse($endDate);

            if ($startDate == null || $endDate == null || $endDate->diffInDays($startDate) > 30) {
                return $this->response([], '导出记录最多不能超过30天，请核对', 400);
            }

            if ($ids) {
                $ordersQuery->whereIn('id', explode(',', $ids));
            }

            return (new OutboundOrderWriter($ordersQuery->get(), Auth::user()->id . '订单列表.csv'))->download();
        }

        $orders = $ordersQuery->paginate(request('perPage', 20));

        if ($orders->isNotEmpty()) {
            $hiddenAttribute = [
                'fule_rate',
                'service_charge_rate',
                'price_table',
                'prices_table',
                'has_volume_weight',
                'label_image_url',
            ];
            $orders->makeHidden($hiddenAttribute);
        }

        return $this->response($orders);
    }

    public function create()
    {
        $originCommodidy = Commodity::with(['stack', 'rack'])
            ->where('user_id', Auth::user()->id)
            ->withoutDisabled()
            ->get();

        return $this->response($originCommodidy);
    }

    public function confirm(Request $request, $id)
    {
        $order = $this->findById($id);

        try {
            if (!$order) {
                throw new LogicException('找不到订单' . $id);
            }

            if (!$order->shipping_channel_key) {
                throw new LogicException(__('exceptions.invalid-shipping-channel', ['key' => '']));
            }

            $order->runEvent('confirm');

            return $this->response();
        } catch (LogicException $e) {
            return $this->response([], $e->getMessage(), 400);
        }
    }

    public function cancelConfirm(Request $request, $id)
    {
        $order = $this->baseQuery->find($id);

        try {
            if ($order->getShippingChannel()->isUSPS()) {
                throw new LogicException('物流渠道USPS无法撤为草稿，请核对');
            }
            $order->runEvent('cancel_confirm');

            return $this->response();
        } catch (LogicException $e) {
            return $this->response([], $e->getMessage(), 400);
        }
    }

    private function getShippingChannelMeta($shippingChannelKey, $orderData)
    {
        $shippingChannelMeta = null;

        if (!empty($shippingChannelKey)) {
            $shippingChannel = ShippingChannel::get($shippingChannelKey, true);

            if (!$shippingChannel) {
                throw new LogicException(__('exceptions.invalid-shipping-channel', ['key' => $shippingChannelKey]));
            }

            if ($shippingChannel->getSigconPrice()) {
                $shippingChannelMeta = ['service' => ShippingChannel::SERVICE_DELCON];

                if (isset($orderData['is_sigcon']) && $orderData['is_sigcon']) {
                    $shippingChannelMeta = ['service' => ShippingChannel::SERVICE_SIGCON];
                }
            }

            $shippingChannel->validateMeta($shippingChannelMeta);
        }

        return $shippingChannelMeta;
    }

    public function update(Request $request, $id)
    {
        $order = $this->baseQuery->find($id);

        if (!$order) {
            throw new LogicException('订单不存在，请核对');
        }

        if ($order->state != OutboundOrder::STATE_DRAFT) {
            throw new LogicException('订单非草稿状态，请核对');
        }

        $addressData = $request->json('consigneeAddress');
        $items = $request->json('items');
        $orderData = $request->only([
            'ref_no',
            'shop_name',
            'package_type',
            'shipping_channel_key',
            'is_sigcon', // 是否要求签收 dhl: service -> 'DELCON', 'SIGCON'
            'remark',
            'sku_info',
            'is_package'
        ]);

        DB::transaction(function () use ($orderData, $items, $addressData, $order) {
            $shippingChannelKey = $orderData['shipping_channel_key'];
            $shippingChannelMeta = $this->getShippingChannelMeta($shippingChannelKey, $orderData);

            $orderData = array_merge($orderData, [
                'shipping_channel_meta' => $shippingChannelMeta,
            ]);

            $order->update($orderData);
            $order->shipTo->update($addressData);

            $order->items()->delete();

            foreach ($items as $item) {
                $id = $item['key'];
                $count = $item['count'];

                $orderItem = new OrderItem();
                $orderItem->commodity_id = $id;
                $orderItem->count = $count;

                $order->items()->save($orderItem);
            }
        });

        return $this->response();
    }

    public function duplicate(Request $request, $id)
    {
        $originOrder = $this->findById($id, true);

        if (!$originOrder) {
            throw new LogicException('找不到订单' . $id);
        }

        try {
            DB::transaction(function () use ($originOrder) {
                $orderData = [
                    'state' => OutboundOrder::STATE_DRAFT,
                    'user_id' => $originOrder->user_id,
                    'order_type' => $originOrder->order_type,
                    'warehouse_id ' => $originOrder->warehouse_id,
                    //same as create
                    'ref_no' => $originOrder->ref_no,
                    'shop_name' => $originOrder->shop_name,
                    'package_type' => $originOrder->package_type,
                    'shipping_channel_key' => $originOrder->shipping_channel_key,
                    'sku_info' => $originOrder->sku_info,
                    'remark' => $originOrder->remark,
                    'is_package' => $originOrder->is_package,
                ];

                if ($originOrder->order_type == OutboundOrder::TYPE_DIRECT_ORDER) {
                    $order = new DirectOrder($orderData);
                    $order->shipping_channel_meta = $originOrder->shipping_channel_meta;
                } else {
                    $order = new OutboundOrder($orderData);
                }

                $order->save();

                //地址
                $newAddress = $originOrder->shipTo->replicate();
                $newAddress->orderable_id = $order->id;
                $newAddress->save();

                //订单明细
                foreach ($originOrder->items as $origin_item) {
                    $item = $origin_item->replicate();
                    $item->orderable_id = $order->id;
                    $item->save();
                }
            });

            return $this->response();
        } catch (LogicException $e) {
            return $this->response([], $e->getMessage(), 400);
        }
    }

    public function store(Request $request)
    {
        $addressData = $request->json('consigneeAddress');
        $items = $request->json('items');
        $orderData = $request->only([
            'ref_no',
            'shop_name',
            'package_type',
            'shipping_channel_key',
            'is_sigcon', // 是否要求签收 dhl: service -> 'DELCON', 'SIGCON'
            'remark',
            'sku_info',
            'is_package',
        ]);
        $orderType = $request->json('orderType');

        DB::transaction(function () use ($orderData, $items, $addressData, $orderType) {
            $shippingChannelKey = $orderData['shipping_channel_key'];
            $userId = Auth::user()->id;
            $warehouseId = Auth::user()->default_warehouse;

            if (!empty($shippingChannelKey)) {
                $shippingChannel = ShippingChannel::get(
                    $shippingChannelKey,
                    $userId,
                    $warehouseId,
                    true
                );

                if (!$shippingChannel) {
                    throw new LogicException(__('exceptions.invalid-shipping-channel', ['key' => $shippingChannelKey]));
                }

                $shippingChannelMeta = null;

                if ($shippingChannel->getSigconPrice()) {
                    $shippingChannelMeta = ['service' => ShippingChannel::SERVICE_DELCON];

                    if (isset($orderData['is_sigcon']) && $orderData['is_sigcon']) {
                        $shippingChannelMeta = ['service' => ShippingChannel::SERVICE_SIGCON];
                    }
                }

                $shippingChannel->validateMeta($shippingChannelMeta);
            }

            $orderData = array_merge($orderData, [
                'warehouse_id' => $warehouseId,
                'shipping_channel_meta' => $shippingChannelMeta,
            ]);

            if ($orderType == OutboundOrder::TYPE_DIRECT_ORDER) {
                $order = new DirectOrder($orderData);
            } else {
                $order = new OutboundOrder($orderData);
            }


            $order->user_id = $userId;
            $order->save();

            $address = new OrderAddress($addressData);
            $order->shipTo()->save($address);

            foreach ($items as $item) {
                $commodity = Commodity::where('id', $item['key'])->where('user_id', $userId)->first();
                if (!$commodity) {
                    throw new LogicException('产品ID不存在');
                }

                $orderItem = new OrderItem();
                $orderItem->commodity_id = $item['key'];
                $orderItem->count = $item['count'];

                $order->items()->save($orderItem);
            }
        });

        return $this->response();
    }

    public function batchStore(Request $request)
    {
        $orderType = $request->input('orderType');

        if ($orderType == OutboundOrder::TYPE_DIRECT_ORDER) {
            $orderReader = new DirectOrderReader();
        } else {
            $orderReader = new OutboundOrderReader();
        }

        try {
            $sheetsReader = new MutipleSheetReader($orderReader);
            Excel::import($sheetsReader, $request->file('file'));
            $count = $orderReader->getRowCount();
        } catch (\Exception $e) {
            throw new LogicException($e->getMessage());
        }

        return $this->response([], '成功上传' . $count . '条订单信息');
    }

    protected function findById($id, $withTashed = false)
    {
        $query = clone $this->baseQuery;

        if ($withTashed) {
            $query = $query->withTrashed();
        }

        $row = \DB::table('outbound_orders')->where('id', $id)->first();

        if ($row && $row->order_type == 'direct_order') {
            $query->setModel((new DirectOrder()));
        }

        return $query->find($id);
    }

    public function destroy($id)
    {
        $order = $this->baseQuery->canDeleted()->find($id);
        $order->delete();

        return $this->response();
    }
}
