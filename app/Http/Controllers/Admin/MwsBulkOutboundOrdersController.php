<?php
/**
 * Created by PhpStorm.
 * User: lihao
 * Date: 2018/2/19
 * Time: 下午9:40
 */


namespace App\Http\Controllers\Admin;

use App\BulkOutboundOrder;
use App\Exceptions\LogicException;
use App\Exceptions\UserStatementException;
use App\Helper;
use App\Traits\ImagesToPdf;
use Illuminate\Http\Request;

class MwsBulkOutboundOrdersController extends BaseController
{
    use ImagesToPdf;

    public function index(Request $request)
    {
        $search = $request->input('search');
        $orders = $this->chainQueryFromSearch(BulkOutboundOrder::query(), $search)
            ->with('deliveries.boxes')
            ->with('deliveries.items.commodity')
            ->where('is_mws', true)
            ->orderByRaw("
             CASE state
                WHEN 'waiting_for_sub_box' THEN 1
                WHEN 'waiting_for_tracking' THEN 2
                WHEN 'waiting_for_ship' THEN 3
                WHEN 'uncharged' THEN 4
                ELSE 5
            END, created_at desc")->paginate(20);

        return view('admin.bulk.mws.outbound-orders.index', [
            'orders' => $orders,
            'search' => $search
        ]);
    }

    public function editTracking($id)
    {
        $order = BulkOutboundOrder::find($id);
        return view('admin.bulk.mws.outbound-orders.show', ['order' => $order]);
    }

    public function show($id)
    {
        $order = BulkOutboundOrder::find($id);
        return view('admin.bulk.mws.outbound-orders.show', ['order' => $order]);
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

    public function update($id, Request $request)
    {
        $order = BulkOutboundOrder::find($id);
        $tray_count = $request->input('tray_count');
        $pallet_height = $request->input('pallet_height');

        $order->meta = array_merge($order->meta ?? [], [
            'tray_count' => $tray_count,
            'pallet_height' =>$pallet_height,
            'is_stacked' => $request->has('is_stacked') ? true : false
        ]);
        $order->save();

        return back()->with('message', '保存成功');
    }

    public function edit($id)
    {
        $order = BulkOutboundOrder::find($id);

        return view('admin.bulk.mws.outbound-orders.edit', ['order' => $order]);
    }

    public function getLabel($id)
    {
        $order = BulkOutboundOrder::find($id);
        try {
            $order->getLabel();
        } catch (LogicException $e) {
            Helper::flashMessage($e->getMessage(), 'danger');
            return back();
        }

        return back()->with('message', '获取完成');
    }

    public function changeState($id, Request $request)
    {
        $order = BulkOutboundOrder::find($id);
        $message = null;

        $eventName = $request->input('event');

        if ($eventName == 'confirm-tracking') {
            foreach ($order->deliveries as $deliveryIndex => $delivery) {
                $channel = $delivery->shipping_channel_key;
                foreach ($delivery->boxes as $boxIndex => $box) {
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
                $order->charge();

                require_once(base_path('app/Services/Mws/FBAInboundServiceMWS/PutTransportContent.php'));
                $model = new \PutTransportContent($order->user_id);

                $deliveries = $order->deliveries()->get();
                $trackingIds = [];
                foreach ($deliveries as $key => $delivery) {
                    //获取trackingIds
                    $boxes = $delivery->boxes;
                    foreach ($boxes as $box) {
                        $tracking = $box->tracking_no;
                        $trackingIds[] = $tracking;
                    }


                    //向亚马逊发送入库货件的运输信息
                    $model->putTransportContent($delivery->shipment_id, $delivery->is_partnered, $delivery->shipment_type, $delivery->shipping_channel_key, $trackingIds, $delivery);

                    //获取shipment信息
                    require_once(base_path('app/Services/Mws/FBAInboundServiceMWS/ListInboundShipments.php'));
                    $model                                    = new \ListInboundShipments($order->user_id);
                    $shipment  = $model->listInboundShipments($delivery->shipment_id);
                    $params['shipmentName']                   = $shipment['ShipmentData']['member']['ShipmentName'];
                    $params['destinationFulfillmentCenterId'] = $shipment['ShipmentData']['member']['DestinationFulfillmentCenterId'];

                    //获取shipmentItems
                    require_once(base_path('app/Services/Mws/FBAInboundServiceMWS/ListInboundShipmentItems.php'));
                    $model                                    = new \ListInboundShipmentItems($order->user_id);
                    $items                                    = $model->listInboundShipmentItems($delivery->shipment_id);
                    $params['shipmentStatus']                 = 'SHIPPED';
                    $params['shipmentId']                     = $delivery->shipment_id;
                    $params['SellerSKU']                      = $items['ItemData']['member']['SellerSKU'];
                    $params['QuantityShipped']                = $items['ItemData']['member']['QuantityShipped'];

                    //更新shipment状态
                    require_once(base_path('app/Services/Mws/FBAInboundServiceMWS/UpdateInboundShipment.php'));
                    $model = new \UpdateInboundShipment($order->user_id);
                    $model->updateInboundShipment($params);
                }
            } catch (LogicException $e) {
                Helper::flashMessage($e->getMessage(), 'danger');
                return back();
            } catch (UserStatementException $e) {
                // 余额不足 进入未扣费状态
                if ($order->canRunEvent('deduce_failed')) {
                    $order->runEvent('deduce_failed');
                }

                Helper::flashMessage($e->getMessage(), 'danger');
                return back();
            }

            $message = '扣费成功';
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

        return redirect()->route('admin.mws-bulk-outbound-orders.index')->with('message', '分箱成功');
    }
}
