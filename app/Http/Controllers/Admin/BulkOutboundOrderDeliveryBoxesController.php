<?php

namespace App\Http\Controllers\Admin;

use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\BulkOutboundOrderDeliveryBoxItem;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Controller;
use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use App\User;
use Illuminate\Http\Request;

class BulkOutboundOrderDeliveryBoxesController extends Controller
{
    public function getLabel($id)
    {
        $box = BulkOutboundOrderDeliveryBox::find($id);
        $box->getLabel();

        return $this->response();
    }

    public function editTracking($id)
    {
        $box = BulkOutboundOrderDeliveryBox::find($id);

        return $this->response($box);
    }

    public function uploadTracking($id, Request $request)
    {
        // 验证下 tracking_no 是否合法
        $request->validate(
            GeneralParameterValidationParams::$validateTrackingNo['rule'],
            GeneralParameterValidationParams::$validateTrackingNo['message'],
        );
        $box = BulkOutboundOrderDeliveryBox::find($id);

        $tracking_no = Helper::removeBlank($request->input('tracking_no'));
        $label       = $request->input('label_image_url');
        // labels/OdGR8b76BPZqr3FA36MI1j5nj4SpMFSsjsfW7VJl.pdf

        $boxes = BulkOutboundOrderDeliveryBox::where('bulk_outbound_order_delivery_boxes.tracking_no', $tracking_no)
            ->leftjoin('bulk_outbound_order_deliveries', 'bulk_outbound_order_delivery_boxes.delivery_id', '=', 'bulk_outbound_order_deliveries.id')
            ->leftjoin('bulk_outbound_orders', 'bulk_outbound_order_deliveries.order_id', '=', 'bulk_outbound_orders.id')
            ->where('bulk_outbound_orders.state', 'finished')
            ->select("bulk_outbound_order_delivery_boxes.*")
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
        $deliveryId = $request->input('delivery_id');

        $delivery = BulkOutboundOrderDelivery::find($deliveryId);
        $order = BulkOutboundOrder::query()->without([
            'deliveries'
        ])->where("id", $delivery->order_id)->first();
        if (!$delivery || !$order) {
            return $this->response([], '不存在的大宗订单', 422);
        }

        $user = User::find($order->user_id);
        if ($user->isLimited()) {
            return $this->response([], '该用户还有欠费账单，无法分箱', 422);
        }

        $boxData = $request->json('box');

        $this->validateBoxData($boxData);
        $this->validateSubBoxType($delivery->sub_box_type, $boxData);

        $box = \DB::transaction(function () use ($delivery, $boxData) {
            $box = new BulkOutboundOrderDeliveryBox([
                'weight' => $boxData['weight'] ?? null,
                'type' => 'box',
                'packing_material_id' => $boxData['packing_material_id'],
            ]);

            $delivery->boxes()->save($box);

            foreach ($boxData['items'] as $itemData) {
                $item = new BulkOutboundOrderDeliveryBoxItem([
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
            /** @psalm-suppress InvalidArgument */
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
        if ($box) {
            if ($box->items()) { /** @phpstan-ignore-line */
                $box->items()->delete();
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
