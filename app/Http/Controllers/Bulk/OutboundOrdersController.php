<?php

namespace App\Http\Controllers\Bulk;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\BulkOutboundOrderDeliveryBoxItem;
use App\BulkOutboundOrderDeliveryItem;
use App\PackingMaterial;
use App\Exceptions\UserStatementException;
use App\Exceptions\LogicException;
use Exception;
use App\Helper;
use App\Http\Controllers\Traits\ChainQuerySearch;
use App\OrderAddress;
use App\Services\ExcelReader\BulkOutboundOrderHomedepotReader;
use App\Services\ExcelReader\BulkOutboundOrderOverstockReader;
use App\Services\ExcelReader\BulkOutboundOrderWayfairReader;
use App\Services\ExcelReader\MutipleSheetReader;
use App\Services\ExcelWriter\BulkOutboundOrderBoxWriter;
use App\Services\ExcelWriter\BulkOutboundOrderWriter;
use Illuminate\Http\Request;
use Carbon\Carbon;
use Excel;
use DB;

class OutboundOrdersController extends BaseController
{
    use ChainQuerySearch;

    protected function orderQuery()
    {
        return BulkOutboundOrder::query()->where('user_id', \Auth::user()->id);
    }

    protected function findOrder($id): BulkOutboundOrder
    {
        return $this->orderQuery()->find($id);
    }

