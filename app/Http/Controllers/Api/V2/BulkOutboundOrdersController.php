<?php

namespace App\Http\Controllers\Api\V2;

use App\BulkOutboundOrder;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Api\V2\BulkOutboundOrdersController\StoreCustomerLabelRequest;
use App\OutboundOrderDeliveryBox;
use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use App\User;
use App\Warehouse;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BulkOutboundOrdersController extends ApiController
{
    protected $baseQuery;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->baseQuery = BulkOutboundOrder::with([
                'items.commodity',
                'boxes.items.commodity',
                'boxes.packingMaterial',
                'shipTo'
            ])->where('user_id', \auth()->id());
            return $next($request);
        });
    }

    public function index(Request $request)
    {
        \App\Helper::deprecatedLog('v2.BulkOutboundOrdersController.index');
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

        foreach ($data as &$order) {
            $order = $this->reverseDelivery($order);
        }

        return response()->json($data->makeHidden(['price_table', 'user'])->makeVisible('order_price_table')->toArray());
    }

    public function show($queryValue)
    {
        \App\Helper::deprecatedLog('v2.BulkOutboundOrdersController.show');
        $erpName = request('erp_name');
        $queryType = request('query_type', 'orderId');

        if (!$erpName) {
            return response()->json(['message' => 'ERP名称必须填写'], 400);
        }

        if (!User::isERPSupported($erpName)) {
            return response()->json(['message' => '不支持的ERP, 请联系客服'], 400);
        }

        if ($queryType == 'erp_order_id') {
            $order = $this->baseQuery->where([
                'erp_order_id' =>  $queryValue,
                'erp_name' => $erpName,
            ])->first();
        } else {
            $order = $this->baseQuery->where('orderId', $queryValue)->first();
        }

        if (!$order) {
            return response()->json(['message' => '找不到订单，请重新确认订单号'], 400);
        }
        $order = $this->reverseDelivery($order);
        return response()->json($order->makeHidden(['price_table', 'user'])->makeVisible('order_price_table')->toArray());
    }

    public function updateTracking(Request $request)
    {
        \App\Helper::deprecatedLog('v2.BulkOutboundOrdersController.updateTracking');
        // 验证下箱子里面的tracking_no参数是否合法
        $request->validate(
            GeneralParameterValidationParams::$validateTrackingNo['rule'],
            GeneralParameterValidationParams::$validateTrackingNo['message'],
        );

        $tracking = $request->input('tracking_no');
        if (strlen($tracking) < 1) {
            return response()->json(['message' => '请输入Tracking'], 400);
        }

        $box = OutboundOrderDeliveryBox::query()
            ->whereHas('order', function ($query) {
                $query->where('user_id', \auth()->id());
            })
            ->where('tracking_no', $tracking)
            ->first();


        if (!$box) {
            return response()->json(['message' => '找不到订单(Box)，请重新确认Tracking'], 400);
        }
        $year = date('Y');
        $month = date('m');

        if ($request->hasFile('label_image')) {
            $realPath = $request->file('label_image')->getRealPath();

            $ext = $request->file('label_image')->getClientOriginalExtension();

            $filetype = ['jpg', 'jpeg', 'gif', 'bmp', 'png'];

            if ($ext == 'pdf') {
                $fileKey = "label-of-pdfs/{$year}/{$month}/" . Helper::createUuid();
                $type = 'application/pdf';
            }

            if (in_array($ext, $filetype)) {
                $fileKey = "label-of-images/{$year}/{$month}/" . Helper::createUuid();
                $type = 'image/' . $ext;
            }

            $res = Helper::uploadOss($realPath, $fileKey, $type);

            $box->label_image_url = $fileKey;
            $box->save();
        }

        $order = $box->order;

        if (is_null($order)) {
            return response()->json(['message' => '找不到订单，请重新确认Tracking'], 400);
        }

        if ($request->hasFile('packing_slip')) {
            $fileKey = "packing-slips/{$year}/{$month}/" . Helper::createUuid();
            $realPath = $request->file('packing_slip')->getRealPath();
            $ext = $request->file('packing_slip')->getClientOriginalExtension();
            $filetype = ['jpg', 'jpeg', 'gif', 'bmp', 'png'];

            if ($ext == 'pdf') {
                $type = 'application/pdf';
            }

            if (in_array($ext, $filetype)) {
                $type = 'image/' . $ext;
            }
            Helper::uploadOss($realPath, $fileKey, $type);
            $order->packing_slip_url = $fileKey;
            $order->save();
        }

        return response()->json();
    }

    public function store(Request $request)
    {
        \App\Helper::deprecatedLog('v2.BulkOutboundOrdersController.store');
        $erpName = $request->input('erp_name');
        $erpOrderId = $request->input('erp_order_id');
        $warehouseId = $request->input('warehouse_id');
        $type = $request->input('type');
        $packingSlip = $request->input('packing_slip_base64');
        $orderMeta = $request->json('order_meta');
        $deliveries = $request->json('deliveries');
        $boxes = $request->json('boxes');

        if ($type != BulkOutboundOrder::SOURCE_WAYFAIR) {
            return response()->json(['message' => '不支持的大宗订单类型'], 400);
        }
        $orderSource = $type;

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

        DB::transaction(function () use ($erpName, $erpOrderId, $warehouseId, $packingSlip, $orderMeta, $deliveries, $boxes, $orderSource, &$res) {
            try {
                $order = new BulkOutboundOrder();
                $order->erp_name = $erpName;
                $order->erp_order_id = $erpOrderId;

                if (isset($orderMeta['poNumber'])) {
                    $order->sales_order_meta = json_encode(['poNumber' => $orderMeta['poNumber']]);
                }

                $order->warehouse_id = $warehouseId;
                $order->user_id = \auth()->id();
                $order->source = $orderSource;
                $order->order_type = BulkOutboundOrder::sourceToType($order->source);
                $order->save();

                if (count($boxes) > 1) {
                    throw new LogicException('只支持一个箱子');
                }

                $box = $boxes[0];
                $order->createCustomerLabelOrderFromData([
                    'items' => $box['items'],
                    'tracking_no' => $box['tracking_no'],
                    'label_image_url' => $box['label_image_url'] ?? null,
                    'label_image_base64' => $box['label_image_base64'] ?? null,
                    'package_type' => $box['package_type'] ?? null,
                    'packing_slip_b64' => $packingSlip,
                    'reference_1' => null,
                    'packing_slip_url' => null
                ]);
                $order->confirm();

                $res = ["orderId" => $order->orderId];
            } catch (\Exception $ex) {
                throw new LogicException('创建失败: ' .  $ex->getMessage());
            }
        });

        return response()->json($res, 200);
    }

    public function storeCustomerLabel(StoreCustomerLabelRequest $request)
    {
        $erpName = $request->input('erp_name');
        $erpOrderId = $request->input('erp_order_id');
        $warehouseId = $request->input('warehouse_id');
        $type = $request->input('type');
        $boxes = $request->json('boxes');
        $formDataArray = $request->only('formData.reference_1');
        $formData = [];
        if (!empty($formDataArray['formData'])) {
            $formData = $formDataArray['formData'];
        }

        if ($type != BulkOutboundOrder::TYPE_CUSTOMER_LABEL) {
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

        DB::transaction(function () use ($erpName, $erpOrderId, $warehouseId, $boxes, $type, &$res, $formData) {
            try {
                $order = new BulkOutboundOrder();
                $order->erp_name = $erpName;
                $order->erp_order_id = $erpOrderId;

                if (isset($orderMeta['poNumber'])) {
                    $order->sales_order_meta = json_encode(['poNumber' => $orderMeta['poNumber']]);
                }

                $order->warehouse_id = $warehouseId;
                $order->user_id = \auth()->id();
                $order->order_type = $type;
                $order->save();

                if (count($boxes) > 1) {
                    throw new LogicException('只支持一个箱子');
                }

                $box = $boxes[0];
                $order->createCustomerLabelOrderFromData([
                    'items' => $box['items'],
                    'tracking_no' => $box['tracking_no'],
                    'label_image_url' => $box['label_image_url'] ?? null,
                    'label_image_base64' => $box['label_image_base64'] ?? null,
                    'package_type' => $box['package_type'] ?? null,
                    'packing_slip_b64' => null,
                    'reference_1' => $formData ? $formData['reference_1'] : null,
                    'packing_slip_url' => null
                ]);
                dd($order->refresh()->toArray());
                $order->confirm();
                $res = ["orderId" => $order->orderId];
            } catch (\Exception $ex) {
                throw new LogicException('创建失败: ' .  $ex->getMessage());
            }
        });

        return response()->json($res, 200);
    }

    public function storeBillToThird(Request $request)
    {
        $erpName = $request->input('erp_name');
        $erpOrderId = $request->input('erp_order_id');
        $warehouseId = $request->input('warehouse_id');
        $type = $request->input('type');
        $billThirdParty = $request->json('bill_third_party', []);
        $deliveries = $request->json('deliveries');

        if ($type != BulkOutboundOrder::TYPE_BILL_TO_THIRD) {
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

        DB::transaction(function () use ($erpName, $erpOrderId, $warehouseId, $billThirdParty, $deliveries, $type, &$res) {
            try {
                $order = new BulkOutboundOrder();
                $order->setBillThirdPartyInOrder($billThirdParty);
                $order->erp_name = $erpName;
                $order->erp_order_id = $erpOrderId;

                $order->warehouse_id = $warehouseId;
                $order->user_id = \auth()->id();
                $order->order_type = $type;
                $order->save();

                // 将 box 数据和表单数据合并传递
                $boxData = $deliveries[0]['boxes'][0];
                $order->createBillToThirdOrderFromData([
                    'items' => $boxData['items'],
                    'tracking_no' => $boxData['tracking_no'],
                    'label_image_url' => $boxData['label_image_url'] ?? null,
                    'label_image_base64' => $boxData['label_image_base64'] ?? null,
                    'package_type' => $boxData['package_type'] ?? null,
                    'packing_slip_url' => $boxData['packing_slip_url'] ?? null,
                    'ship_from' => $deliveries[0]['warehouse_code'],
                    'ship_to' => $deliveries[0]['ship_to'],
                    'reference_1' => $deliveries[0]['reference_1'],
                    'reference_2' => $deliveries[0]['reference_2'],
                    'shipping_channel_key' => $deliveries[0]['shipping_channel_key'],
                ]);
                $order->confirm();

                $res = ["orderId" => $order->orderId];
            } catch (\Exception $ex) {
                throw new LogicException('创建失败: ' .  $ex->getMessage());
            }
        });

        return response()->json($res, 200);
    }

    public function destroy($id)
    {
        /** @var BulkOutboundOrder $order */
        $order =  $this->baseQuery->where('orderId', $id)->first();
        if ($order) {
            if ($order->canDelete() && !$order->isTemuOrder()) {
                $order->delete();
            } else {
                throw new LogicException('该订单目前状态已无法删除，请联系至美通。');
            }
        }

        return $this->response();
    }


        /**
     * 由于现在大宗订单去掉了 delivery 这一层
     * 但是对外接口，响应又需要保持一致， 所以这里做一层中转
     */
    public function reverseDelivery(BulkOutboundOrder $order)
    {
        $deliveries = [
            [
                'id' => $order->id,
                'warehouse_code' => $order->warehouse_code,
                'reference_1' => $order->reference_1,
                'reference_2' => $order->reference_2,
                'third_part_order_id' => $order->third_part_order_id,
                'packing_slip_url' => $order->packing_slip_url,
                'bill_of_landing' => $order->bill_of_landing,
                'sub_box_type' => $order->sub_box_type,
                'ship_from' => $order->ship_from,
                'ship_to' => $order->shipTo,
                'custom_channel' => $order->custom_channel == 1,
                'boxes' => $order->boxes->map(function ($box) use ($order) {
                    // 增加一个 delivery_id 字段
                    $box->delivery_id = $order->id;
                    return $box;
                }),
                'items' => $order->items->map(function ($item) use ($order) {
                    $item->delivery_id = $order->id; /** @phpstan-ignore-line */
                    $item->load('commodity');
                    return $item;
                }),
            ]
        ];

        $order->deliveries = $deliveries;  /** @phpstan-ignore-line */
        return $order;
    }
}
