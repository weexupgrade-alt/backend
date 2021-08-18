<?php

namespace App\Http\Controllers\Api\V1;

use Illuminate\Http\Request;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDeliveryBox;
use App\Warehouse;
use App\User;
use App\Helper;
use App\Exceptions\LogicException;
use App\FileStorage;
use Carbon\Carbon;
use Auth;
use DB;
use OSS\OssClient;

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
        $year = date('Y');
        $month = date('m');

        if ($request->hasFile('label_image')) {
            $fileKey = "label-of-images/{$year}/{$month}/label-image-of-" . rand(1000, 9999) . '-' . $tracking;
            $options = array(
                OssClient::OSS_HEADERS => array(
                    'Content-Disposition' => 'inline'
                ),
            );

            $realPath = $request->file('label_image')->getRealPath();
            FileStorage::disk('oss')->put($fileKey,  file_get_contents($realPath), $options);
            $box->label_image_url = $fileKey;
            $box->save();
        }

        $delivery = $box->delivery;

        if (!$delivery) {
            return response()->json(['message' => '找不到订单(Delivery)，请重新确认Tracking'], 400);
        }

        if ($request->hasFile('packing_slip')) {
            $key = "packing-slips/{$year}/{$month}";
            $delivery->packing_slip_url = $request->packing_slip->store($key, 'oss');
            $delivery->save();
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
                "label_image_base64": "base64encode file",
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
                "label_image_base64": "base64encode file",
                "tracking_no": "20201022005002"
            }
        ],
        "order_meta": {
            "poNumber": "CS123123123"
        },
        "type": "wayfair"
    }
    */
    public function store(Request $request)
    {
        $erpName = $request->input('erp_name');
        $erpOrderId = $request->input('erp_order_id');
        $warehouseId = $request->input('warehouse_id');
        $type = $request->input('type');
        $packingSlip = $request->input('packing_slip_base64');
        $orderMeta = $request->json('order_meta');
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

        \DB::transaction(function () use ($erpName, $erpOrderId, $warehouseId, $packingSlip, $orderMeta, $deliveries, $boxes, $type, &$res) {
            try {
                $order = new BulkOutboundOrder();
                $order->erp_name = $erpName;
                $order->erp_order_id = $erpOrderId;

                if (isset($orderMeta['poNumber'])) {
                    $order->sales_order_meta = json_encode(['poNumber' => $orderMeta['poNumber']]);
                }

                $order->warehouse_id = $warehouseId;
                $order->user_id = \Auth::user()->id;
                $order->type = $type;
                $order->save();

                if ($order->type == BulkOutboundOrder::TYPE_VE || $order->type == BulkOutboundOrder::TYPE_WAYFAIR) {
                    $order->createWayfairOrderFromData($boxes, $packingSlip);
                } else {
                    $order->createOrderFromData($deliveries);
                }

                if ($order->type == BulkOutboundOrder::TYPE_WAYFAIR) {
                    $order->runEvent('waiting_for_ship_confirm');
                }

                $res = ["orderId" => $order->orderId];
            } catch (\Exception $ex) {
                throw new LogicException('创建失败: ' .  $ex->getMessage());
            }
        });

        return response()->json($res, 200);
    }
}
