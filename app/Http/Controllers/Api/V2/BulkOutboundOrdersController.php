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
                    'packing_slip_base64' => $packingSlip,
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
                    'packing_slip_base64' => null,
                    'reference_1' => $formData ? $formData['reference_1'] : null,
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
                $formData = $deliveries[0];
                $order->createBillToThirdOrderFromData([
                    'items' => $boxData['items'],
                    'package_type' => $boxData['package_type'] ?? null,
                    'packing_slip_url' => $boxData['packing_slip_url'] ?? null,
                    'ship_from' => $formData['ship_from'],
                    'ship_to' => $formData['ship_to'],
                    'reference_1' => $formData['reference_1'],
                    'reference_2' => $formData['reference_2'],
                    'shipping_channel_key' => $formData['shipping_channel_key'],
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
        $items = $order->items->map(function ($item) use ($order) {
            $item->delivery_id = $order->id;
            /** @phpstan-ignore-line */
            $item->load('commodity');
            return $item;
        });
        $box = [
            'id' => $order->id,
            'delivery_id' => $order->id,
            'state' => null,
            'meta' => null,
            'packing_material_id' => $order->package_id,
            'weight' => $order->weight,
            'weight_unit' =>'g',
            'type' => 'box',
            'base_shipping_charge' => null,
            'tracking_no' => $order->tracking_no,
            'label_image_url' => $order->label_image_url,
            'created_at' => $order->created_at,
            'updated_at' => $order->updated_at,
            'deleted_at' => $order->deleted_at,
            'base_shipping_additional_charge' => null,
            'package_type' => $order->package_type,
            'dimension_info' => null,
            'order_id' => $order->id,
            'items' => $items
        ];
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
                'boxes' => [$box],
                'items' => $items,
            ]
        ];
        $order->deliveries = $deliveries;  /** @phpstan-ignore-line */
        return $order;
    }
}
