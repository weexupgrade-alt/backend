<?php

namespace App\Http\Controllers\Api\V1;

use App\BulkOutboundOrder;
use App\Exceptions\LogicException;
use App\Helper;
use App\OutboundOrder;
use App\Services\Business\BackendTask\BackendTaskService;
use App\Services\Business\BackendTask\BTaskOutboundOrdersConfirm;
use App\Services\Global\SysLock\SimpleRoughLock;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use App\User;
use App\Warehouse;
use Auth;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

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
                'shipTo', 'shipOrderAddress'
            ])->where('user_id', Auth::user()->id);
            return $next($request);
        });
    }

    public function index(Request $request)
    {
        $warehouseId = $request->input('warehouse_id');
        $startDate = $request->input('from');
        $endDate = $request->input('to');
        $orderIds = $request->input('orderIds');
        $erpName = $request->input('erp_name');

        if (!$erpName) {
            return response()->json(['message' => Helper::trans('bulk-outbound-orders.index.erp-name-required')], 400);
        }

        if (!User::isERPSupported($erpName)) {
            return response()->json(['message' => Helper::trans('bulk-outbound-orders.index.unsupported-erp')], 400);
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
                return response()->json(['message' => Helper::trans('bulk-outbound-orders.index.max-order-ids-exceeded')], 400);
            }
            $this->baseQuery->whereIn('orderId', collect($orderIds)->filter());
        }

        $data = $this->baseQuery->paginate($request->get('limit', 15));

        foreach ($data as &$order) {
            $order = $this->reverseDelivery($order);
        }

        return response()->json(
            $data->makeHidden(['price_table', 'user'])
                ->makeVisible('order_price_table')->toArray()
        );
    }

    public function show($queryValue)
    {
        $erpName = request('erp_name');
        $queryType = request('query_type', 'orderId');

        if (!$erpName) {
            return response()->json(['message' => Helper::trans('bulk-outbound-orders.show.erp-name-required')], 400);
        }

        if (!User::isERPSupported($erpName)) {
            return response()->json(['message' => Helper::trans('bulk-outbound-orders.show.unsupported-erp')], 400);
        }

        if ($queryType == 'erp_order_id') {
            $order = $this->baseQuery->where([
                'erp_order_id' => $queryValue,
                'erp_name' => $erpName,
            ])->first();
        } else {
            $order = $this->baseQuery->where('orderId', $queryValue)->first();
        }

        if (!$order) {
            return response()->json(['message' => Helper::trans('bulk-outbound-orders.show.order-not-found')], 400);
        }
        $order = $this->reverseDelivery($order);
        return response()->json($order->makeHidden(['price_table', 'user'])
            ->makeVisible('order_price_table')->toArray());
    }

    public function updateTracking(Request $request)
    {
        // 验证下箱子里面的tracking_no参数是否合法
        $request->validate(
            GeneralParameterValidationParams::validateTrackingNo()['rule'],
            GeneralParameterValidationParams::validateTrackingNo()['message'],
        );

        $tracking = $request->input('tracking_no');
        if (strlen($tracking) < 1) {
            return response()->json(['message' => Helper::trans('bulk-outbound-orders.update-tracking.tracking-required')], 400);
        }

        $order = OutboundOrder::where('user_id', \Auth::user()->id)
            ->where(function ($query) use ($tracking) {
                $query->where('tracking_no', $tracking)
                    ->orWhereHas('boxes', function ($boxQuery) use ($tracking) {
                        $boxQuery->where('tracking_no', $tracking);
                    });
            })
            ->first();

        if (!$order) {
            return response()->json(['message' => Helper::trans('bulk-outbound-orders.update-tracking.order-not-found')], 400);
        }
        $year = date('Y');
        $month = date('m');

        if ($request->hasFile('label_image')) {
            $fileKey = "";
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

            Helper::uploadOss($realPath, $fileKey, $type);

            if ($order->isTransfer()) {
                $matchedBox = $order->boxes->where('tracking_no', $tracking)->first();
                if ($matchedBox) {
                    $matchedBox->label_image_url = $fileKey;
                    $matchedBox->save();
                } else {
                    $order->boxes->first()->label_image_url = $fileKey;
                    $order->boxes->first()->save();
                }
            } else {
                $order->label_image_url = $fileKey;
                $order->save();
            }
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
        $erpName = $request->input('erp_name');
        $erpOrderId = $request->input('erp_order_id');
        $warehouseId = $request->input('warehouse_id');
        $type = $request->input('type');
        $packingSlip = $request->input('packing_slip_base64');
        $orderMeta = $request->json('order_meta');
        $deliveries = $request->json('deliveries');
        $boxes = $request->json('boxes');

        // 验证下箱子里面的tracking_no
        foreach ($boxes as $box) {
            Validator::make(
                $box,
                GeneralParameterValidationParams::validateTrackingNo()['rule'],
                GeneralParameterValidationParams::validateTrackingNo()['message'],
            )->validate();
        }

        if ($type != BulkOutboundOrder::SOURCE_WAYFAIR) {
            return response()->json(['message' => Helper::trans('bulk-outbound-orders.store.unsupported-order-type')], 400);
        }
        $orderSource = $type;

        if (!isset($erpName) || !isset($erpOrderId)) {
            return response()->json(['message' => Helper::trans('bulk-outbound-orders.store.erp-info-required')], 400);
        }

        if (!User::isERPSupported($erpName)) {
            return response()->json(['message' => Helper::trans('bulk-outbound-orders.store.unsupported-erp')], 400);
        }

        if (!$warehouseId || !Warehouse::isSupported($warehouseId)) {
            return response()->json(['message' => Helper::trans('bulk-outbound-orders.store.invalid-warehouse-id')], 400);
        }

        $res = null;

        \DB::transaction(function () use ($erpName, $erpOrderId, $warehouseId, $packingSlip, $orderMeta, $deliveries, $boxes, $orderSource, &$res) {
            try {
                $order = new BulkOutboundOrder();
                $order->erp_name = $erpName;
                $order->erp_order_id = $erpOrderId;

                if (isset($orderMeta['poNumber'])) {
                    $order->sales_order_meta = json_encode(['poNumber' => $orderMeta['poNumber']]);
                }

                $order->warehouse_id = $warehouseId;
                $order->user_id = \Auth::user()->id;
                $order->source = $orderSource;
                $order->order_type = BulkOutboundOrder::sourceToType($order->source);
                $order->save();

                if (count($boxes) > 1) {
                    throw new LogicException(Helper::trans('bulk-outbound-orders.store.only-one-box-supported'));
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
                // 异步确认
                $serviceClass = BTaskOutboundOrdersConfirm::class;
                $service = $serviceClass::makeNew([$order->id], \Illuminate\Support\Facades\Auth::user(), [
                    'search' => [],
                    'concurrency' => $serviceClass::$concurrency,
                ]);
                try {
                    $service->dispatch();
                    $backendTaskId = $service->getModelId();
                    BackendTaskService::markRunning((string)$backendTaskId);
                } catch (\Throwable $exception) {
                    Helper::writeLog(BackendTaskService::$logFile, $exception->getMessage());
                    if (isset($backendTaskId)) {
                        BackendTaskService::unmarkRunning((string)$backendTaskId);
                    }
                    throw new LogicException($exception->getMessage());
                }
                $res = ["orderId" => $order->orderId];
            } catch (\Exception $ex) {
                throw new LogicException(Helper::trans('bulk-outbound-orders.store.creation-failed', ['error' => $ex->getMessage()]));
            }
        });

        return response()->json($res, 200);
    }

    /**
     * 由于现在大宗订单去掉了 delivery 这一层
     * 但是对外接口，响应又需要保持一致， 所以这里做一层中转
     */
    public function reverseDelivery(BulkOutboundOrder $order)
    {
        $items = $order->items->map(function ($item) use ($order) {
            $item->delivery_id = $order->id; /** @phpstan-ignore-line */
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
            'weight_unit' => 'g',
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
        $order->deliveries = $deliveries; /** @phpstan-ignore-line */
        return $order;
    }
}
