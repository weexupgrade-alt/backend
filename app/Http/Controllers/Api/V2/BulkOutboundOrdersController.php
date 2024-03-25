<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Requests\Api\V2\BulkOutboundOrdersController\StoreCustomerLabelRequest;
use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Http\Request;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDeliveryBox;
use App\Warehouse;
use App\User;
use App\Helper;
use App\Exceptions\LogicException;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use OSS\OssClient;

class BulkOutboundOrdersController extends ApiController
{
    protected $baseQuery;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $this->baseQuery = BulkOutboundOrder::with([
                'deliveries.items.commodity',
                'deliveries.boxes.items.commodity',
                'deliveries.boxes.packingMaterial',
                'deliveries.shipTo'
            ])->where('user_id', \auth()->id());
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

    public function show($queryValue)
    {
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
        return response()->json($order->makeHidden(['price_table', 'user'])->makeVisible('order_price_table')->toArray());
    }

    public function updateTracking(Request $request)
    {
        // 验证下箱子里面的tracking_no参数是否合法
        $request->validate(
            GeneralParameterValidationParams::$validateTrackingNo['rule'],
            GeneralParameterValidationParams::$validateTrackingNo['message'],
        );

        $tracking = $request->input('tracking_no');
        if (strlen($tracking) < 1) {
            return response()->json(['message' => '请输入Tracking'], 400);
        }

        $box = BulkOutboundOrderDeliveryBox::query()
            ->whereHas('delivery.order', function ($query) {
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

        $delivery = $box->delivery;

        if (!$delivery) { /** @phpstan-ignore-line */
            return response()->json(['message' => '找不到订单(Delivery)，请重新确认Tracking'], 400);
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
            $delivery->packing_slip_url = $fileKey;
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
                $order->type = BulkOutboundOrder::sourceToType($order->source);
                $order->save();

                $order->createCustomerLabelOrderFromData($boxes, $packingSlip);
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
                $order->type = $type;
                $order->save();

                $order->createCustomerLabelOrderFromData($boxes, null, $formData);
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
                $order->type = $type;
                $order->save();

                $order->createBillToThirdOrderFromData($deliveries);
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
            if ($order->canDelete()) {
                $order->delete();
            } else {
                throw new LogicException('该订单目前状态已无法删除，请联系至美通。');
            }
        }

        return $this->response();
    }
}
