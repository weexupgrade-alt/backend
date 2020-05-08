<?php

namespace App\Http\Controllers\Admin;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\UserBill;
use App\Helper;
use App\WxUser;
use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use App\Services\WeChatService;
use App\Services\Charge\Manager\ChargeManager;
use App\Traits\ImagesToPdf;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;

class BulkOutboundOrdersController extends BaseController
{
    use ImagesToPdf;

    public function index(Request $request)
    {
        $search = $request->input('search');
        $warehouseId = $request->input('warehouseId', BulkCommodity::currentWarehouse());

        $query = $this->chainQueryFromSearch(BulkOutboundOrder::query(), $search)
            ->with('deliveries.boxes')
            ->with('deliveries.items.commodity')
            ->where('warehouse_id', $warehouseId)
            ->where('is_mws', false);

        $orders = $query->orderByRaw("
             CASE state
                WHEN 'waiting_for_sub_box' THEN 1
                WHEN 'waiting_for_tracking' THEN 2
                WHEN 'waiting_for_ship' THEN 3
                WHEN 'uncharged' THEN 4
                ELSE 5
            END, created_at desc")
            ->paginate(20);
        return view('admin.bulk.outbound-orders.index', [
            'orders' => $orders,
            'search' => $search,
            'warehouseId' => $warehouseId,
        ]);
    }

    public function editTracking($id)
    {
        $order = BulkOutboundOrder::find($id);
        return view('admin.bulk.outbound-orders.show', ['order' => $order]);
    }

    public function createAddtionPrice($id)
    {
        $order = BulkOutboundOrder::find($id);
        return view('admin.bulk.outbound-orders.create-addtion-price', ['order' => $order]);
    }

    public function storeAddtionPrice($id, Request $request)
    {
        $order = BulkOutboundOrder::find($id);

        $chargeName = $request->input('charge_name');
        $addtionName = $request->input('name');
        $addtionPrice = $request->input('price');
        $addtionRemark = $request->input('remark');

        $order->storeAddtionPrice($chargeName, $addtionName, $addtionPrice, $addtionRemark);
        return back()->with('message', '保存成功');
    }

    public function destroyAddtionPrice($id, Request $request)
    {
        $order = BulkOutboundOrder::find($id);

        $chargeName = $request->input('charge_name');
        $addtionName = $request->input('name');

        $order->destroyAddtionPrice($chargeName, $addtionName);
        return back()->with('message', '保存成功');
    }

    public function show($id)
    {
        $order = BulkOutboundOrder::find($id);
        return view('admin.bulk.outbound-orders.show', ['order' => $order]);
    }

    public function getLabels($id)
    {
        $order = BulkOutboundOrder::find($id);
        $imageUrls = [];

        foreach ($order->deliveries as $delivery) {
            foreach ($delivery->boxes as $box) {
                if ($box->isAutoUpsLabel()) {
                    $imageUrls[] = $box->upsLabelUrl();
                }
            }
        }

        if (empty($imageUrls)) {
            return response('无可打印的Label');
        }

        $file = $this->imagesToPdf($imageUrls);

        return redirect('/labels-dir/' . basename($file));
    }

    public function printPickList($id)
    {
        $order = BulkOutboundOrder::find($id);

        if (!$order->canPrintBatch()) {
            throw new \Exception("订单状态错误{$order->state}, 无法查看拣货单.");
        }

        $commodities = $order->commodityStorages();

        return view('admin.bulk.outbound-orders.pick-list', ['order' => $order, 'commodities' => $commodities]);
    }

    public function printSubBoxList($id)
    {
        $order = BulkOutboundOrder::find($id);

        if (!$order->canPrintSubBox()) {
            throw new \Exception("订单状态错误{$order->state}, 无法查看分箱单.");
        }

        $boxes = $order->boxCommodityStorages();

        return view('admin.bulk.outbound-orders.subbox-list', ['order' => $order, 'boxes' => $boxes]);
    }

    public function update($id, Request $request)
    {
        $order = BulkOutboundOrder::find($id);
        $tray_count = $request->input('tray_count');

        $order->meta = array_merge($order->meta ?? [], ['tray_count' => $tray_count]);
        $order->save();

        return back()->with('message', '保存成功');
    }

    public function edit($id)
    {
        $order = BulkOutboundOrder::find($id);
        return view('admin.bulk.outbound-orders.edit', ['order' => $order]);
    }

    public function getLabel($id)
    {
        $order = BulkOutboundOrder::find($id);
        try {
            $order->getLabel();
            $order->auto_label = 1;
            $order->save();
        } catch (LogicException $e) {
            Helper::flashMessage($e->getMessage(), 'danger');
            return back();
        }

        return back()->with('message', '获取完成');
    }

    public function changeState($id, Request $request)
    {
        $order   = BulkOutboundOrder::find($id);
        $message = null;

        $eventName = $request->input('event');

        if ($eventName == 'confirm-tracking') {
            foreach ($order->deliveries as $deliveryIndex => $delivery) {
                $channel = $delivery->shipping_channel_key;
                foreach ($delivery->boxes()->orderBy('id', 'asc')->get() as $boxIndex => $box) {
                    // 没填Tracking
                    if (is_null($box->tracking_no)) {
                        if ($channel == 'truck' && $boxIndex != 0) {
                        } else {
                            $message = '发货信息' . ($deliveryIndex + 1) . '中的第' . ($boxIndex + 1) . '箱无Tracking信息，请补充';
                            Helper::flashMessage($message, 'danger');
                            return back();
                        }
                    }
                }
            }
            $order->runEvent('confirm_tracking');
            $message = '确认成功';
        }

        if ($eventName == 'confirm-ship') {
            try {
                if ($order->type == BulkOutboundOrder::TYPE_FBA && $order->user->isMws()) {
                    require_once(base_path('app/Services/Mws/FBAInboundServiceMWS/PutTransportContent.php'));
                    $model = new \PutTransportContent($order->user_id);
                    $deliveries = $order->deliveries()->get();
                    $trackingIds = [];
                    foreach ($deliveries as $key => $delivery) {
                        //获取trackingIds
                        $boxes = $delivery->boxes;

                        foreach ($boxes as $box) {
                            $tracking      = $box->tracking_no;
                            $trackingIds[] = $tracking;
                        }

                        switch ($delivery->shipping_channel_key) {
                            case 'ups':
                                $carrierName = 'UNITED_PARCEL_SERVICE_INC';
                                break;
                            case 'fedex':
                                $carrierName = 'FEDERAL_EXPRESS_CORP';
                                break;
                            default:
                                $carrierName = 'OTHER';
                        }
                        //向亚马逊发送入库货件的运输信息
                        $model->putTransportContent($delivery->third_part_order_id, $delivery->is_partnered, $delivery->shipment_type, $carrierName, $trackingIds, $delivery);

                        //获取shipment信息
                        require_once(base_path('app/Services/Mws/FBAInboundServiceMWS/ListInboundShipments.php'));
                        $model = new \ListInboundShipments($order->user_id);
                        $shipment = $model->listInboundShipments($delivery->third_part_order_id);
                        $params['shipmentName'] = $shipment['ShipmentData']['member']['ShipmentName'];
                        $params['destinationFulfillmentCenterId'] = $shipment['ShipmentData']['member']['DestinationFulfillmentCenterId'];

                        //获取shipmentItems
                        require_once(base_path('app/Services/Mws/FBAInboundServiceMWS/ListInboundShipmentItems.php'));
                        $model = new \ListInboundShipmentItems($order->user_id);
                        $items = $model->listInboundShipmentItems($delivery->third_part_order_id);
                        $params['shipmentStatus'] = 'SHIPPED';
                        $params['shipmentId'] = $delivery->third_part_order_id;
                        $params['SellerSKU'] = $items['ItemData']['member']['SellerSKU'];
                        $params['QuantityShipped'] = $items['ItemData']['member']['QuantityShipped'];

                        //更新shipment状态
                        require_once(base_path('app/Services/Mws/FBAInboundServiceMWS/UpdateInboundShipment.php'));
                        $model = new \UpdateInboundShipment($order->user_id);
                        $model->updateInboundShipment($params);
                    }
                }

                $order->charge();
            } catch (LogicException $e) {
                Helper::flashMessage($e->getMessage(), 'danger');
                return back();
            } catch (UserStatementException | Exception $e) {
                //余额不足 进入未扣费状态
                if ($order->canRunEvent('deduce_failed')) {
                    $order->runEvent('deduce_failed');
                }

                Helper::flashMessage($e->getMessage(), 'danger');
                return back();
            }

            $message = '添加待扣费队列成功';
        }

        try {
            $wxUser = WxUser::where('user_id', $order->user_id)->first();

            if ($wxUser) {
                $wechatService = new WeChatService();
                //查找订单商品 出库数量 及库存数
                $deliveries = $order->deliveries()->get();
                $product = '';
                $count = '';
                $storage = '';
                foreach ($deliveries as $delivery) {
                    foreach ($delivery->items()->get() as $item) {
                        $bulkCommodity = BulkCommodity::find($item->commodity_id);
                        $product .= $bulkCommodity->declareChineseName . ",";
                        $count .= $item->count . ",";
                        $storage .= $bulkCommodity->storageCountByWarehouseId($order->warehouse_id) . ",";
                    }
                }

                $params = [
                    "first" => ["value" => '你的商品已出库成功。'],
                    "keyword1" => ["value" => Carbon::now()->toDateTimeString()],
                    "keyword2" => ["value" => $order->user->username],
                    "keyword3" => ['value' => rtrim($product, ',')],
                    "keyword4" => ["value" => rtrim($count, ',')],
                    "keyword5" => ["value" => rtrim($storage, ',')],
                    'remark' => ["value" => '']
                ];

                $templateId = config('weixin.template.outbound_order_notice');
                $wechatService->sendTpl($templateId, $params, $wxUser->openid);
            }
        } catch (\Exception $exception) {
            Helper::custom_logs('send_error', "Bulk:" . $exception->getMessage());
        }

        return back()->with('message', $message);
    }

    public function subBox($id)
    {
        $order = BulkOutboundOrder::find($id);

        foreach ($order->deliveries as $index => $delivery) {
            try {
                $delivery->subBoxFulfilled();
            } catch (LogicException $exception) {
                $message = '发货信息' . ($index + 1) . '中的' . $exception->getMessage() . '请修改分箱信息';
                Helper::flashMessage($message, 'danger');
                return back();
            }
        }

        $order->runEvent('sub_box');

        return redirect()->route('admin.bulk-outbound-orders.index')->with('message', '分箱成功');
    }

    public function destroy($id)
    {
        $order = BulkOutboundOrder::find($id);
        $order->delete();
        Helper::flashMessage('订单作废成功');
        return back();
    }
}
