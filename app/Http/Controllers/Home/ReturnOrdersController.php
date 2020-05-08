<?php

namespace App\Http\Controllers\Home;

use Excel;
use App\Commodity;
use App\OrderAddress;
use App\OrderItem;
use App\ReturnOrder;
use Illuminate\Http\Request;
use App\Exceptions\LogicException;
use App\Services\ExcelReader\ReturnOrderReader;

class ReturnOrdersController extends BaseController
{
    protected $baseQuery;

    public function __construct()
    {
        parent::__construct();
        $this->middleware(function ($request, $next) {
            $this->baseQuery = ReturnOrder::where('user_id', $this->user->id);
            return $next($request);
        });
        view()->share('routeNameSpace', $this->routeNameSpace());
    }

    public function edit($id)
    {
        $order = $this->baseQuery->with(['items', 'shipFrom'])->find($id);
        return view('home.return-orders.edit', compact('order'));
    }

    public function index(Request $request)
    {
        $currentState = $request->input('currentState', ReturnOrder::STATE_DRAFT);
        $queryOrderId = $request->input('queryOrderId');
        $warehouseId = $request->input('warehouseId', Commodity::currentWarehouse());

        $ordersQuery = $this->baseQuery->where('warehouse_id', $warehouseId);

        if ($queryOrderId) {
            $ordersQuery->where('orderId', 'like', '%' . $queryOrderId . '%');
        }

        $countQuery = clone $ordersQuery;

        $draftCountQuery = clone $countQuery;
        $draftCount = $draftCountQuery->where('state', ReturnOrder::STATE_DRAFT)->count();

        $confirmCountQuery = clone $countQuery;
        $confirmCount = $confirmCountQuery->confirmed()->count();

        $finishedCountQuery = clone $countQuery;
        $finishedCount = $finishedCountQuery->where('state', ReturnOrder::STATE_FINISHED)->count();

        $deletedCountQuery = clone $countQuery;
        $deletedCount = $deletedCountQuery->withTrashed()->whereNotNull('deleted_at')->count();

        if ($currentState == 'confirmed') {
            $ordersQuery->confirmed();
        } elseif ($currentState == 'deleted') {
            $ordersQuery->withTrashed()->whereNotNull('deleted_at');
        } else {
            $ordersQuery->where('state', $currentState);
        }

        $orders = $ordersQuery->orderBy('id', 'desc')->paginate(50);

        return view('home.return-orders.index', compact(
            'orders',
            'currentState',
            'queryOrderId',
            'finishedCount',
            'draftCount',
            'confirmCount',
            'deletedCount',
            'warehouseId'
        ));
    }

    public function confirm(Request $request, $id)
    {
        $order = $this->baseQuery->find($id);
        try {
            $order->runEvent('confirm');
            $request->session()->flash('message', '操作成功');
        } catch (\Exception $e) {
            $request->session()->flash('message', $e->getMessage());
            $request->session()->flash('alert-class', 'danger');
        }
        return back();
    }

    public function create()
    {
        return view('home.return-orders.create');
    }

    public function show($id)
    {
        $order = $this->baseQuery->withTrashed()->with('items.commodity')->find($id);
        $html = view('home.return-orders.show', compact('order'))->render();
        return response()->json($html);
    }

    public function update($id, Request $request)
    {
        $order = $this->baseQuery->find($id);

        $addressData = $request->json('consigneeAddress');
        $items = $request->json('items');
        $orderData = $request->only(['ref_no', 'package_type', 'shipping_channel_key', 'remark']);

        \DB::transaction(function () use ($orderData, $items, $addressData, $order) {
            $order->update($orderData);
            $order->shipFrom->update($addressData);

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

    public function batchStore(Request $request)
    {
        try {
            $orderReader = new ReturnOrderReader();
            Excel::import($orderReader, $request->file('file'));
            $count = $orderReader->getRowCount();
        } catch (\Exception $e) {
            throw new LogicException($e->getMessage());
        }

        return response()->json(['data' => '成功上传' . $count . '条订单信息']);
    }

    public function store(Request $request)
    {
        $addressData = $request->json('consigneeAddress');
        $items = $request->json('items');
        $orderData = $request->only(['ref_no', 'package_type', 'shipping_channel_key', 'remark']);

        \DB::transaction(function () use ($orderData, $items, $addressData) {
            $order = new ReturnOrder($orderData);
            $order->user_id = \Auth::user()->id;
            $order->save();

            $address = new OrderAddress($addressData);
            $order->shipFrom()->save($address);

            foreach ($items as $item) {
                $id = $item['key'];
                $count = $item['count'];

                $orderItem = new OrderItem();
                $orderItem->commodity_id = $id;
                $orderItem->count = $count;

                $order->items()->save($orderItem);
            }
        });

        return response()->json('创建成功');
    }

    public function destroy($id)
    {
        $order = $this->baseQuery->find($id);
        $order->delete();
        request()->session()->flash('message', '删除成功');
        return back();
    }

    protected function routeNameSpace()
    {
        return 'home.return-orders';
    }
}
