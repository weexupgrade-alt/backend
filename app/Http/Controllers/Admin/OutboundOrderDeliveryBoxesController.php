<?php

namespace App\Http\Controllers\Admin;

use App\BulkOutboundOrder;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Controller;
use App\OutboundOrder;
use App\OutboundOrderDeliveryBox;
use App\OutboundOrderDeliveryBoxItem;
use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use App\User;
use Illuminate\Http\Request;

class OutboundOrderDeliveryBoxesController extends Controller
{
    public function getLabel($id)
    {
        $box = OutboundOrderDeliveryBox::find($id);
        $box->getLabel();

        return $this->response();
    }


    public function uploadTracking($id, Request $request)
    {
        // 验证下 tracking_no 是否合法
        $request->validate(
            GeneralParameterValidationParams::$validateTrackingNo['rule'],
            GeneralParameterValidationParams::$validateTrackingNo['message'],
        );
        $box = OutboundOrderDeliveryBox::find($id);

        $tracking_no = Helper::removeBlank($request->input('tracking_no'));
        $label       = $request->input('label_image_url');
        // labels/OdGR8b76BPZqr3FA36MI1j5nj4SpMFSsjsfW7VJl.pdf

        $boxes = OutboundOrderDeliveryBox::where('outbound_order_delivery_boxes.tracking_no', $tracking_no)
            ->leftjoin('outbound_orders', 'outbound_order_delivery_boxes.order_id', '=', 'outbound_orders.id')
            ->where('outbound_orders.state', 'finished')
            ->select("outbound_order_delivery_boxes.*")
            ->get();

        if ($tracking_no && $boxes->isEmpty() === false) {
            return $this->response([], 'Duplicate tracking are used', 422);
        }

        $box->tracking_no          = $tracking_no;
        $box->label_image_url      = $label ?: $box->label_image_url;
        $box->base_shipping_charge = $request->input('base_shipping_charge');
        $box->weight               = $request->input('weight');
        $box->packing_material_id  = $request->input('packing_material_id');
        $box->save();

        return $this->response();
    }

    public function store(Request $request)
    {
        $orderId = $request->input('order_id');

        $order = OutboundOrder::find($orderId);
        if (!$order) {
            return $this->response([], '不存在的大宗订单', 422);
        }

        $user = User::find($order->user_id);
        if ($user->isLimited()) {
            return $this->response([], '该用户还有欠费账单，无法分箱', 422);
        }

        $boxData = $request->json('box');

        $this->validateBoxData($boxData);
        $this->validateSubBoxType($order->sub_box_type, $boxData);

        $box = \DB::transaction(function () use ($order, $boxData) {
            $box = new OutboundOrderDeliveryBox([
                'weight' => $boxData['weight'] ?? null,
                'type' => 'box',
                'packing_material_id' => $boxData['packing_material_id'],
            ]);

            $order->boxes()->save($box);

            foreach ($boxData['items'] as $itemData) {
                $item = new OutboundOrderDeliveryBoxItem([
                    'count' => $itemData['count'],
                    'commodity_id' => $itemData['commodity_id']
                ]);
                /** @psalm-suppress InvalidArgument */
                $box->items()->save($item);
            }

            return $box;
        });

        return $this->response($box);
    }

    public function update($id, Request $request)
    {
        $orderId = $request->input('order_id');
        $order = OutboundOrder::find($orderId);

        $boxData = $request->json('box');
        $this->validateBoxData($boxData);
        $this->validateSubBoxType($order->sub_box_type, $boxData);

        $box = OutboundOrderDeliveryBox::find($boxData['id']);

        $box->update([
            'weight' => $boxData['weight'],
            'type' => $boxData['type'],
            'packing_material_id' => $boxData['packing_material_id'],
        ]);

        $box->items()->each(function ($item) {
            $item->delete();
        });

        foreach ($boxData['items'] as $itemData) {
            $item = new OutboundOrderDeliveryBoxItem([
                'count' => $itemData['count'],
                'commodity_id' => $itemData['commodity_id']
            ]);
            /** @psalm-suppress InvalidArgument */
            $box->items()->save($item);
        }

        return $this->response();
    }

    public function deleteAllBox(Request $request, $id)
    {
        $order = OutboundOrder::find($id);

        if (!$order) {
            throw new LogicException('找不到订单');
        }

        if ($order->isSmallOrder()){
            throw new LogicException('一件代发订单不能删除箱子');
        }

        $boxes = $order->boxes;
        foreach ($boxes as $box) {
            $box->items()->each(function ($item) {
                $item->delete();
            });
            $box->delete();
        }

        return $this->response();
    }

    public function destroy($id)
    {
        $box = OutboundOrderDeliveryBox::find($id);
        if ($box) {
            if ($box->items()) { /** @phpstan-ignore-line */
                $box->items()->each(function ($item) {
                    $item->delete();
                });
            }
            $box->delete();
        }

        return $this->response();
    }

    protected function validateBoxData($boxData)
    {
        if (count($boxData['items']) == 0) {
            throw new LogicException('请选择箱内商品');
        }

        if (isset($boxData['weight']) && $boxData['weight'] < 1) {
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
