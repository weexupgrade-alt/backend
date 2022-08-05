<?php

namespace App\Http\Controllers\Bulk;

use App\BulkOutboundOrder;
use App\BulkOutboundOrderDeliveryBox;
use App\Helper;
use Illuminate\Http\Request;

class OutboundOrderDeliveryBoxesController extends BaseController
{
    protected function resourceQuery()
    {
        return BulkOutboundOrderDeliveryBox::query()->whereHas('delivery.order', function ($query) {
            $query->where('user_id', \Auth::user()->id);
        });
    }

    protected function findResource($id): BulkOutboundOrderDeliveryBox
    {
        return $this->resourceQuery()->find($id);
    }

    public function edit($id)
    {
        $box = $this->findResource($id);
        return $this->response(['box' => $box]);
    }

    public function update($id, Request $request)
    {
        $box = $this->findResource($id);

        $label = $request->input('label');

        if ($label && !starts_with($label, 'label-of—pdfs/')) {
            return $this->response([], 'Label url must starts with label-of—pdfs/', 422);
        }

        $tracking_no = $request->input('tracking_number');
        $boxes = BulkOutboundOrderDeliveryBox::where('bulk_outbound_order_delivery_boxes.tracking_no', $tracking_no)
            ->leftjoin('bulk_outbound_order_deliveries','bulk_outbound_order_delivery_boxes.delivery_id','=','bulk_outbound_order_deliveries.id')
            ->leftjoin('bulk_outbound_orders','bulk_outbound_order_deliveries.order_id','=','bulk_outbound_orders.id')
            ->where('bulk_outbound_orders.state','finished')
            ->select("bulk_outbound_order_delivery_boxes.*")
            ->get();

        if ($boxes->isEmpty() === false) {
            return $this->response([], 'Duplicate tracking are used', 422);
        }

        $box->tracking_no     = $tracking_no;
        $box->label_image_url = $label;

        $box->save();

        return $this->response();
    }


    public function batchLabels(Request $request) {
        $labels = $request->json('labels');
        $user = \Auth::user();
        $orderTypes = [BulkOutboundOrder::TYPE_CUSTOMER_LABEL];

        $fails = [];
        $succeeds = [];
        // 以Tracking为文件名
        foreach ($labels as $v) {
            if (!is_array($v) || !isset($v['tracking']) || strlen($v['tracking']) < 1) {
                Helper::writeLog('debug', 'batchLabels ERROR: json item wrong |'.json_encode($labels));
                continue;
            }
            $_tracking = $v['tracking'];

            try {
                $matchedBoxes = BulkOutboundOrderDeliveryBox::query()
                    ->leftJoin('bulk_outbound_order_deliveries', 'bulk_outbound_order_delivery_boxes.delivery_id', '=', 'bulk_outbound_order_deliveries.id')
                    ->leftJoin('bulk_outbound_orders', 'bulk_outbound_order_deliveries.order_id', '=', 'bulk_outbound_orders.id')
                    ->where('bulk_outbound_order_delivery_boxes.tracking_no', $_tracking)
                    ->where('bulk_outbound_orders.user_id', $user->id)
                    ->whereIn('bulk_outbound_orders.type', $orderTypes)
                    ->whereNull('bulk_outbound_orders.deleted_at')
                    ->get();
                /*$matchedBoxes = BulkOutboundOrderDeliveryBox::query()
                    ->where('tracking_no', $_tracking)
                    ->whereHas('delivery.order', function ($query) {
                        $query->where('user_id', \Auth::user()->id)
                            ->where('type', BulkOutboundOrder::TYPE_CUSTOMER_LABEL);
                    })->get();*/
                if ($matchedBoxes->count() > 1) {
                    $fails[] = [
                        'tracking' => $_tracking,
                        'error' => '匹配到了多条订单：', //TODO  显示是哪些订单
                    ];
                    continue;
                }
                if ($matchedBoxes->count() < 1) {
                    $fails[] = [
                        'tracking' => $_tracking,
                        'error' => '无法匹配到您的订单',
                    ];
                    continue;
                }

                $matchedBox = $matchedBoxes->first();

                //TODO 判断订单状态是否合适等。

                //TODO 问前端看看是否由前端来上传
                if (!isset($v['label_image_url']) || empty($v['label_image_url'])) { //TODO 看看label_image_url是否还有格式要求
                    $fails[] = [
                        'tracking' => $_tracking,
                        'error' => 'Label未上传成功',
                    ];
                    continue;
                }
                // {{{ 成功匹配，保存
                $matchedBox->label_image_url = $v['label_image_url'];
                $matchedBox->save();
                $succeeds[] = [
                    'tracking' => $_tracking,
                    'orderId' => '',  //TODO
                    'box_id' => $matchedBox->id,
                ];
                // }}}
            }catch (\Exception $e) {
                $fails[] = [
                    'tracking' => $_tracking,
                    'error' => $e->getMessage(),
                ];
            }
        }

        return $this->response(['succeeds' => $succeeds, 'fails' => $fails]);
    }
}
