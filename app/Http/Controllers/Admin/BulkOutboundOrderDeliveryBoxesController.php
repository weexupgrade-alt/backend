<?php

namespace App\Http\Controllers\Admin;

use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\BulkOutboundOrderDeliveryBoxItem;
use App\Exceptions\LogicException;
use App\Helper;
use App\MessageHelper;
use App\User;
use App\UserBill;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Log;
use Qiniu\Auth;

class BulkOutboundOrderDeliveryBoxesController extends Controller
{
    public function editTracking($id)
    {
        $box = BulkOutboundOrderDeliveryBox::find($id);

        return $this->response($box);
    }

    public function uploadTracking($id, Request $request)
    {
        $box = BulkOutboundOrderDeliveryBox::find($id);

        $box->tracking_no = $request->input('tracking_no');
        $box->base_shipping_charge = $request->input('base_shipping_charge');
        $box->weight = $request->input('weight');

        $label = $request->input('label_image_url');
        // labels/OdGR8b76BPZqr3FA36MI1j5nj4SpMFSsjsfW7VJl.pdf
        if ($label) {
            $box->label_image_url = $label;
        }

        $box->packing_material_id = $request->input('packing_material_id');
        $box->save();

        return $this->response();
    }

    public function create(Request $request)
    {
        $order_id = $request->input('order_id');
        $order = BulkOutboundOrder::query()->with(['deliveries.items.commodity', 'deliveries.boxes.items.commodity'])->find($order_id);

        return $this->response($order);
    }

    public function store(Request $request)
    {
        $delivery_id = $request->input('delivery_id');
        $delivery = BulkOutboundOrderDelivery::find($delivery_id);

        $boxData = $request->json('box');

        $this->validateBoxData($boxData);
        $this->validateSubBoxType($delivery->sub_box_type, $boxData);

        $box = \DB::transaction(function () use ($delivery, $boxData) {
            $box = new BulkOutboundOrderDeliveryBox([
                'weight' => $boxData['weight'],
                'type' => $boxData['type'],
                'packing_material_id' => $boxData['packing_material_id'],
            ]);

            $delivery->boxes()->save($box);

            foreach ($boxData['items'] as $itemData) {
                $item = new BulkOutboundOrderDeliveryBoxItem([
                    'count' => $itemData['count'],
                    'commodity_id' => $itemData['commodity_id']
                ]);

                $box->items()->save($item);
            }

            return $box;
        });

        return $this->response($box);
    }

    public function update($id, Request $request)
    {
        $delivery_id = $request->input('delivery_id');
        $delivery = BulkOutboundOrderDelivery::find($delivery_id);

        $boxData = $request->json('box');
        $this->validateBoxData($boxData);
        $this->validateSubBoxType($delivery->sub_box_type, $boxData);

        $box = BulkOutboundOrderDeliveryBox::find($boxData['id']);

        if ($box->delivery_id != $delivery->id) {
            throw new LogicException('Delivery参数错误');
        }

        $box->update([
            'weight' => $boxData['weight'],
            'type' => $boxData['type'],
            'packing_material_id' => $boxData['packing_material_id'],
        ]);

        $box->items()->delete();

        foreach ($boxData['items'] as $itemData) {
            $item = new BulkOutboundOrderDeliveryBoxItem([
                'count' => $itemData['count'],
                'commodity_id' => $itemData['commodity_id']
            ]);

            $box->items()->save($item);
        }

        return $this->response();
    }

    public function deleteAllBox(Request $request, $id)
    {
        $delivery = BulkOutboundOrderDelivery::find($id);

        if (!$delivery) {
            throw new LogicException('Delivery参数错误');
        }

        $boxes = $delivery->boxes;
        foreach ($boxes as $box) {
            $box->items()->delete();
            $box->delete();
        }

        return $this->response();
    }

    public function destroy($id)
    {
        $box = BulkOutboundOrderDeliveryBox::find($id);
        if ($box && $box->items()) {
            $box->items()->delete();
        }
        $box->delete();

        return $this->response();
    }

    protected function validateBoxData($boxData)
    {
        if (count($boxData['items']) == 0) {
            throw new LogicException('请选择箱内商品');
        }

        if ($boxData['weight'] < 1) {
            throw new LogicException('请填写正确的箱子重量');
        }
    }

    protected function validateSubBoxType($type, $boxData)
    {
        if ($type == 0) {
            if (count($boxData['items']) > 1) {
                throw new LogicException('该订单分箱为单sku模式');
            }
        }
    }
}
