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
            'shipping_label' => 'required',
            'packing_slip' => 'required',
            'barCode' => 'required',
            'number' => 'integer',
        ]);

        $type = $request->input('type', 'wayfair');
        $tracking = $request->input('tracking', '');

        $shippingLabel = $request->input('shipping_label');
        $packingSlip = $request->input('packing_slip');
        $barCode = $request->input('barCode', '');
        $number = $request->input('number', 1);

        if ($shippingLabel && !starts_with($shippingLabel, 'label/')) {
            return $this->response([], 'ShippingLabel url start with label/', 422);
        }

        if ($packingSlip && !starts_with($packingSlip, 'slip/')) {
            return $this->response([], 'PackingSlip url start with slip/', 422);
        }

        $commodity = BulkCommodity::where('barCode', $barCode)->where('user_id', Auth::user()->id)->first();
        if (!$commodity) {
            throw new LogicException('条码为 ' . $barCode . ' 的商品不存在 请核对');
        }

        $data['item']['commodity_id'] = $commodity->id;
        $data['item']['count'] = $number;
        $data['box']['tracking_no'] = $tracking;
        $data['box']['label_url'] = $shippingLabel;
        $data['delivery']['packing_slip_url'] = $packingSlip;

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
