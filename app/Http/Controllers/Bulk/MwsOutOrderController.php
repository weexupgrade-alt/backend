<?php

/**
 * Created by PhpStorm.
 * User: lihao
 * Date: 2018/2/6
 * Time: 上午9:22
 */

namespace App\Http\Controllers\Bulk;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;

use App\BulkOutboundOrderDeliveryBox;
use App\BulkOutboundOrderDeliveryBoxItem;
use App\BulkOutboundOrderDeliveryItem;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Traits\ChainQuerySearch;
use App\OrderAddress;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use PayPal\Api\Order;

class MwsOutOrderController extends BaseController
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
        $search = $request->input('search');
        $orders = $this->chainQueryFromSearch($this->orderQuery(), $search)->where('is_mws', true)->orderBy('created_at', 'desc')->paginate(20);
        return view('bulk.outbound-orders.mws.index', [
            'orders' => $orders,
            'search' => $search
        ]);
    }


    public function create(Request $request)
    {
        $type = 'fba';
        //        if (is_null($type)) {
        //            return view('bulk.mws-outbound-orders.mws.create', ['types' => BulkOutboundOrder::types(),]);
        //        }

        return view('bulk.outbound-orders.mws.' . $type);
    }


    /**
     * 创建FBA订单
     *
     * @param Request $request
     */
    public function createInboundShipmentPlan(Request $request)
    {
        $inputs = $request->input();

        $params = [];
        foreach ($inputs['sku'] as $key => $val) {
            $row['sku']      = $val;
            $row['quantity'] = $inputs['number'][$key];
            $params[]        = $row;
        }


        require_once(base_path('app/Services/Mws/FBAInboundServiceMWS/CreateInboundShipmentPlan.php'));

        $model        = new \CreateInboundShipmentPlan();
        $shipmentPlan = $model->createShipmentPlan($params);
        //创建shipment
        require_once(base_path('app/Services/Mws/FBAInboundServiceMWS/CreateInboundShipment.php'));

        $model    = new \CreateInboundShipment();
        $shipment = $model->createInboundShipment($shipmentPlan, $params);

        return back()->with('message', '创建FBA订单成功');
    }


    public function listOrder()
    {
        require_once(base_path('app/Services/Mws/FBAInboundServiceMWS/ListInboundShipments.php'));
        $model = new \ListInboundShipments(Auth::user()->id);
        $res   = $model->listInboundShipments(0);
        $data  = $res['ShipmentData'];

        return view('bulk.outbound-orders.mws.order-list', compact('data'));
    }

    public function show($id)
    {
        $order = $this->orderQuery()->with(['deliveries.items.commodity', 'deliveries.boxes.items.commodity'])->find($id);
        return view('bulk.outbound-orders.mws.show', [
            'order' => $order
        ]);
    }


    protected function cancelInboundShipment($shipmentId)
    {
        require_once(base_path('app/Services/Mws/FBAInboundServiceMWS/ListInboundShipments.php'));
        $model                                    = new \ListInboundShipments(Auth::user()->id);
        $shipment  = $model->listInboundShipments($shipmentId);
        $params['shipmentName']                   = $shipment['ShipmentData']['member']['ShipmentName'];
        $params['destinationFulfillmentCenterId'] = $shipment['ShipmentData']['member']['DestinationFulfillmentCenterId'];

        require_once(base_path('app/Services/Mws/FBAInboundServiceMWS/ListInboundShipmentItems.php'));
        $model                                    = new \ListInboundShipmentItems(Auth::user()->id);
        $items                                    = $model->listInboundShipmentItems($shipmentId);


        $params['shipmentStatus']                 = 'CANCELLED';
        $params['shipmentId']                     = $shipmentId;
        $params['SellerSKU']                      = $items['ItemData']['member']['SellerSKU'];
        $params['QuantityShipped']                = $items['ItemData']['member']['QuantityShipped'];

        require_once(base_path('app/Services/Mws/FBAInboundServiceMWS/UpdateInboundShipment.php'));
        $model = new \UpdateInboundShipment(Auth::user()->id);
        $model->updateInboundShipment($params);

        //return back()->with('message', '取消成功');
    }

    protected function ListInboundShipmentsByNextToken($nextToken)
    {
        require_once(base_path('app/Services/Mws/FBAInboundServiceMWS/ListInboundShipmentsByNextToken.php'));

        $model = new \ListInboundShipmentsByNextToken();
        $data  = [];
        $res   = $model->listInboundShipmentsByNextToken($nextToken);
        if (isset($res['ListInboundShipmentsResult'])) {
            $data[] = $res['ListInboundShipmentsResult']['ShipmentData'];
            if ($res['ListInboundShipmentsResult']['NextToken']) {
                $res = $this->ListInboundShipmentsByNextToken($res['ListInboundShipmentsResult']['NextToken']);
            }
        }

        return $data;
    }


    public function store(Request $request)
    {
        $type = $request->input('type');
        $deliveries = $request->json('deliveries');
        \DB::transaction(function () use ($deliveries, $type) {
            //获取sku创建InboundShipment

            $order = new BulkOutboundOrder();
            $order->user_id = \Auth::user()->id;
            $order->type = $type;
            $order->is_mws = true;
            $order->save();

            if ($order->type == BulkOutboundOrder::TYPE_VE) {
                $this->createVeOrderFromData($order, $deliveries);
            } else {
                $this->createOrderFromData($order, $deliveries);
            }
        });
    }


    protected function createVeOrderFromData($order, $data)
    {
        foreach ($data as $index => $deliveryData) {
            $items = $deliveryData['commodities'];

            if (count($items) == 0) {
                throw new LogicException('发货信息' . ($index + 1) . '未填写货物信息');
            }

            $delivery = new BulkOutboundOrderDelivery();
            $delivery->packing_slip_url = $deliveryData['formData']['packing_slip_url'];
            $order->deliveries()->save($delivery);

            // 需求货物信息
            foreach ($items as $item) {
                $deliveryItem = new BulkOutboundOrderDeliveryItem([
                    'commodity_id' => $item['id'],
                    'new_barcode' => $item['newBarcode'] ?? null,
                    'count' => $item['count']
                ]);

                $delivery->items()->save($deliveryItem);
            }

            //创建Box
            $box = new BulkOutboundOrderDeliveryBox();
            $box->type = 'box';
            $box->tracking_no = $deliveryData['formData']['tracking_no'];
            $box->label_image_url = $deliveryData['formData']['label_url'];

            $delivery->boxes()->save($box);

            foreach ($items as $item) {
                $boxItem = new BulkOutboundOrderDeliveryBoxItem();
                $boxItem->commodity_id = $item['id'];
                $boxItem->count = $item['count'];
                $box->items()->save($boxItem);
            }
        }
    }

    protected function createOrderFromData($order, $data)
    {
        foreach ($data as $index => $deliveryData) {
            if (!isset($deliveryData['formData'])) {
                throw new LogicException('发货信息' . ($index + 1) . '未填写表单信息');
            }

            $formData = $deliveryData['formData'];
            if (!isset($formData['shipment_type'])) {
                throw new LogicException('发货信息' . ($index + 1) . '未选择货件的类型');
            }

            $addressData = $formData['consigneeAddress'];
            unset($formData['consigneeAddress']);
            $items = $deliveryData['commodities'];

            // 发货信息
            $delivery = new BulkOutboundOrderDelivery($formData);
            $order->deliveries()->save($delivery);

            // 地址信息
            if ($delivery->shipTo) {
                $delivery->shipTo->update($addressData);
            } else {
                $deliveryAddress = new OrderAddress($addressData);
                $delivery->shipTo()->save($deliveryAddress);
            }


            if (count($items) == 0) {
                throw new LogicException('发货信息' . ($index + 1) . '未填写货物信息');
            }

            // 需求货物信息
            $params = [];
            require_once(base_path('app/Services/Mws/MarketplaceWebServiceProducts/GetMatchingProductForId.php'));
            $model = new \GetMatchingProductForId();
            foreach ($items as $item) {
                $deliveryItem = new BulkOutboundOrderDeliveryItem([
                    'commodity_id' => $item['id'],
                    'new_barcode' => $item['newBarcode'] ?? null,
                    'count' => $item['count']
                ]);

                $delivery->items()->save($deliveryItem);
                $commodity = BulkCommodity::find($item['id']);
                //检查sku是否属于亚马逊商店
                $getMatchingProductForIdResult = $model->getMatchingProductForId('SellerSKU', $commodity->SKU);
                if (isset($getMatchingProductForIdResult['Error'])) {
                    throw new LogicException($getMatchingProductForIdResult['Error']['Message']);
                }

                $row['sku']      = $commodity->SKU;
                $row['quantity'] = $item['count'];
                $row['width']    = $commodity->width;
                $row['height']    = $commodity->height;
                $row['length']    = $commodity->length;
                $row['weight']    = $commodity->weight;
                $params[]        = $row;
            }

            require_once(base_path('app/Services/Mws/FBAInboundServiceMWS/CreateInboundShipmentPlan.php'));

            $model        = new \CreateInboundShipmentPlan();
            $shipmentPlan = $model->createShipmentPlan($params);

            //创建shipment
            require_once(base_path('app/Services/Mws/FBAInboundServiceMWS/CreateInboundShipment.php'));
            $model    = new \CreateInboundShipment();
            $shipment = $model->createInboundShipment($shipmentPlan, $params);
            $delivery->shipment_id = $shipment['CreateInboundShipmentResult']['ShipmentId'];
            $delivery->save();

            //            //PutTransportContent
            //            if(!isset($formData['is_partnered'])){
            //                require_once(base_path('app/Services/Mws/FBAInboundServiceMWS/PutTransportContent.php'));
            //                $model = new \PutTransportContent();
            //                $model->putTransportContent($delivery->shipment_id, false, 'LTL', 'DHL_EXPRESS_USA_INC', '12345678');
            //            }
        }
    }

    public function edit($id)
    {
        $order = $this->orderQuery()->with('deliveries.items.commodity')->with('deliveries.shipTo')->with('deliveries.boxes')->find($id);
        return view('bulk.outbound-orders.mws.edit', [
            'order' => $order
        ]);
    }


    public function update($id, Request $request)
    {
        $order = $this->orderQuery()->find($id);
        $order->deliveries()->delete();
        $deliveries = $request->json('deliveries');

        \DB::transaction(function () use ($deliveries, $order) {
            if ($order->type == BulkOutboundOrder::TYPE_VE) {
                $this->createVeOrderFromData($order, $deliveries);
            } else {
                $this->createOrderFromData($order, $deliveries);
            }
        });
    }

    public function destroy($id)
    {
        $order = $this->orderQuery()->find($id);
        $deliveries = $order->deliveries()->get();
        foreach ($deliveries as $item) {
            $this->cancelInboundShipment($item->shipment_id);
        }
        $order->delete();
        Helper::flashMessage('订单作废成功');
        return back();
    }


    public function changeState($id, Request $request)
    {
        /** @var BulkOutboundOrder $order */
        $order = $this->findOrder($id);
        $message = null;

        $eventName = $request->input('event');

        if ($eventName == 'confirm') {
            if ($order->type == BulkOutboundOrder::TYPE_VE) {
                $order->runEvent('confirm_order');
            } else {
                $order->runEvent('confirm');
            }
            $message = '确认成功';
        }

        if ($eventName == 'confirm-sub-box') {
            $order->runEvent('confirm_sub_box');
            $message = '确认成功';
        }

        if ($eventName == 'confirm-packing-slip') {
            try {
                $order->checkPackingSlip();
            } catch (LogicException $exception) {
                Helper::flashMessage($exception->getMessage(), 'danger');
                return back();
            }

            $order->runEvent('confirm_packing_slip');
            $message = '确认成功';

            return redirect()->route('bulk.mws-outbound-orders.index')->with('message', $message);
        }

        if ($eventName == 'revert-sub-box') {
            $order->runEvent('revert_sub_box');
            $message = '已请求重新分箱';
        }

        return back()->with('message', $message);
    }

    public function uploadPackingSlip($id)
    {
        $order = $this->findOrder($id);

        //获取箱唛
        $deliveries = $order->deliveries()->get();

        require_once(base_path('app/Services/Mws/FBAInboundServiceMWS/GetPackageLabels.php'));
        $model =  new \GetPackageLabels();

        foreach ($deliveries as $key => $delivery) {
            $shipmentId = $delivery->shipment_id;
            $model->getPackageLabels($shipmentId, 1);
        }
        return view('bulk.outbound-orders.mws.upload-packing-slip', [
            'order' => $order
        ]);
    }

    public function getPackingSlip($id)
    {
        $delivery = BulkOutboundOrderDelivery::find($id);
        $resFilePath = storage_path('/labels/');

        $resFilePath = $resFilePath . \Auth::user()->id . "_" . $delivery->shipment_id . ".zip";

        $fileBasename = basename($resFilePath);

        $fileFilesize = filesize($resFilePath);
        $file = fopen($resFilePath, "r");
        Header("Content-type: application/octet-stream");
        Header("Accept-Ranges: bytes");
        Header("Accept-Length: " . $fileFilesize);
        Header("Content-Disposition: attachment; filename=" . $fileBasename);
        echo fread($file, $fileFilesize);
    }

    //预计费用
    public function estimateTransport($id)
    {
        $order = $this->orderQuery()->find($id);
        $delivery = $order->deliveries()->get();
        foreach ($delivery as $item) {
            if ($item->is_partnered) {
                require_once(base_path('app/Services/Mws/FBAInboundServiceMWS/EstimateTransport.php'));
                $model =  new \EstimateTransport();
                $model->estimateTransport($item->shipment_id);
            }
        }
    }

    // 订单列表
    public function orders()
    {
        require_once(base_path('app/Services/Mws/MarketplaceWebServiceOrders/ListOrders.php'));
        $model = new \ListOrders();
        $res = $model->listOrders();
        $orders = $res['ListOrdersResult']['Orders'];

        //print_r($orders);exit;
        return view('bulk.outbound-orders.mws.orders', [
            'orders' => $orders
        ]);
    }
}
