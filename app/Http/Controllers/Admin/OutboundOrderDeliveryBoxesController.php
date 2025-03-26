<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\OutboundOrderDeliveryBoxesController\DeleteAllRequest;
use App\Http\Requests\Admin\OutboundOrderDeliveryBoxesController\GetLabelRequest;
use App\Http\Requests\Admin\OutboundOrderDeliveryBoxesController\StoreRequest;
use App\Http\Requests\Admin\OutboundOrderDeliveryBoxesController\UpdateRequest;
use App\Http\Requests\Admin\OutboundOrderDeliveryBoxesController\UploadTrackingRequest;
use App\Http\Requests\Admin\OutboundOrderDeliveryBoxesController\DestroyRequest;
use App\OutboundOrder;
use App\OutboundOrderDeliveryBox;
use App\OutboundOrderDeliveryBoxItem;
use App\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OutboundOrderDeliveryBoxesController extends Controller
{
    public function getLabel(GetLabelRequest $request)
    {
        $box = $request->input('box');
        $box->getLabel();

        return $this->response();
    }


    /**
     * @param UploadTrackingRequest $request
     * @return \Illuminate\Http\JsonResponse
     * 在批量中转订单，发货环节，有上传跟踪号,,添加费用的功能 会调用这个接口
     */
    public function uploadTracking(UploadTrackingRequest $request)
    {
        $box = $request->input('box');

        $tracking_no = Helper::removeBlank($request->input('tracking_no'));
        $label       = $request->input('label_image_url');
        // labels/OdGR8b76BPZqr3FA36MI1j5nj4SpMFSsjsfW7VJl.pdf

        $boxes = OutboundOrderDeliveryBox::where('outbound_order_boxes.tracking_no', $tracking_no)
            ->leftjoin('outbound_orders', 'outbound_order_boxes.order_id', '=', 'outbound_orders.id')
            ->where('outbound_orders.state', 'finished')
            ->select("outbound_order_boxes.*")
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

    public function store(StoreRequest $request)
    {
        $order = $request->input('order');
        $boxData = $request->json('box');

        $this->validateSubBoxType($order->sub_box_type, $boxData);

        $box = DB::transaction(function () use ($order, $boxData) {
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

    public function update(UpdateRequest $request)
    {
        $order = $request->input('order');

        $boxData = $request->json('box');
        $this->validateSubBoxType($order->sub_box_type, $boxData);

        $box = $request->input('box');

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

    public function deleteAllBox(DeleteAllRequest $request)
    {
        $order = $request->input('order');

        $boxes = $order->boxes;
        foreach ($boxes as $box) {
            $box->items()->each(function ($item) {
                $item->delete();
            });
            $box->delete();
        }

        return $this->response();
    }

    public function destroy(DestroyRequest $request)
    {
        $box = $request->input('box');
        if ($box) {
            if ($box->items()) {
                $box->items()->each(function ($item) {
                    $item->delete();
                });
            }
            $box->delete();
        }

        return $this->response();
    }

    /**
     * @param $boxData
     * @return void
     * @throws LogicException
     * @deprecated
     */
    protected function validateBoxData($boxData)
    {
        \App\Helper::deprecatedLog('validateBoxData');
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