    public function index(Request $request)
    {
        $search = $request->all();
        $warehouseId = $request->input('warehouseId', BulkCommodity::currentWarehouse());
        $queryDateRange = $request->input('queryDateRange');

        $exportExcel = $request->input('exportExcel', false);
        $ids = $request->input('ids', null);

        $query = $this->chainQueryFromSearch($this->orderQuery(), $search)
            ->select(DB::raw("*,
            (select string_agg(tracking_no, ',') from bulk_outbound_order_delivery_boxes
            left join bulk_outbound_order_deliveries on bulk_outbound_order_deliveries.id = bulk_outbound_order_delivery_boxes.delivery_id
            where bulk_outbound_order_deliveries.order_id = bulk_outbound_orders.id
            and bulk_outbound_orders.is_mws = false
            and bulk_outbound_orders.deleted_at IS NULL) as trackings,
            (select string_agg(\"SKU\", ',') from bulk_commodities
            left join bulk_outbound_order_delivery_items on bulk_commodities.id = bulk_outbound_order_delivery_items.commodity_id
            left join bulk_outbound_order_deliveries on bulk_outbound_order_delivery_items.delivery_id = bulk_outbound_order_deliveries.id
            where bulk_outbound_order_deliveries.order_id = bulk_outbound_orders.id
            and bulk_outbound_orders.is_mws = false
            and bulk_outbound_orders.deleted_at IS NULL) as skus"))
            // ,
            // (select string_agg(\"reference_1\", ',') from bulk_outbound_order_deliveries
            // left join bulk_outbound_orders on bulk_outbound_orders.id = bulk_outbound_order_deliveries.order_id
            // where bulk_outbound_order_deliveries.order_id = bulk_outbound_orders.id
            // and bulk_outbound_orders.is_mws = false
            // and bulk_outbound_orders.deleted_at IS NULL) as references"))
            ->where('is_mws', false);

        if (!$exportExcel || ($exportExcel && !$ids)) {
            $query->where('warehouse_id', $warehouseId);
        }

        if ($queryDateRange) {
            list($startDate, $endDate) = explode(' - ', $queryDateRange);
            $from = Carbon::parse($startDate)->startOfDay();
            $to = Carbon::parse($endDate)->endOfDay();

            $query->whereBetween('created_at', [$from, $to]);
        }

        if ($exportExcel) {
            if ($ids) {
                $query->whereIn('id', explode(',', $ids));
            }

            return (new BulkOutboundOrderWriter($query->get(), \Auth::user()->id . '大宗订单列表.csv'))->download();
        }

        $orders = $query->orderBy('created_at', 'desc')
            ->paginate(request('perPage', 20));

        if ($orders->isNotEmpty()) {
            $collect = $orders->getCollection()->map(function ($order, $key) {
                $order = $order->makeHidden([
                    'price_table',
                    'state_table',
                    'addtion_price_table',
                    'deliveries',
                    'user'
                ]);
                $order->trackings = $order->trackings(true, 2, true, $order->trackings);
                $order->skus = $order->trackings(true, 2, true, $order->skus);
                return $order;
            });
            $orders->setCollection($collect);
        }

        return $this->response($orders);
    }

    public function remarkEdit($id)
    {
        $order = $this->orderQuery()->find($id);
        return $this->response(['order' => $order]);
    }

    public function remarkSave(Request $request, $id)
    {
        $order = $this->orderQuery()->find($id);
        $remark = $request->input('remark');

        $order->remark = $remark;
        $order->save();

        return $this->response();
    }

    public function show($id)
    {
        $order = $this->orderQuery()->find($id);

        $order->load([
            'deliveries.items.storageItems.box.container',
            'deliveries.items.commodity.storageItems.box.container',
            'deliveries.boxes.items.commodity',
            'deliveries.boxes.packingMaterial',
            'deliveries.shipTo',
        ]);

        $order->deliveries->each(function ($delivery) use ($order) {
            $delivery->current_order = $order;

            $delivery->boxes->each(function ($box) use ($order, $delivery) {
                $box->current_order = $order;
                $box->current_delivery = $delivery;
            });
        });

        if (isset($order->price_table['items'])) {
            $priceTable = $order->price_table;
            foreach ($priceTable['items'] as $key => $item) {
                unset($item['base']);
                unset($item['operation']);
                $priceTable['items'][$key] = $item;
            }
            $order->price_table = $priceTable;
        }

        $packingMaterials = PackingMaterial::all();
        return $this->response(['data' => ['order' => $order], 'meta' => compact('packingMaterials')]);
    }

    public function edit($id)
    {
        $order = $this->orderQuery()
            ->with('deliveries.items.commodity')
            ->with('deliveries.shipTo')
            ->with('deliveries.boxes')
            ->find($id);
        return $this->response(['order' => $order]);
    }

    public function destroy($id)
    {
        $order = $this->orderQuery()->find($id);
        $order->delete();

        return $this->response();
    }

    public function update($id, Request $request)
    {
        $isTransport = $request->input('isTransport', false);
        $billThirdParty = $request->json('billThirdParty', []);

        $deliveries = $request->json('deliveries', []);
        $boxes = $request->json('boxes');

        $order = $this->orderQuery()->find($id);

        if ($order->state != BulkOutboundOrder::STATE_DRAFT) {
            throw new LogicException("State draft required.");
        }

        \DB::transaction(function () use ($order, $deliveries, $boxes, $billThirdParty, $isTransport) {
            $order->setBillThirdPartyInOrder($billThirdParty);

            $order->is_transport = $isTransport;
            $order->transport_meta = $isTransport ? $deliveries : null;

            $order->save();

            $order->deliveries()->delete();

            if ($order->type == BulkOutboundOrder::TYPE_VE || $order->type == BulkOutboundOrder::TYPE_WAYFAIR) {
                $order->createWayfairOrderFromData($boxes, null, $deliveries);
            } else if ($order->type == BulkOutboundOrder::TYPE_HOMEDEPOT || $order->type == BulkOutboundOrder::TYPE_OVERSTOCK) {
                $order->createHomedepotOrderFromData($deliveries);
            } else {
                $order->createOrderFromData($deliveries, $order->is_transport);
            }
        });

        return $this->response();
    }

    public function create(Request $request)
    {
        $type = $request->input('type');

        if (is_null($type) || !in_array($type, BulkOutboundOrder::supportOrderTypes())) {
            return $this->response(['types' => BulkOutboundOrder::types(),]);
        }

        return $this->response();
    }

    public function store(Request $request)
    {
        $warehouseId = $request->input('warehouseId', BulkCommodity::currentWarehouse());
        $type = $request->input('type');
        $isTransport = $request->input('isTransport', false);
        $billThirdParty = $request->json('billThirdParty', []);

        $deliveries = $request->json('deliveries');
        $boxes = $request->json('boxes');

        if (is_null($type) || !in_array($type, BulkOutboundOrder::supportOrderTypes())) {
            throw new LogicException("Unknown order type.");
        }

        \DB::transaction(function () use ($warehouseId, $deliveries, $boxes, $type, $billThirdParty, $isTransport) {
            $order = new BulkOutboundOrder();

            $order->setBillThirdPartyInOrder($billThirdParty);

            $order->is_transport = $isTransport;

            if ($isTransport) {
                $order->transport_meta = $deliveries;
            }

            $order->warehouse_id = $warehouseId;
            $order->user_id = \Auth::user()->id;
            $order->type = $type;
            $order->save();

            if ($order->type == BulkOutboundOrder::TYPE_VE || $order->type == BulkOutboundOrder::TYPE_WAYFAIR) {
                $order->createWayfairOrderFromData($boxes, null, []);
            } else if ($order->type == BulkOutboundOrder::TYPE_HOMEDEPOT || $order->type == BulkOutboundOrder::TYPE_OVERSTOCK) {
                $order->createHomedepotOrderFromData($deliveries);
            } else {
                $order->createOrderFromData($deliveries, $isTransport);
            }
        });

        return $this->response();
    }

    public function batchStore(Request $request)
    {
        $type = $request->input('type');

        try {
            if ($type == BulkOutboundOrder::TYPE_WAYFAIR) {
                $orderReader = new BulkOutboundOrderWayfairReader();
            } else if ($type == BulkOutboundOrder::TYPE_HOMEDEPOT) {
                $orderReader = new BulkOutboundOrderHomedepotReader();
            } else if ($type == BulkOutboundOrder::TYPE_OVERSTOCK) {
                $orderReader = new BulkOutboundOrderOverstockReader();
            } else {
                throw new LogicException("Unknown order type.");
            }
            $sheetsReader = new MutipleSheetReader($orderReader);
            Excel::import($sheetsReader, $request->file('file'));
            $count = $orderReader->getRowCount();
        } catch (\Exception $e) {
            throw new LogicException($e->getMessage());
        }

        return $this->response([], '成功上传' . $count . '条订单信息');
    }

    public function changeState($id, Request $request)
    {
        /** @var BulkOutboundOrder $order */
        $order   = $this->findOrder($id);
        $message = null;

        $eventName = $request->input('event');

        try {
            if ($eventName == 'confirm') {
                if (in_array($order->type, BulkOutboundOrder::confirmToShipStates())) {
                    $order->runEvent('waiting_for_ship_confirm');
                } else if ($order->canTransport()) {
                    $order->runEvent('waiting_for_packing_slip_confirm');
                } else {
                    if ($order->noAutoSubBox()) {
                        $order->runEvent('no_sub_box_confirm');
                    } else {
                        $order->runEvent('confirm');
                    }
                }

                $message = '确认成功';
            }

            if ($eventName == 'confirm-sub-box') {
                $order->runEvent('confirm_sub_box');
                $message = '确认成功';
            }

            if ($eventName == 'confirm-packing-slip') {
                $order->checkPackingSlip();
                $order->runEvent('confirm_packing_slip');

                return $this->response(['redirect' => url('bulk.outbound-orders.index')]);
            }

            if ($eventName == 'revert-sub-box') {
                $order->runEvent('revert_sub_box');
                $message = '已请求重新分箱';
            }
        } catch (UserStatementException | LogicException | Exception $e) {
            return $this->response([], $e->getMessage(), 400);
        }

        return $this->response([], $message);
    }

    public function uploadPackingSlip($id)
    {
        $order = $this->findOrder($id);

        //获取箱唛
        if ($order->type == BulkOutboundOrder::TYPE_FBA && \Auth::user()->isMws()) {
            $deliveries = $order->deliveries()->get();

            require_once(base_path('app/Services/Mws/FBAInboundServiceMWS/GetPackageLabels.php'));
            $model = new \GetPackageLabels();

            foreach ($deliveries as $key => $delivery) {
                $shipmentId = $delivery->third_part_order_id;
                $model->getPackageLabels($shipmentId, 1);
            }
        }

        return $this->response(['order' => $order]);
    }

    public function getPackingSlip($id)
    {
        $delivery = BulkOutboundOrderDelivery::find($id);
        $res_filepath = storage_path('/labels/');

        $res_filepath = $res_filepath . \Auth::user()->id . "_" . $delivery->third_part_order_id . ".zip";

        $file_basename = basename($res_filepath);

        $file_filesize = filesize($res_filepath);
        $file = fopen($res_filepath, "r");
        Header("Content-type: application/octet-stream");
        Header("Accept-Ranges: bytes");
        Header("Accept-Length: " . $file_filesize);
        Header("Content-Disposition: attachment; filename=" . $file_basename);
        echo fread($file, $file_filesize);
    }

    public function exportSubBoxes($id)
    {
        $order = BulkOutboundOrder::find($id);

        $data = [];
        foreach ($order->boxes as $key => $box) {
            foreach ($box->items as $k => $item) {
                if ($k == 0) {
                    $packingMaterial = $box->packingMaterial;
                    $row['boxId'] = $key + 1;
                    $row['weight'] = $box->weight;
                    $row['tracking'] = $box->tracking_no;
                    $row['length'] = !empty($packingMaterial) ? $packingMaterial->length : '';
                    $row['width'] = !empty($packingMaterial) ? $packingMaterial->width : '';
                    $row['height'] = !empty($packingMaterial) ? $packingMaterial->height : '';
                } else {
                    $row['boxId'] = '';
                    $row['weight'] = '';
                    $row['tracking'] = '';
                }

                $row['barCode'] = $item->commodity->barCode;
                $row['SKU'] = $item->commodity->SKU;
                $row['count'] = $item->count;

                $data[] = $row;
            }
        }

        return (new BulkOutboundOrderBoxWriter($data, $order->orderId . '分箱结果.csv'))->download();
    }
}
