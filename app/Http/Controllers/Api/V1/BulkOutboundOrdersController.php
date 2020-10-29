<?php

namespace App\Http\Controllers\Api\V1;

use Illuminate\Http\Request;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDeliveryBox;
use App\Warehouse;
use App\User;
use App\Helper;
use App\Exceptions\LogicException;
use Carbon\Carbon;
use Auth;
use DB;

class BulkOutboundOrdersController extends ApiController
{
    protected $baseQuery;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->baseQuery = BulkOutboundOrder::where('user_id', Auth::user()->id);
            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $warehouseId = $request->input('warehouse_id');
        $startDate = $request->input('from');
        $endDate   = $request->input('to');
        $orderIds = $request->input('orderIds');
        $erpName = $request->input('erp_name');

        if (!$erpName) {
            return response()->json(['message' => 'ERP名称必须填写'], 400);
        }

        if (!User::isERPSupported($erpName)) {
            return response()->json(['message' => '不支持的ERP, 请联系客服'], 400);
        }

        if ($startDate) {
            $from = Carbon::parse($startDate)->startOfDay();
            $to = $endDate ? Carbon::parse($endDate)->endOfDay() : Carbon::now();
            $this->baseQuery->whereBetween('created_at', [$from, $to]);
        }

        if ($warehouseId) {
            $this->baseQuery->where('warehouse_id', $warehouseId);
        }

        if ($orderIds) {
            $orderIds = explode(",", $orderIds);
            if (count($orderIds) > 50) {
                return response()->json(['message' => '指定订单ID总数不能超过50个'], 400);
            }
            $this->baseQuery->whereIn('orderId', collect($orderIds)->filter());
        }

        $data = $this->baseQuery->paginate($request->get('limit', 15));

        return response()->json($data->makeHidden(['price_table', 'user'])->makeVisible('order_price_table')->toArray());
    }

    public function show($orderId)
    {
        $erpName = request('erp_name');

        if (!$erpName) {
            return response()->json(['message' => 'ERP名称必须填写'], 400);
        }

        if (!User::isERPSupported($erpName)) {
            return response()->json(['message' => '不支持的ERP, 请联系客服'], 400);
        }

        $order = $this->baseQuery->where('orderId', $orderId)->first();
        if (!$order) {
            return response()->json(['message' => '找不到订单，请重新确认订单号'], 400);
        }
        return response()->json($order->makeHidden(['price_table', 'user'])->makeVisible('order_price_table')->toArray());
    }

    public function updateTracking(Request $request)
    {
        $tracking = $request->input('tracking_no');

        $box = BulkOutboundOrderDeliveryBox::query()
            ->whereHas('delivery.order', function($query) {
                $query->where('user_id', \Auth::user()->id);
            })
            ->where('tracking_no', $tracking)
            ->first();

        if (!$box) {
            return response()->json(['message' => '找不到订单(Box)，请重新确认Tracking'], 400);
        }

        if ($request->hasFile('label_image')) {
            $box->label_image_url = $request->label_image->store('images', 'qiniu');
            $box->save();
        }

        $delivery = $box->delivery;

        if (!$delivery) {
            return response()->json(['message' => '找不到订单(Delivery)，请重新确认Tracking'], 400);
        }

        if ($request->hasFile('packing_slip')) {
            $delivery->packing_slip = $request->packing_slip->store('images', 'slips');
            $delivery->save();
        }

        $order = $delivery->order;

        if (!$order) {
            return response()->json(['message' => '找不到订单，请重新确认Tracking'], 400);
        }

        if ($order->type == BulkOutboundOrder::TYPE_WAYFAIR) {
            $order->runEvent('confirm_order');
        }

        return response()->json();
    }

    /*
    {
        "boxes": [
            {
                "items": [
                    {
                        "id": 9,
                        "count": 1
                    }
                ],
                "label_image_url": "http://cdn-assets.iannil.net/3a37ae11-3df3-40e8-acd5-71fc623049a4",
                "tracking_no": "20201022005001"
            },
            {
                "items": [
                    {
                        "id": 9,
                        "count": 1
                    }
                ],
                "label_image_url": "http://cdn-assets.iannil.net/656cd1d4-e56c-42e8-a53e-74721ae14309",
                "tracking_no": "20201022005002"
            }
        ],
        "type": "wayfair"
    }
    */
    public function store(Request $request)
    {
        $erpName = $request->input('erp_name');
        $erpOrderId = $request->input('erp_order_id');
        $warehouseId = $request->input('warehouse_id');
        $type = $request->input('type');
        $deliveries = $request->json('deliveries');
        $boxes = $request->json('boxes');

        if ($type != BulkOutboundOrder::TYPE_WAYFAIR) {
            return response()->json(['message' => '不支持的大宗订单类型'], 400);
        }

        if (!isset($erpName) || !isset($erpOrderId)) {
            return response()->json(['message' => 'ERP名称或ERP订单ID必须填写'], 400);
        }

        if (!User::isERPSupported($erpName)) {
            return response()->json(['message' => '不支持的ERP, 请联系客服'], 400);
        }

        if (!$warehouseId || !Warehouse::isSupported($warehouseId)) {
            return response()->json(['message' => '仓库ID未填写或仓库ID非法'], 400);
        }

        $res = null;

        \DB::transaction(function () use ($warehouseId, $deliveries, $boxes, $type, &$res) {
            $order = new BulkOutboundOrder();
            $order->warehouse_id = $warehouseId;
            $order->user_id = \Auth::user()->id;
            $order->type = $type;
            $order->save();

            if ($order->type == BulkOutboundOrder::TYPE_VE || $order->type == BulkOutboundOrder::TYPE_WAYFAIR) {
                $order->createWayfairOrderFromData($boxes);
            } else {
                $order->createOrderFromData($deliveries);
            }

            $res = ["orderId" => $order->orderId];
        });

        return response()->json($res, 200);
    }
}
