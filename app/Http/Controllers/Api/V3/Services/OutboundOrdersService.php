<?php

namespace App\Http\Controllers\Api\V3\Services;

use App\BackendTask;
use App\BulkOutboundOrder;
use App\Commodity;
use App\Exceptions\ApiV3Exception;
use App\Exceptions\LogicException;
use App\Helper;
use App\Models\WarehouseShippingChannel;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\OutboundOrderDeliveryBox;
use App\PackingMaterial;
use App\Scopes\OutboundOrderTypeScope;
use App\Services\Business\BackendTask\BackendTaskService;
use App\Services\Business\BackendTask\BTaskOutboundOrdersConfirm;
use App\Services\Global\SysLock\SimpleRoughLock;
use App\ShippingChannel;
use App\ShippingOrder;
use App\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;
use Exception;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OutboundOrdersService
{
    protected $baseQuery;

    /**
     * User: Yan
     * DateTime: 2024/12/8
     * @param $request // 请求体参数
     * @throws Exception
     * 查询出库单列表
     */
    protected function dealCommonQueries(Request $request, $createdAtOrder = 'desc'): array
    {
        $warehouseId = $request->inputValueEmptyDefault('warehouseId', Commodity::currentWarehouse());
        $queryMultiOrderId = $request->input('multiOrderIds');
        $multiErpOrderIds = $request->input('multiErpOrderIds');
        $multiBarCodeOrSKU = $request->input('multiBarCodeOrSKU');
        $queryContactName = $request->input('contactName');
        $queryRefNo = $request->input('refNo');
        $orderType = $request->input('orderType');
        $queryChannel = $request->input('shippingChannelKey');
        $queryDateRange = $request->input('createdAtDateRange');
        $currentState = $request->input('currentState');
        $queryTrackingStatus = $request->input('trackingStatus');
        $queryIsMultiOrder = $request->input('isMultiOrder') == 'true' || $request->input('isMultiOrder') == '1';
        $isOutOfStock = $request->input('isOutOfStock') == 'true' || $request->input('isOutOfStock') == '1';
        $isTransport = $request->input('isTransport') == 'true' || $request->input('isTransport') == '1';
        $customChannel = $request->input('custom_channel', null);

        // 精准查询移除时间限制
        $removeTime = false;
        $idIn = [0]; //放一个1占位
        $useIdIn = false;
        /** @psalm-suppress UndefinedClass */
        $this->baseQuery = OutboundOrder::query()
            ->withoutGlobalScope(OutboundOrderTypeScope::class)
            ->where('user_id', Auth::id());
        $ordersQuery = $this->baseQuery
            ->with(['items', 'shipTo', 'shipOrderAddress'])
            ->orderBy('created_at', $createdAtOrder)
            ->orderBy('id', 'desc');

        $ordersQuery->when($isTransport, function ($query) use ($isTransport) {
            return $query->where('is_transport', $isTransport);
        });

        // 如果传递了 customChannel ，则找到关联的 bulk_outbound_order_deliveries 记录，只筛选这些记录的订单
        $ordersQuery->when($customChannel !== null, function ($query) use ($customChannel) {
            return $query->where('custom_channel', $customChannel == 0 ? 0 : 1);
        });

        if ($orderType) {
            $ordersQuery->where('order_type', $orderType);
        }

        $ordersQuery->where('warehouse_id', $warehouseId);

        if ($multiBarCodeOrSKU) {
            $querySkus = explode(',', $multiBarCodeOrSKU);
            $commodities = Commodity::query()->select(['id', 'user_id'])
                ->whereIn('SKU', $querySkus)
                ->orWhereIn('barCode', $querySkus)
                ->get();
            $useIdIn = true;

            if ($commodities->isNotEmpty()) {
                $idIn = array_merge(OutboundOrder::withTrashed()->whereIn('user_id', $commodities->pluck('user_id'))
                    ->where('warehouse_id', $warehouseId)
                    ->whereHas('hasManyItems', function ($query) use ($commodities) {
                        $query->whereIn('commodity_id', $commodities->pluck('id'));
                    })->pluck('id')->toArray(), $idIn);
            }
        }

        if ($queryChannel) {
            $ordersQuery->where('shipping_channel_key', $queryChannel);
        }

        // 订单的 items 中，只要 count 数量相加大于 1，就表示该订单是多订单
        if ($queryIsMultiOrder) {
            $ordersQuery->where('item_count', '>', 1);
        } elseif ($request->has('isMultiOrder')) {
            $ordersQuery->where('item_count', 1);
        }

        if ($queryTrackingStatus) {
            $ordersQuery->where('state', 'finished')
                ->where('delivery_info', $queryTrackingStatus);
        }
        // 默认时间查询范围
        $from = Carbon::now()->subMonths(3)->startOfDay();
        $to = Carbon::now()->endOfDay();
        $startDate = $from->toDateString();
        $endDate = $to->toDateString();

        if ($queryMultiOrderId) {
            $queryOrderIds = explode(',', $queryMultiOrderId);
            // 先提前找出订单，避免复杂的查询；
            /** @psalm-suppress UndefinedClass */
            $idIn = array_merge(OutboundOrder::withTrashed()->where('user_id', Auth::id())
                ->whereIn('orderId', $queryOrderIds)
                ->orWhereIn('tracking_no', $queryOrderIds)
                ->orWhereIn('erp_order_id', $queryOrderIds)
                ->pluck('id')->toArray(), $idIn);

            $idIn = array_merge(OutboundOrderDeliveryBox::whereIn('tracking_no', $queryOrderIds)
                ->pluck('order_id')
                ->toArray(), $idIn);

            $useIdIn = true;
            $removeTime = true;
        }
        if ($multiErpOrderIds) {
            $multiErpOrderIds = explode(',', $multiErpOrderIds);
            /** @psalm-suppress UndefinedClass */
            $idIn = array_merge(OutboundOrder::withTrashed()->where('user_id', Auth::id())
                ->orWhereIn('erp_order_id', $multiErpOrderIds)
                ->pluck('id')->toArray(), $idIn);
            $useIdIn = true;
            $removeTime = true;
        }
        if ($queryRefNo) {
            $queryRefNos = explode(",", $queryRefNo);
            /** @psalm-suppress UndefinedClass */
            $idIn = array_merge(
                OutboundOrder::withTrashed()->where('user_id', Auth::id())
                    ->whereIn('ref_no', $queryRefNos)
                    ->orWhereIn('reference_1', $queryRefNos)
                    ->orWhereIn('reference_2', $queryRefNos)
                    ->pluck('id')
                    ->toArray(),
                $idIn
            );
            $useIdIn = true;

            $removeTime = true;
        }
        if ($queryContactName) {
            $useIdIn = true;
            /** @psalm-suppress UndefinedClass */
            $idIn = array_merge(OutboundOrder::withTrashed()->where('user_id', Auth::id())
                ->whereHas('shipTo', function ($query) use ($queryContactName) {
                    $query->where('contact_name', $queryContactName);
                })->pluck('id')->toArray(), $idIn);
            $removeTime = true;
        }

        if (!$removeTime) {
            if ($queryDateRange) {
                [$startDate, $endDate] = explode(' - ', $queryDateRange);
                $from = Carbon::parse($startDate)->startOfDay();
                $to = Carbon::parse($endDate)->endOfDay();
                if ($from->copy()->endOfDay()->diffInMonths($to) > 3) {
                    throw new ApiV3Exception(Helper::trans('v3.outbound-orders.deal-common-queries.time-range-exceed'));
                }
            }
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

        if ($isOutOfStock === true) {
            $ordersQuery->where('stock_sufficiency', false);
        } elseif ($request->has('isOutOfStock') && $isOutOfStock === false) {
            $ordersQuery->where('stock_sufficiency', true);
        }

        $ordersQuery->when($useIdIn, function ($query) use ($idIn) {
            return $query->whereExists(function ($subQuery) use ($idIn) {
                $subQuery->selectRaw('1')
                    ->from(DB::raw('(VALUES ' . implode(',', array_map(function ($id) {
                            return "($id)";
                    }, $idIn)) . ') AS t(id)'))
                    ->whereColumn('t.id', 'outbound_orders.id');
            });
        });

        $returnParams = [
            'startDate' => $startDate,
            'endDate' => $endDate,
        ];
        return [$ordersQuery, $returnParams, $removeTime];
    }

    /**
     * @throws BindingResolutionException
     * @throws LogicException|Exception
     * 出库单列表
     */
    public function index($request)
    {
        list($ordersQuery) = $this->dealCommonQueries($request);
        $ordersQuery->with(['items.commodity', 'shipTo', 'shipOrderAddress', 'boxes']);

        $pagination = $this->baseQuery->paginate($request->input('limit', 50));
        $orders = $pagination->getCollection();
        foreach ($orders as &$order) {
            // 转化为前端使用的格式
            $order->trackings = $order->trackings(true, 2);
            $order->skus = $order->getCachedSkus(true, 2);

            $references = [];
            $references[] = ["reference_1" => $order->reference_1, "reference_2" => $order->reference_2];
            $order->has_custom_channel = $order->isCustomChannel();
            $order->references = $references;
            if ($order->deleted_at) {
                $order->state = 'deleted';
            }
            unset($order->user);
        }
        return Helper::simplePaginateResponse($pagination->setCollection($orders));
    }

    /**
     * User: Yan
     * DateTime: 2024/12/8
     * @param string|null $orderId //通过id查询订单
     * @param string|null $erpOrderId //通过erpId查询订单
     * 查询出库单详情
     * @throws ApiV3Exception
     */
    public function show(string $orderId = null, string $erpOrderId = null, string $erpName = null)
    {
        if ($orderId === null && $erpOrderId === null) {
            throw new ApiV3Exception(Helper::trans('v3.outbound-orders.show.order-id-required'));
        }
        /** @psalm-suppress UndefinedClass */
        $order = OutboundOrder::query()
            ->withoutGlobalScope(OutboundOrderTypeScope::class)
            ->where('user_id', Auth::id());
        if ($erpOrderId) {
            $order = $order->where('erp_order_id', $erpOrderId);
            if ($erpName) {
                $order = $order->where('erp_name', $erpName);
            }
        } else {
            $order = $order->where('orderId', $orderId);
        }
        $order = $order->withTrashed()->first();
        if (!$order) {
            throw new ApiV3Exception(Helper::trans('v3.outbound-orders.show.order-not-found', ['orderId' => $orderId ?? $erpOrderId]));
        }
        $order->makeHidden(['price_table', 'user']);
        if ($order->order_type == OutboundOrder::TYPE_OUTBOUND_ORDER) {
            // 小包需要的数据
            $order->load(['items.commodity', 'shipTo']);
            $order->getSortDetail();
            if ($order['deleted_at']) {
                $order['state'] = 'deleted';
            }
            return ['data' => ['order' => $order]];
        } else {
            // 换成 BulkOutboundOrder
            $order = BulkOutboundOrder::withTrashed()->find($order->id);
            $order->load([
                'items.newBarcodes',
                'items.commodity.storageItems.box.container',
                'boxes.packingMaterial',
                'shipTo',
            ]);

            // 分页拿取箱子内的 items
            $order->boxesItemsBatch();

            if (isset($order->price_table['items'])) {
                $priceTable = $order->price_table;
                foreach ($priceTable['items'] as $key => $item) {
                    unset($item['base']);
                    unset($item['operation']);
                    $priceTable['items'][$key] = $item;
                }
                $order->price_table = $priceTable;
            }

            $packingMaterials = PackingMaterial::query()->where('currency', $order->currency)->get();
            // 这一步将费用等的数据给计算出来，然后开始清除boxes的数据，boxes的数据在另外接口分页进行返回
            $order = json_encode($order);
            $order = json_decode($order, true);
            // 去除delivery 里面的boxes 的数据量，boxes 相关的所有数据通过另外接口分页返回给前端
            unset($order['boxes']);
            // deleted_at not is null 则 state = deleted
            if ($order['deleted_at']) {
                $order['state'] = 'deleted';
            }
            return ['data' => ['order' => $order], 'meta' => compact('packingMaterials')];
        }
    }

    /**
     * User: Yan
     * DateTime: 2024/12/8
     * @param array $requestParams
     * @param $orderType
     * @throws ApiV3Exception|LogicException
     * 创建出库单
     */
    public function store(array $requestParams, $orderType)
    {
        // 首先要接收 type 参数， 判断是创建小包还是大宗
        if (ShippingOrder::getModelByType($orderType) == OutboundOrder::class) {
            $requestParams['consigneeAddress']['contact_name'] =
                $requestParams['consigneeAddress']['contactName'] ?? '';
            $requestParams['consigneeAddress']['postal_code'] =
                $requestParams['consigneeAddress']['postalCode'] ?? '';
            $addressData = $requestParams['consigneeAddress'];
            $items = $requestParams['items'];
            /** @var User $user */
            /** @psalm-suppress UndefinedClass */
            $user = Auth::user();
            $orderData = [
                'ref_no' => $requestParams['refNo'] ?? '',
                'shop_name' => $requestParams['shopName'] ?? '',
                'package_type' => !empty($requestParams['packageType']) ? $requestParams['packageType'] : null,
                'shipping_channel_key' => $requestParams['shippingChannelKey'],
                'is_sigcon' => $requestParams['isSigcon'] ?? false, // 是否要求签收 dhl: service -> 'DELCON', 'SIGCON'
                'remark' => $requestParams['remark'] ?? '',
                'postal_code' => $addressData['postalCode'],
                'warehouseId' => $requestParams['warehouseId'] ?? Commodity::currentWarehouse(),
                'order_type' => $orderType,
                'erp_order_id' => $requestParams['erpOrderId'] ?? null,
                'erp_name' => $requestParams['erpName'] ?? null,
            ];
            return DB::transaction(function () use ($orderData, $items, $addressData, $orderType) {
                $shippingChannelKey = $orderData['shipping_channel_key'];
                $userId = \auth()->id();
                $warehouseId = $orderData['warehouseId'];
                $shippingChannel = null;

                if (!empty($shippingChannelKey)) {
                    $shippingChannel = ShippingChannel::get(
                        $shippingChannelKey,
                        $userId,
                        $warehouseId,
                        true
                    );

                    if (!$shippingChannel) {
                        throw new ApiV3Exception(
                            __('exceptions.invalid-shipping-channel', ['key' => $shippingChannelKey])
                        );
                    }

                    // 校验仓库是否可用该渠道
                    WarehouseShippingChannel::checkWarehouseBindChannelValid(
                        $warehouseId,
                        $shippingChannel->getAttribute('key')
                    );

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
                    'shipping_channel_meta' => $shippingChannelMeta, /** @phpstan-ignore-line */
                    'order_type' => $orderType,
                    'is_package' =>
                        isset($orderData['package_type']) && $orderData['package_type'] != null
                ]);

                $order = new OutboundOrder($orderData);

                $order->user_id = $userId;
                $order->save();

                $address = new OrderAddress($addressData);
                $order->shipTo()->save($address);

                foreach ($items as $item) {
                    $commodity = Commodity::where('id', $item['id'])->where('user_id', $userId)->first();
                    if (!$commodity) {
                        throw new ApiV3Exception(Helper::trans('v3.outbound-orders.store.commodity-not-exist'));
                    }
                    $orderItem = new OrderItem();
                    $orderItem->commodity_id = $item['id'];
                    $orderItem->count = $item['count'];

                    $order->items()->save($orderItem);
                }
                if ($shippingChannel != null) {
                    $shippingChannel->verifyOrderShippingLimits($order);
                }
                return ['orderId' => $order->orderId];
            });
        } else {
            $warehouseId = $requestParams['warehouseId'];
            $isTransport = $requestParams['isTransport'] ?? false;
            $billThirdParty = $requestParams['billThirdParty'] ?? [];
            $refNo = $requestParams['refNo'] ?? null;
            $formData = $requestParams['formData'] ?? [];
            $boxes = $requestParams['boxes'] ?? [];
            $box = $requestParams['box'] ?? [];
            $packingSlipBase64 = $requestParams['packing_slip_base64'] ?? null;
            $packingSlipUrl = null;
            $year = date('Y');
            $month = date('m');
            if ($packingSlipBase64) {
                $key = "packing-slips/{$year}/{$month}/" . Helper::createUuid();
                $packingSlipUrl = Helper::uploadBase64Image($packingSlipBase64, $key);
            }
            return DB::transaction(function () use (
                $requestParams,
                $packingSlipUrl,
                $boxes,
                $formData,
                $warehouseId,
                $box,
                $billThirdParty,
                $isTransport,
                $refNo,
                $orderType,
            ) {
                $order = new BulkOutboundOrder();

                $order->setBillThirdPartyInOrder($billThirdParty);

                $order->is_transport = $isTransport;
                $order->order_type = $orderType;
                if ($isTransport) {
                    $order->transport_meta = [['boxes' => $boxes]]; // 会根据 transport_meta 这里的信息，来去找到对应的头程箱子：参见： transportEntryBoxes 方法
                }

                $order->warehouse_id = $warehouseId;
                $order->user_id = \auth()->id();
                $order->ref_no = $refNo;
                $order->save();

                if ($order->order_type == BulkOutboundOrder::TYPE_CUSTOMER_LABEL) {
                    $order->createCustomerLabelOrderFromData([
                        'items' => $box['items'],
                        'tracking_no' => $box['tracking_no'],
                        'label_image_base64' => $box['label_image_base64'] ?? null,
                        'package_type' => $box['package_type'] ?? null,
                        'packing_slip_url' => $packingSlipUrl,
                        'reference_1' => $requestParams['reference_1'] ?? null,
                        'erp_name' => $requestParams['erp_name'] ?? null,
                        'erp_order_id' => $requestParams['erp_order_id'] ?? null,
                    ]);
                    $this->backendTaskConfirm($order);
                } elseif ($order->order_type == BulkOutboundOrder::TYPE_BILL_TO_THIRD) {
                    $order->createBillToThirdOrderFromData([
                        'items' => $box['items'],
                        'packing_slip_url' => $packingSlipUrl,
                        'ship_from' => $formData['ship_from'],
                        'ship_to' => $formData['ship_to'],
                        'reference_1' => $formData['reference_1'],
                        'reference_2' => $formData['reference_2'],
                        'shipping_channel_key' => $formData['shipping_channel_key'],
                        'package_type' => $formData['package_type'] ?? null,
                        'erp_name' => $requestParams['erp_name'] ?? null,
                        'erp_order_id' => $requestParams['erp_order_id'] ?? null,
                    ]);
                    $this->backendTaskConfirm($order);
                }
                return ['orderId' => $order->orderId];
            });
        }
    }

    /**
     * User: Yan
     * DateTime: 2024/12/9
     * @param array $orderIds
     * @return void
     * @throws LogicException
     * @throws ApiV3Exception
     * 取消出库单
     */
    public function cancel(array $orderIds)
    {
        DB::transaction(function () use ($orderIds) {
            foreach ($orderIds as $orderId) {
                $order = OutboundOrder::query()->where('orderId', $orderId)->first();
                if (!$order) {
                    throw new ApiV3Exception(Helper::trans('v3.outbound-orders.cancel.order-not-exist', ['orderId' => $orderId]));
                }

                if ($order->isPlatformOrder()) {
                    throw new ApiV3Exception(Helper::trans('outbound-orders.change-state.order-sent-to-platform'));
                }
                $orderToDelete = $order->order_type ==
                OutboundOrder::TYPE_OUTBOUND_ORDER ? $order : BulkOutboundOrder::query()->where('orderId', $orderIds)->first();
                if ($orderToDelete->canDelete()) {
                    $orderToDelete->delete();
                } else {
                    throw new ApiV3Exception(Helper::trans('v3.outbound-orders.cancel.order-cannot-delete'));
                }
            }
        });
    }

    /**
     * User: Yan
     * DateTime: 2024/12/9
     * @param $trackingNo
     * @param $params
     * @return void
     * @throws LogicException|ApiV3Exception 更新Tracking
     */
    public function updateTracking($trackingNo, $params)
    {
        /** @psalm-suppress UndefinedClass */
        $order = OutboundOrder::where('user_id', Auth::id())
            ->where(function ($query) use ($trackingNo) {
                $query->where('tracking_no', $trackingNo)
                    ->orWhereHas('boxes', function ($boxQuery) use ($trackingNo) {
                        $boxQuery->where('tracking_no', $trackingNo);
                    });
            })
            ->first();

        if (!$order) {
            throw new ApiV3Exception(Helper::trans('v3.outbound-orders.update-tracking.order-not-found'));
        }
        $year = date('Y');
        $month = date('m');

        if (isset($params['labelImageFileBase64'])) {
            $extension = Helper::getBase64Extension($params['labelImageFileBase64']);
            $filetype = ['jpg', 'jpeg', 'gif', 'bmp', 'png'];
            $fileKey = '';
            $type = '';
            if ($extension == 'pdf') {
                $fileKey = "label-of-pdfs/{$year}/{$month}/" . Helper::createUuid() . '.' . $extension;
                $type = 'application/pdf';
            }
            if (in_array($extension, $filetype)) {
                $fileKey = "label-of-images/{$year}/{$month}/" . Helper::createUuid() . '.' . $extension;
                $type = 'image/' . $extension;
            }
            if ($fileKey == '' || $type == '') {
                throw new ApiV3Exception(Helper::trans('v3.outbound-orders.update-tracking.invalid-file-type'));
            }
            $labelImageUrl = Helper::uploadOss($params['labelImageFileBase64'], $fileKey, $type);

            if ($order->isTransfer()) {
                $matchedBox = $order->boxes->where('tracking_no', $trackingNo)->first();
                if ($matchedBox) {
                    $matchedBox->label_image_url = $labelImageUrl;
                    $matchedBox->save();
                }
            } else {
                $order->label_image_url = $labelImageUrl;
                $order->save();
            }
        }

        if (isset($params['packingSlipFileBase64'])) {
            $extension = Helper::getBase64Extension($params['packingSlipFileBase64']);
            $fileKey = "packing-slips/{$year}/{$month}/" . Helper::createUuid() . '.' . $extension;
            $filetype = ['jpg', 'jpeg', 'gif', 'bmp', 'png'];
            $type = '';
            if ($extension == 'pdf') {
                $type = 'application/pdf';
            }
            if (in_array($extension, $filetype)) {
                $type = 'image/' . $extension;
            }
            if ($type == '') {
                throw new ApiV3Exception(Helper::trans('v3.outbound-orders-service.update-tracking.unsupported-file-type'));
            }
            $packingSlipUrl = Helper::uploadOss($params['packingSlipFileBase64'], $fileKey, $type);
            $order->packing_slip_url = $packingSlipUrl;
            $order->save();
        }
    }

    /**
     * @param Request $request
     * @param $serviceClass
     * @param array $specificIds
     * @return array
     * @throws ApiV3Exception
     * v3 批量确认出库单
     */
    public function subBatchConfirm(Request $request, $serviceClass, array $specificIds = []): array
    {
        $search = $request->all();  //目前仅仅是为了记录在task中，和实际搜索无关。
        if (count($specificIds) > 0) { //如果是指定了一批ID，那么就直接按它们来生成任务
            // 查询草稿状态的订单
            /** @psalm-suppress UndefinedClass */
            $orders = OutboundOrder::query()->where('user_id', Auth::id())
                ->whereIn('id', $specificIds)
                ->where('state', OutboundOrder::STATE_DRAFT)
                ->get();
        } else {
            $preCheck = $request->input('preCheck', true);
            // 跨页批量确认时按创建时间从早到晚的顺序处理
            $createAtOrder = 'asc';
            list($query, $qParams) = $this->dealCommonQueries($request, $createAtOrder);
            // 限制批量跨页确认的最大订单数量为 $maxTargetsNum
            $query->limit($serviceClass::$maxTargetsNum);
            $query->setEagerLoads([]);

            $serviceClass::validTargetsQuery($query);
            if ($preCheck) { //预检，只是返回可执行的单位的总数
                $totalTargetNum = $query->count();
                if ($totalTargetNum > $serviceClass::$maxTargetsNum) {
                    throw new ApiV3Exception(Helper::trans('outbound-orders.spread-batch-confirm.targets-exceeded', ['total' => $totalTargetNum]));
                }
                return [
                    'totalTargetNum' => $totalTargetNum,
                    'totalTargetNumError' => 0,
                    'specificMsg' => Helper::trans('v3.outbound-orders.batch-confirm.too-many-orders', ['count' => $totalTargetNum]),
                    'taskIds' => [],
                ];
            } else { //放入后台异步任务执行
                $orders = $query->get();
            }
        }
        $total = $orders->count();
        if ($total == 0) {
            throw new ApiV3Exception(Helper::trans('v3.outbound-orders.batch-confirm.order-not-found'));
        }
        $service = DB::transaction(function () use ($orders, $serviceClass, $search) {
            $confirmedOrderIds = [];
            foreach ($orders as $order) {
                try {
                    // 子任务级订单去重机制（基于 Redis SETNX）（子任务去重机制）
                    $typeLock = SimpleRoughLock::TYPE_OUTBOUND_ORDERS_CONFIRM . ':' . $order->id;
                    if (SimpleRoughLock::isLockExists($typeLock)) {
                        continue;
                    }
                    if ($order->isBulkOrder()) {
                        $bulkOrder = BulkOutboundOrder::find($order->id);
                        $bulkOrder->runEvent('confirm');
                    } else {
                        $order->runEvent('confirm');
                    }
                    $confirmedOrderIds[] = $order->id;
                } catch (LogicException) {
                    continue;// 投递前使用 SETNX 判断是否已处理，若存在则跳过
                }
            }
            return $serviceClass::makeNew($confirmedOrderIds, Auth::user(), [
                'search' => $search,
                'concurrency' => $serviceClass::$concurrency,
            ]);
        });

        try {
            $service->dispatch();
            $totalTargetNum = $service->getTotalTargetNum();
            $backendTaskId = $service->getModelId();
            BackendTaskService::markRunning((string)$backendTaskId);
        } catch (\Throwable $exception) {
            Helper::writeLog(BackendTaskService::$logFile, $exception->getMessage());
            if (isset($backendTaskId)) {
                BackendTaskService::unmarkRunning((string)$backendTaskId);
            }
            throw new ApiV3Exception($exception->getMessage());
        }
        $ordersCount = $orders->count();
        $totalTargetNumError = $ordersCount - $totalTargetNum;
        return [
            'totalTargetNum' => $ordersCount,
            'totalTargetNumError' => $totalTargetNumError,
            // 多语言
            'specificMsg' => Helper::trans('v3.outbound-orders-service.sub-batch-confirm.specific-msg', [
                'ordersCount' => $ordersCount,
                'totalTargetNum' => $totalTargetNum,
                'totalTargetNumError' => $totalTargetNumError
            ]),
            'taskIds' => [$backendTaskId],
        ];
    }

    /**
     * @param string $taskId
     * @throws ApiV3Exception 获取批量确认的任务
     * 查询结果返回每个待确认订单以及其执行结果、错误信息等
     * status 为 200 待执行、 300 为 执行中 、 500 为执行成功
     * user_id 为当前登录用户
     * progress_total 为当前任务的总数
     * progress_current 为当前任务的执行进度
     * succeed_num 为当前任务的成功数
     * targets {"2": {"error": "SKU为「tset_E04201」的产品不存在, 请检查后重新上传", "status": 500, "errLine": 157}, "5": {"error": "SKU为「tset_E04201」的产品不存在, 请检查后重新上传", "status": 500, "errLine": 157}}
     * started_at 任务开始时间 ｜ null 未开始
     * ended_at 任务结束时间 ｜ null 未结束
     * created_at 任务创建时间
     */
    public function getBatchConfirmTask(string $taskId)
    {
        $taskInfo = BackendTask::query()
            ->where('id', $taskId)
            ->where('user_id', Auth::id())
            ->where('type', BTaskOutboundOrdersConfirm::TYPE)
            ->select([
                'id',
                'status',
                'user_id',
                'progress_total',
                'progress_current',
                'succeed_num',
                'targets',
                'started_at',
                'ended_at',
                'created_at'
            ])
            ->find($taskId);
        if (!$taskInfo) {
            throw new ApiV3Exception(Helper::trans('v3.outbound-orders.get-batch-confirm-task.task-not-found'));
        }
        $taskInfo = $taskInfo->toArray();
        $taskInfo['created_at'] = Carbon::parse($taskInfo['created_at'])->format('Y-m-d H:i:s');
        return $taskInfo;
    }

    private function backendTaskConfirm($order)
    {
        $serviceClass = BTaskOutboundOrdersConfirm::class;
        $service = $serviceClass::makeNew([$order->id], Auth::user(), [
            'search' => [],
            // 局部修改为上限 => 30 // 这个方法仅用于 v3 的批量订单确认-创建异步确认订单，订单数量只会出现 1 个
            'concurrency' => 30,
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
    }
}
