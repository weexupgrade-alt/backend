<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\OutboundOrderDeliveryBoxesController\BatchStoreRequest;
use App\Http\Requests\Admin\OutboundOrderDeliveryBoxesController\DeleteAllRequest;
use App\Http\Requests\Admin\OutboundOrderDeliveryBoxesController\GetLabelRequest;
use App\Http\Requests\Admin\OutboundOrderDeliveryBoxesController\GetStoreBoxDataRequest;
use App\Http\Requests\Admin\OutboundOrderDeliveryBoxesController\StoreRequest;
use App\Http\Requests\Admin\OutboundOrderDeliveryBoxesController\UpdateRequest;
use App\Http\Requests\Admin\OutboundOrderDeliveryBoxesController\UploadTrackingRequest;
use App\Http\Requests\Admin\OutboundOrderDeliveryBoxesController\DestroyRequest;
use App\OutboundOrder;
use App\OutboundOrderBox;
use App\OutboundOrderBoxItem;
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

        $boxes = OutboundOrderBox::where('outbound_order_boxes.tracking_no', $tracking_no)
            ->leftjoin('outbound_orders', 'outbound_order_boxes.order_id', '=', 'outbound_orders.id')
            ->where('outbound_orders.state', 'finished')
            ->select("outbound_order_boxes.*")
            ->get();

        if ($tracking_no && $boxes->isEmpty() === false) {
            return $this->response([], Helper::trans('validate.common.duplicate-tracking'), 422);
        }

        $box->tracking_no          = $tracking_no;

        if ($label) {
            // 先保存 tracking_no 变更
            $box->save();

            // label 转存 host 端 自定义物流渠道、卡车渠道 上传 tracking label，前端上传文件提交文件名
            // label 有变化时，进行重命名
            if ($label !== '/' . $box->getRawOriginal('label_image_url')) {
                $label = $box->renameLabelImageUrl($label);
            }
        }

        $box->label_image_url      = $label ?: $box->label_image_url;
        $box->base_shipping_charge = $request->input('base_shipping_charge');
        $box->weight               = $request->input('weight');
        $box->packing_material_id  = $request->input('packing_material_id');
        $box->save();

        return $this->response();
    }

    public function getStoreBoxData(GetStoreBoxDataRequest $request)
    {
        $order = $request->input('order');
        // 先整理箱子数据，随后开始整理箱号
        $returnData = [];
        // 这里 重量，类型，包材，以及产品相同的箱子放在一起，并且计算箱子数量
        $boxes = $order->boxes;
        foreach ($boxes as $box) {
            $hashStr = '';
            $items = $box->items;
            // 这里将需要计算的数据做一个字符串拼接， 相同的字符串进行累加
            $weight = $box->weight;
            $type = $box->type;
            $packing_material_id = $box->packing_material_id;
            foreach ($items as $item) {
                $hashStr .= $item->commodity_id . '|' . $item->count . '|';
            }
            $hashStr .= $weight . '|' . $type . '|' . $packing_material_id . '|' . $hashStr;
            if (isset($returnData[$hashStr])) {
                $returnData[$hashStr]['box_count'] += 1;
                continue;
            }
            $returnData[$hashStr] = [
                'box_id' => $box->id,
                'box_count' => 1,
                'weight' => $weight,
                'type' => $type,
                'packing_material_id' => $packing_material_id,
                'items' => $items,
            ];
        }

        // 在进行返回之前进行箱号的处理
        $returnData = array_values($returnData);
        // 开始整理箱号
        $boxNumber = 1;
        foreach ($returnData as &$box) {
            // 拿取箱子数量
            $boxCount = $box['box_count'];
            $box['box_number'] = $boxNumber . '-' . ($boxNumber + $boxCount - 1);
            // 重置箱号
            $boxNumber += $boxCount;
        }
        return $this->response($returnData);
    }

    /**
     * 批量创建修改箱子
     */
    public function batchStore(BatchStoreRequest $request)
    {
        $order = $request->input('order');
        $boxes = $request->input('boxes');
        // 先将已有箱子以及物品删除
        DB::transaction(function () use ($order, $boxes) {
            $orderBoxes = $order->boxes;
            if (isset($orderBoxes)) {
                foreach ($orderBoxes as $box) {
                    $box->items()->chunkById(1000, function ($items) {
                        foreach ($items as $item) {
                            $item->delete();
                        }
                    });
                    $box->delete();
                }
            }

            // 开始整理新的箱子以及物品
            foreach ($boxes as $box) {
                // 批量创建箱子
                $boxCount = $box['box_count'];
                for ($i = 0; $i < $boxCount; $i++) {
                    // 常规验证， 验证订单是否是单sku类型，这种类型的订单， 每个箱子只能有一个物品
                    $this->validateSubBoxType($order->sub_box_type, $box);

                    $orderBoxes = new OutboundOrderBox([
                        'weight' => $box['weight'],
                        'type' => $box['type'],
                        'packing_material_id' => $box['packing_material_id'],
                    ]);
                    $order->boxes()->save($orderBoxes);

                    foreach ($box['items'] as $itemData) {
                        $item = new OutboundOrderBoxItem([
                            'count' => $itemData['count'],
                            'commodity_id' => $itemData['commodity_id']
                        ]);
                        /** @psalm-suppress InvalidArgument */
                        $orderBoxes->items()->save($item);
                    }
                }
            }
        });

        return $this->response();
    }

    public function store(StoreRequest $request)
    {
        $order = $request->input('order');
        $boxData = $request->json('box');

        $this->validateSubBoxType($order->sub_box_type, $boxData);

        $box = DB::transaction(function () use ($order, $boxData) {
            $box = new OutboundOrderBox([
                'weight' => $boxData['weight'] ?? null,
                'type' => 'box',
                'packing_material_id' => $boxData['packing_material_id'],
            ]);

            $order->boxes()->save($box);

            foreach ($boxData['items'] as $itemData) {
                $item = new OutboundOrderBoxItem([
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

        $box->items()->chunkById(1000, function ($items) {
            foreach ($items as $item) {
                $item->delete();
            }
        });

        foreach ($boxData['items'] as $itemData) {
            $item = new OutboundOrderBoxItem([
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
            DB::transaction(function () use ($box) {
                $box->items()->chunkById(1000, function ($items) {
                    foreach ($items as $item) {
                        $item->delete();
                    }
                });
                $box->delete();
            });
        }

        return $this->response();
    }

    public function destroy(DestroyRequest $request)
    {
        $box = $request->input('box');
        if ($box) {
            if ($box->items()) {
                $box->items()->chunkById(1000, function ($items) {
                    foreach ($items as $item) {
                        $item->delete();
                    }
                });
            }
            $box->delete();
        }

        return $this->response();
    }

    protected function validateSubBoxType($type, $boxData)
    {
        if ($type == 0) {
            if (count($boxData['items']) > 1) {
                throw new LogicException(Helper::trans('outbound-order-delivery-boxes.validate-sub-box-type.single-sku-mode'));
            }
        }
    }
}
