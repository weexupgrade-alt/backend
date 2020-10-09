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
use App\Services\ExcelReader\WayfairBulkOutboundOrderReader;
use App\Services\ExcelWriter\BulkOutboundOrderBoxWriter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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

        $orders = $this->chainQueryFromSearch($this->orderQuery(), $search)
            ->select(DB::raw("*,
            (select string_agg(tracking_no, ',') from bulk_outbound_order_delivery_boxes
            left join bulk_outbound_order_deliveries on bulk_outbound_order_deliveries.id = bulk_outbound_order_delivery_boxes.delivery_id
            where bulk_outbound_order_deliveries.order_id = bulk_outbound_orders.id
            and bulk_outbound_orders.is_mws = false
            and bulk_outbound_orders.deleted_at IS NULL
            and bulk_outbound_orders.warehouse_id = {$warehouseId}) as trackings,
            (select string_agg(\"SKU\", ',') from bulk_commodities
            left join bulk_outbound_order_delivery_items on bulk_commodities.id = bulk_outbound_order_delivery_items.commodity_id
            left join bulk_outbound_order_deliveries on bulk_outbound_order_delivery_items.delivery_id = bulk_outbound_order_deliveries.id
            where bulk_outbound_order_deliveries.order_id = bulk_outbound_orders.id
            and bulk_outbound_orders.is_mws = false
            and bulk_outbound_orders.deleted_at IS NULL
            and bulk_outbound_orders.warehouse_id = {$warehouseId}) as skus"))
            ->where('is_mws', false)
            ->where('warehouse_id', $warehouseId)
            ->orderBy('created_at', 'desc')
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
        $order = $this->orderQuery()->with(['deliveries.items.commodity', 'deliveries.boxes.items.commodity'])->find($id);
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
        $order = $this->orderQuery()->find($id);

        $deliveries = $request->json('deliveries');
        $boxes = $request->json('boxes');

        \DB::transaction(function () use ($deliveries, $boxes, $order) {
            $order->deliveries()->delete();

            if ($order->type == BulkOutboundOrder::TYPE_VE || $order->type == BulkOutboundOrder::TYPE_WAYFAIR) {
                $this->createWayfairOrderFromData($order, $boxes);
            } else {
                $this->createOrderFromData($order, $deliveries);
            }
        });

        return $this->response();
    }

    public function create(Request $request)
    {
        $type = $request->input('type');

        if (is_null($type) || !in_array($type, BulkOutboundOrder::supportType())) {
            return $this->response(['types' => BulkOutboundOrder::types(),]);
        }

        return $this->response();
    }

    public function store(Request $request)
    {
        $type = $request->input('type');
        $deliveries = $request->json('deliveries');
        $boxes = $request->json('boxes');

        \DB::transaction(function () use ($deliveries, $boxes, $type) {
            $order = new BulkOutboundOrder();
            $order->user_id = \Auth::user()->id;
            $order->type = $type;
            $order->save();

            if ($order->type == BulkOutboundOrder::TYPE_VE || $order->type == BulkOutboundOrder::TYPE_WAYFAIR) {
                $this->createWayfairOrderFromData($order, $boxes);
            } else {
                $this->createOrderFromData($order, $deliveries);
            }
        });

        return $this->response();
    }

    public function batchStore(Request $request)
    {
        try {
            $orderReader = new WayfairBulkOutboundOrderReader();
            Excel::import($orderReader, $request->file('file'));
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
                if ($order->type == BulkOutboundOrder::TYPE_VE || $order->type == BulkOutboundOrder::TYPE_WAYFAIR) {
                    $order->runEvent('confirm_order');
                } else {
                    if ($order->canAutoSubBox()) {
                        $order->runEvent('confirm2');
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

    protected function createWayfairOrderFromData($order, $boxes)
    {
        // 发货信息
        $delivery = new BulkOutboundOrderDelivery();
        $order->deliveries()->save($delivery);

        foreach ($boxes as $index => $boxData) {
            $items = $boxData['items'];

            // 每个货物的数量都必须大于0
            $itemsCount = collect($items)->every(function ($value, $key) {
                return is_numeric($value['count']) && $value['count'] > 0;
            });

            if (count($items) == 0 || !$itemsCount) {
                throw new LogicException(__("exceptions.item-required-for", [
                    'key' => 'Box' . ($index + 1)
                ]));
            }

            if (!isset($boxData['tracking_no'])) {
                throw new LogicException(__("exceptions.tracking-required-for", [
                    'key' => 'Box' . ($index + 1)
                ]));
            }

            if (!isset($boxData['label_image_url'])) {
                throw new LogicException(__("exceptions.label-required", [
                    'key' => 'Box' . ($index + 1)
                ]));
            }

            // 发货信息中包含的货物
            foreach ($items as $item) {
                $deliveryItem = new BulkOutboundOrderDeliveryItem([
                    'commodity_id' => $item['id'],
                    'count' => $item['count']
                ]);
                $delivery->items()->save($deliveryItem);
            }

            // 发货信息分箱
            $newBox = new BulkOutboundOrderDeliveryBox();
            $newBox->type = 'box';
            $newBox->tracking_no = $boxData['tracking_no'];
            $newBox->label_image_url = $boxData['label_image_url'];

            $delivery->boxes()->save($newBox);

            // 发货信息分箱包含的货物
            foreach ($items as $item) {
                $boxItem = new BulkOutboundOrderDeliveryBoxItem();
                $boxItem->commodity_id = $item['id'];
                $boxItem->count = $item['count'];
                $newBox->items()->save($boxItem);
            }
        }
    }

    protected function createOrderFromData($order, $data)
    {
        foreach ($data as $index => $deliveryData) {
            if (!isset($deliveryData['formData'])) {
                throw new LogicException(__("exceptions.delivery-shipto-error", [
                    'index' => ($index + 1)
                ]));
            }

            $formData = $deliveryData['formData'];
            $addressData = $formData['consigneeAddress'];

            unset($formData['consigneeAddress']);
            $items = $deliveryData['commodities'];

            // 发货信息
            $delivery = new BulkOutboundOrderDelivery($formData);
            $order->deliveries()->save($delivery);

            //检测用户是否有亚马逊账号
            if (\Auth::user()->isMws() && $order->type == BulkOutboundOrder::TYPE_FBA) {
                $params = [];
                require_once(base_path('app/Services/Mws/MarketplaceWebServiceProducts/GetMatchingProductForId.php'));
                $model = new \GetMatchingProductForId();
                foreach ($items as $item) {
                    $bulkCommodity = BulkCommodity::find($item['id']);
                    //检查sku是否属于亚马逊商店
                    try {
                        $getMatchingProductForIdResult =
                            $model->getMatchingProductForId('SellerSKU', $bulkCommodity->SKU);
                        if (isset($getMatchingProductForIdResult['Error'])) {
                            throw new LogicException($getMatchingProductForIdResult['Error']['Message']);
                        }
                    } catch (\Exception $ex) {
                        throw new LogicException($ex->getMessage());
                    }

                    $row['sku']      = $bulkCommodity->SKU;
                    $row['quantity'] = $item['count'];
                    $row['width']    = $bulkCommodity->width;
                    $row['height']   = $bulkCommodity->height;
                    $row['length']   = $bulkCommodity->length;
                    $row['weight']   = $bulkCommodity->weight;
                    $params[]        = $row;
                }

                require_once(base_path('app/Services/Mws/FBAInboundServiceMWS/CreateInboundShipmentPlan.php'));

                $model = new \CreateInboundShipmentPlan();
                try {
                    $shipmentPlan = $model->createShipmentPlan($params);
                    $address      = $shipmentPlan['InboundShipmentPlans']['member']['ShipToAddress'];

                    $addressData['company_name'] = $address['Name'];
                    $addressData['state']        = $address['StateOrProvinceCode'];
                    $addressData['city']         = $address['City'];
                    $addressData['street1']      = $address['AddressLine1'];
                    $addressData['postal_code']  = $address['PostalCode'];

                    // 地址信息
                    if ($delivery->shipTo) {
                        $delivery->shipTo->update($addressData);
                    } else {
                        $deliveryAddress = new OrderAddress($addressData);
                        $delivery->shipTo()->save($deliveryAddress);
                    }
                } catch (\Exception $ex) {
                    throw new LogicException($ex->getMessage());
                }

                //创建shipment
                require_once(base_path('app/Services/Mws/FBAInboundServiceMWS/CreateInboundShipment.php'));

                $model = new \CreateInboundShipment();
                try {
                    $shipment = $model->createInboundShipment($shipmentPlan, $params);
                } catch (\Exception $ex) {
                    throw new LogicException($ex->getMessage());
                }
                $delivery->third_part_order_id = $shipment['CreateInboundShipmentResult']['ShipmentId'];
                $delivery->save();
            } else {
                // 地址信息
                if ($addressData) {
                    if ($delivery->shipTo) {
                        $delivery->shipTo->update($addressData);
                    } else {
                        $deliveryAddress = new OrderAddress($addressData);
                        $delivery->shipTo()->save($deliveryAddress);
                    }
                }

                if (count($items) == 0) {
                    throw new LogicException(__("exceptions.delivery-items-error", [
                        'index' => ($index + 1)
                    ]));
                }

                // 需求货物信息
                foreach ($items as $item) {
                    $deliveryItem = new BulkOutboundOrderDeliveryItem([
                        'commodity_id' => $item['id'],
                        'new_barcode' => $item['newBarcode'] ?? null,
                        'count' => $item['count']
                    ]);

                    $delivery->items()->save($deliveryItem);
                }
            }
        }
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
