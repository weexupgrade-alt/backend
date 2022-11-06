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
use App\Services\ExcelReader\MutipleSheetReader;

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

        return $this->response($order);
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
        $confirmedCount = $confirmCountQuery->confirmed()->count();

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

        $orders = $ordersQuery->orderBy('id', 'desc')->paginate(request('perPage', 20));

        return $this->response([
            'data' => $orders,
            'meta' => compact(
                'finishedCount',
                'draftCount',
                'confirmedCount',
                'deletedCount',
            )
        ]);
    }

    public function confirm(Request $request, $id)
    {
        $order = $this->baseQuery->find($id);

        try {
            $order->runEvent('confirm');
            return $this->response();
        } catch (\Exception $e) {
            return $this->response([], $e->getMessage(), 400);
        }
    }

    public function show($id)
    {
        $json = request()->input('json');

        $order = $this->baseQuery->withTrashed()->with('items.commodity')->find($id);

        if ($json) {
            return $this->response($order);
        }

        $html = view('home.return-orders.show', compact('order'))->render();
        return response($html);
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

        return $this->response();
    }

    public function batchStore(Request $request)
    {
        try {
            $orderReader = new ReturnOrderReader();
            $sheetsReader = new MutipleSheetReader($orderReader);
            Excel::import($sheetsReader, $request->file('file'));
            $count = $orderReader->getRowCount();
        } catch (\Exception $e) {
            throw new LogicException($e->getMessage());
        }

        return $this->response([], '成功上传' . $count . '条订单信息');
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

        return $this->response();
    }

    public function destroy($id)
    {
        $order = $this->baseQuery->find($id);
        if ($order) {
            $order->delete();
        }

        return $this->response();
    }

    protected function routeNameSpace()
    {
        return 'home.return-orders';
    }
}
