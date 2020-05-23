<?php

namespace App\Http\Controllers\Home;

use DB;
use Auth;
use Excel;
use App\Commodity;
use App\DirectOrder;
use App\Exceptions\LogicException;
use App\Http\Controllers\Traits\PrintAction;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\Services\ExcelReader\DirectOrderReader;
use App\ShippingChannel;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Services\ExcelReader\OutboundOrderExcelReader;
use App\Services\ExcelReader\OutboundOrderReader;
use App\Services\ExcelWriter\OutboundOrderWriter;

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
        return view('home.outbound-orders.edit', compact('order'));
    }

    public function show($id)
    {
        $order = $this->baseQuery->withTrashed()->with('items.commodity')->find($id);
        $html  = view('home.outbound-orders.show', compact('order'))->render();
        return response()->json($html);
    }

    public function batchRevert()
    {
        $ids    = request()->input('ids');
        $orders = OutboundOrder::whereIn('id', $ids)->get();

        $res = [
            'success' => 0,
            'fail' => 0
        ];

        foreach ($orders as $order) {
            if ($order->isState(OutboundOrder::STATE_WAITING_FOR_SORT)) {
                $order->runEvent('cancel_confirm');
                $res['success'] += 1;
            } else {
                $res['fail'] += 1;
            }
        }

        return response()->json($res);
    }

    public function batchConfirm()
    {
        $id    = request()->input('id');
        $order = $this->findById($id);

        $res = [
            'success' => 0,
            'fail' => 0
        ];

        try {
            $order->runEvent('confirm');
            $res['success'] += 1;
        } catch (LogicException $e) {
            $res['fail'] += 1;
        }

        return response()->json($res);
    }

    public function batchDelete()
    {
        $ids    = request()->input('ids');
        $orders = OutboundOrder::withTrashed()->where('user_id', Auth::user()->id)->whereIn('id', $ids)->get();

        foreach ($orders as $order) {
            $order->delete();
        }

        return response()->json();
    }

    public function index(Request $request)
    {
        $currentState = $request->input('currentState');
        $queryOrderId = $request->input('queryOrderId');

        $SKU = $request->input('SKU');
        $barCode = $request->input('barCode');
        $queryShopName = $request->input('queryShopName');
        $queryChannel = $request->input('queryChannel');
        $queryDateRange = $request->input('queryDateRange');
        $queryRefNo = $request->input('queryRefNo');
        $queryContactName = $request->input('queryContactName');
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());

        $exportExcel = $request->input('exportExcel', false);
        $ids = $request->input('ids', null);

        $ordersQuery = $this->baseQuery
            ->where('warehouse_id', $warehouseId)
            ->with(['items', 'shipTo'])
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc');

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

        if ($queryOrderId) {
            $ordersQuery->byTracking($queryOrderId);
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
            list($startDate, $endDate) = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to   = Carbon::parse($endDate)->endOfDay();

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

        if ($exportExcel) {
            $startDate = Carbon::parse($startDate);
            $endDate = Carbon::parse($endDate);
            if ($startDate == null || $endDate == null || $endDate->diffInDays($startDate) > 30) {
                $request->session()->flash('message', '导出记录最多不能超过30天，请核对');
                $request->session()->flash('alert-class', 'danger');
                return back();
            }
            if ($ids) {
                $ordersQuery->whereIn('id', explode(',', $ids));
            }

            return (new OutboundOrderWriter($ordersQuery->get(), Auth::user()->id . '订单列表.csv'))->download();
        }

        if (Route::currentRouteName() == "home.outbound-orders.stock-out-index") {
            $viewTitle = __('menu.outbound_orders_stock_out');
            $forceShowStockOut = true;

            $ids = OutboundOrder::select('outbound_orders.orderId', 'outbound_orders.id', 'outbound_orders.user_id', 'outbound_orders.shipping_channel_key')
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

            $ordersQuery->whereIn('id', $ids);
        } else {
            if (Route::currentRouteName() == "home.outbound-orders.index") {
                $viewTitle = __('menu.outbound_orders_index');
                $forceShowStockOut = false;
            }
        }

        $orders = $ordersQuery->paginate(50);

        return view("home.outbound-orders.index", compact(
            'orders',
            'currentState',
            'queryOrderId',
            'queryShopName',
            'SKU',
            'barCode',
            'queryChannel',
            'queryDateRange',
            'startDate',
            'endDate',
            'queryRefNo',
            'queryContactName',
            'forceShowStockOut',
            'viewTitle',
            'warehouseId'
        ));
    }

    public function create()
    {
        $originCommodidy = Commodity::with(['stack', 'rack'])
            ->where('user_id', Auth::user()->id)
            ->withoutDisabled()
            ->get();

        $tuneCommodity = $originCommodidy;
        return view('home.outbound-orders.create', compact("tuneCommodity"));
    }

    public function confirm(Request $request, $id)
    {
        $order = $this->findById($id);
        try {
            if (!$order->shipping_channel_key) {
                throw new LogicException('物流渠道不存在，请核对');
            }

            $order->runEvent('confirm');
            $request->session()->flash('message', '操作成功');
        } catch (LogicException $e) {
            $request->session()->flash('message', $e->getMessage());
            $request->session()->flash('alert-class', 'danger');
        }
        return back();
    }

    public function cancelConfirm(Request $request, $id)
    {
        $order = $this->baseQuery->find($id);

        try {
            if ($order->getShippingChannel()->isUSPS()) {
                throw new LogicException('物流渠道USPS无法撤为草稿，请核对');
            }
            $order->runEvent('cancel_confirm');
            $request->session()->flash('message', '操作成功');
        } catch (LogicException $e) {
            $request->session()->flash('message', $e->getMessage());
            $request->session()->flash('alert-class', 'danger');
        }
        return back();
    }

    public function update(Request $request, $id)
    {
        $order = $this->baseQuery->find($id);

        $addressData = $request->json('consigneeAddress');
        $items = $request->json('items');
        $orderData = $request->only(['ref_no', 'shop_name', 'package_type', 'shipping_channel_key', 'remark', 'sku_info', 'is_package']);

        DB::transaction(function () use ($orderData, $items, $addressData, $order) {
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

        return response()->json('修改成功');
    }

    public function store(Request $request)
    {
        $addressData = $request->json('consigneeAddress');
        $items = $request->json('items');
        $orderData   = $request->only([
            'ref_no',
            'shop_name',
            'package_type',
            'shipping_channel_key',
            'remark',
            'sku_info',
            'is_package'
        ]);
        $orderType = $request->json('orderType');

        DB::transaction(function () use ($orderData, $items, $addressData, $orderType) {
            $shippingChannelKey = $orderData['shipping_channel_key'];
            if (!empty($shippingChannelKey)) {
                $shippingChannel = ShippingChannel::get($shippingChannelKey, true);
                if (!$shippingChannel) {
                    throw new LogicException('物流渠道未找到');
                }
            }

            if ($orderType == 'direct_order') {
                $orderData =  array_merge($orderData, [
                    'warehouse_id' =>  Auth::user()->default_warehouse
                ]);
                $order = new DirectOrder($orderData);
            } else {
                $order = new OutboundOrder($orderData);
            }

            $order->user_id = Auth::user()->id;
            $order->save();

            $address = new OrderAddress($addressData);
            $order->shipTo()->save($address);

            foreach ($items as $item) {
                $orderItem = new OrderItem();
                $orderItem->commodity_id = $item['key'];
                $orderItem->count = $item['count'];

                $order->items()->save($orderItem);
            }
        });

        return response()->json('创建成功');
    }

    protected function updateRemarkExcelData($id, $remark)
    {
        OutboundOrder::find($id)->update(['remark' => $remark]);
    }

    protected function validExcelData($row)
    {
        if (!isset($row['物流渠道'])) {
            throw new LogicException('物流渠道未填写');
        }

        if (!isset($row['items']) || count($row['items']) == 0) {
            throw new LogicException('没有填写订单商品信息');
        }

        if (!isset($row['收货国家代码'])) {
            throw new LogicException('国家代码不正确');
        }

        $countryCode = $row['收货国家代码'];

        $countries = config('countries');

        if (!isset($countries[$countryCode])) {
            throw new LogicException('国家代码不正确，请输入两位国家代码');
        }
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
            Excel::import($orderReader, $request->file('file'));
            $count = $orderReader->getRowCount();
        } catch (\Exception $e) {
            throw new LogicException($e->getMessage());
        }

        return response()->json(['data' => '成功上传' . $count . '条订单信息']);
    }

    protected function findById($id)
    {
        $row   = \DB::table('outbound_orders')->where('id', $id)->first();
        $query = clone $this->baseQuery;
        if ($row && $row->order_type == 'direct_order') {
            $query->setModel((new DirectOrder));
        }

        return $query->find($id);
    }

    public function destroy($id)
    {
        $order = $this->baseQuery->canDeleted()->find($id);
        $order->delete();
        request()->session()->flash('message', '删除成功');
        return back();
    }
}
