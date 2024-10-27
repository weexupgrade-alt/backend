<?php

namespace App\Http\Controllers\Home;

use App\BulkOutboundOrder;
use App\BulkOutboundOrderDeliveryBox;
use App\Exceptions\LogicException;
use App\Helper;
use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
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
        // 验证一下 tracking_number 参数格式
        $request->validate(
            GeneralParameterValidationParams::$validateTrackingNumber['rule'],
            GeneralParameterValidationParams::$validateTrackingNumber['message']
        );
        $box = $this->findResource($id);

        $label = $request->input('label');

        if ($label && !starts_with($label, 'label-of-pdfs/')) {
            return $this->response([], 'Label url must starts with label-of-pdfs/', 422);
        }

        $tracking_no = $request->input('tracking_number');
        $boxes = BulkOutboundOrderDeliveryBox::where('bulk_outbound_order_delivery_boxes.tracking_no', $tracking_no)
            ->leftjoin('bulk_outbound_order_deliveries', 'bulk_outbound_order_delivery_boxes.delivery_id', '=', 'bulk_outbound_order_deliveries.id')
            ->leftjoin('bulk_outbound_orders', 'bulk_outbound_order_deliveries.order_id', '=', 'bulk_outbound_orders.id')
            ->where('bulk_outbound_orders.state', 'finished')
            ->select("bulk_outbound_order_delivery_boxes.*")
            ->get();

        if ($tracking_no && $boxes->isEmpty() === false) {
            return $this->response([], 'Duplicate tracking are used', 422);
        }

        $box->tracking_no     = $tracking_no;
        $box->label_image_url = $label;

        $box->save();

        return $this->response();
    }


    public function batchLabels(Request $request)
    {
        $labels = $request->json('labels');
        if (empty($labels) || !is_array($labels)) {
            throw new LogicException('上传内容错误');
        }
        $user = \Auth::user();
        $orderTypes = [BulkOutboundOrder::TYPE_CUSTOMER_LABEL];

        $max = 50;
        if (count($labels) > $max) {
            throw new LogicException('上传文件数不能超过' . $max);
        }
        $fails = [];
        $succeeds = [];
        // 以Tracking为文件名
        foreach ($labels as $v) {
            if (!is_array($v) || !isset($v['tracking']) || strlen($v['tracking']) < 1) {
                Helper::writeLog('debug', 'batchLabels ERROR: json item wrong |' . json_encode($labels));
                continue;
            }
            $_tracking = $v['tracking'];

            try {
                $matchedBoxes = BulkOutboundOrderDeliveryBox::query()
                    ->where('tracking_no', $_tracking)
                    ->whereHas('delivery.order', function ($query) use ($user, $orderTypes) {
                        $query->where('user_id', $user->id)
                            ->whereIn('order_type', $orderTypes);
                    })->get();
                if ($matchedBoxes->count() > 1) {
                    $_errMsg = '匹配到了您多条订单: ';
                    foreach ($matchedBoxes as $_box) {
                        $_errMsg .= $_box->delivery->order->orderId . ', ';
                    }
                    $_errMsg = rtrim(rtrim($_errMsg), ',');
                    $fails[] = [
                        'tracking' => $_tracking,
                        'error' => $_errMsg,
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
                $_order = $matchedBox->delivery->order;
                //判断订单状态是否合适等。
                if ($_order->state === BulkOutboundOrder::STATE_FINISHED) {
                    $fails[] = [
                        'tracking' => $_tracking,
                        'error' => '订单当前状态已无法上传Label',
                    ];
                    continue;
                }

                if (!isset($v['label_image_url']) || empty($v['label_image_url'])) {
                    $fails[] = [
                        'tracking' => $_tracking,
                        'error' => 'Label文件未上传成功',
                    ];
                    continue;
                }
                if (!starts_with($v['label_image_url'], 'label-of')) {
                    $fails[] = [
                        'tracking' => $_tracking,
                        'error' => 'Label文件上传出错: url format wrong.',
                    ];
                    continue;
                }
                // {{{ 成功匹配，保存
                $matchedBox->label_image_url = $v['label_image_url'];
                $matchedBox->save();
                $succeeds[] = [
                    'tracking' => $_tracking,
                    'orderId' => $_order->orderId,
                    'box_id' => $matchedBox->id,
                ];
                // }}}
            } catch (\Exception $e) {
                $fails[] = [
                    'tracking' => $_tracking,
                    'error' => $e->getMessage(),
                ];
            }
        }

        return $this->response(['succeeds' => $succeeds, 'fails' => $fails]);
    }
}
