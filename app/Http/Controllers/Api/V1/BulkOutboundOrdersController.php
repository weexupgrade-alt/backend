<?php

namespace App\Http\Controllers\Api\V1;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\BulkOutboundOrderDeliveryBoxItem;
use App\BulkOutboundOrderDeliveryItem;
use App\Exceptions\LogicException;
use Illuminate\Http\Request;
use Auth;
use Mockery\Exception;

class BulkOutboundOrdersController extends ApiController
{
    public function store(Request $request)
    {
        $this->validate($request, [
            'tracking' => 'required',
            'shipping_label' => 'required|mimes:jpeg,bmp,png',
            'packing_slip' => 'required|mimes:jpeg,bmp,png',
            'barCode' => 'required',
            'number' => 'integer',
        ]);

        $type = $request->get('type', 'wayfair');
        $tracking = $request->get('tracking', '');

        $shipping_label = $request->shipping_label->store('label', 'qiniu');
        $packing_slip = $request->packing_slip->store('slip', 'qiniu');
        $barCode = $request->get('barCode', '');
        $number = $request->get('number', 1);

        $commodity = BulkCommodity::where('barCode', $barCode)->where('user_id', Auth::user()->id)->first();
        if (!$commodity) {
            throw new LogicException('条码为 ' . $barCode . ' 的商品不存在 请核对');
        }

        $data['item']['commodity_id'] = $commodity->id;
        $data['item']['count'] = $number;
        $data['box']['tracking_no'] = $tracking;
        $data['box']['label_url'] = $shipping_label;
        $data['delivery']['packing_slip_url'] = $packing_slip;

        $res = null;
        \DB::transaction(function () use ($data, $type) {
            try {
                $order = new BulkOutboundOrder();
                $order->user_id = Auth::user()->id;
                $order->type = $type;
                $order->save();
                $this->createOrderFromData($order, $data);
                $order->runEvent('confirm_order');
            } catch (Exception $exception) {
                throw new LogicException('创建失败:' . $exception->getMessage());
            }
        });

        return response()->json(['message' => '创建成功'], 200);
    }


    protected function createOrderFromData($order, $data)
    {
        $delivery = new BulkOutboundOrderDelivery();
        $delivery->packing_slip_url = $data['delivery']['packing_slip_url'];
        $order->deliveries()->save($delivery);

        // 需求货物信息
        $deliveryItem = new BulkOutboundOrderDeliveryItem([
            'commodity_id' => $data['item']['commodity_id'],
            'new_barcode' => $data['item']['newBarcode'] ?? null,
            'count' => $data['item']['count']
        ]);

        $delivery->items()->save($deliveryItem);

        //创建Box
        $box = new BulkOutboundOrderDeliveryBox();
        $box->type = 'box';
        $box->tracking_no = $data['box']['tracking_no'];
        $box->label_image_url = $data['box']['label_url'];

        $delivery->boxes()->save($box);

        $boxItem = new BulkOutboundOrderDeliveryBoxItem();
        $boxItem->commodity_id = $data['item']['commodity_id'];
        $boxItem->count = $data['item']['count'];
        $box->items()->save($boxItem);
    }
}
