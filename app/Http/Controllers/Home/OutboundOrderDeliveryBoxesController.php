<?php

namespace App\Http\Controllers\Home;

use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Home\OutboundOrderDeliveryBoxesController\BatchLabelsRequest;
use App\OutboundOrder;
use App\OutboundOrderBox;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Http\Request;

class OutboundOrderDeliveryBoxesController extends BaseController
{
    protected function resourceQuery()
    {
        return OutboundOrderBox::query()->whereHas('order', function ($query) {
            $query->where('user_id', auth()->user()->id);
        });
    }

    protected function findResource($id): OutboundOrderBox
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
            GeneralParameterValidationParams::validateTrackingNumber()['rule'],
            GeneralParameterValidationParams::validateTrackingNumber()['message']
        );
        $box = $this->findResource($id);

        if ($box->order && $box->order->isNotTransfer()) {
            return $this->response([], Helper::trans('outbound-order-delivery-boxes.update.order-type-not-supported', ['order_type' => $box->order->order_type]), 422);
        }

        $label = $request->input('label');

        if ($label && !starts_with($label, 'label-of-pdfs/')) {
            return $this->response([], Helper::trans('outbound-order-delivery-boxes.update.label-url-prefix-error'), 422);
        }

        $tracking_no = $request->input('tracking_number');
        $boxes = OutboundOrderBox::where('outbound_order_boxes.tracking_no', $tracking_no)
            ->leftjoin('outbound_orders', 'outbound_order_boxes.order_id', '=', 'outbound_orders.id')
            ->where('outbound_orders.state', 'finished')
            ->select("outbound_order_boxes.*")
            ->get();

        if ($tracking_no && $boxes->isEmpty() === false) {
            return $this->response([], Helper::trans('outbound-order-delivery-boxes.update.duplicate-tracking'), 422);
        }

        $box->tracking_no     = $tracking_no;
        if ($label) {
            // 先保存 tracking_no 变更
            $box->save();

            // label 转存 client 端 批量中转自提订单，上传 label， tracking_no 前端上传文件提交文件名
            // label 有变化时，进行重命名
            if ($label !== $box->getRawOriginal('label_image_url')) {
                $label = $box->renameLabelImageUrl($label);
            }
        }

        $box->label_image_url = $label;

        $box->save();

        return $this->response();
    }


    /**
     * @param BatchLabelsRequest $request
     * @return \Illuminate\Http\JsonResponse
     * @throws LogicException
     * 三方订单 批量上传label，通过 tracking 来匹配订单
     * @whj-notice 之前label 是放在 box 层，所以批量上传label 接口放在这个控制器中
     * 现在label 放在 order 层，所以这个接口应该放在 OutboundOrderController 中，才更符合语义
     * 由于当前要兼顾的内容太多， 接口暂不移动；后面可以移动到更适合的地方
     */
    public function batchLabels(BatchLabelsRequest $request)
    {
        Helper::deprecatedLog("batchLabels");
        $labels = $request->json('labels');
        if (empty($labels) || !is_array($labels)) {
            throw new LogicException(Helper::trans('outbound-order-delivery-boxes.batch-labels.upload-content-error'));
        }
        $user = \Auth::user();
        $orderTypes = [OutboundOrder::TYPE_CUSTOMER_LABEL];

        $max = 50;
        if (count($labels) > $max) {
            throw new LogicException(Helper::trans('outbound-order-delivery-boxes.batch-labels.upload-file-count-exceeded', ['max' => $max]));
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
                $matchedOrders = OutboundOrder::whereIn('order_type', $orderTypes)
                    ->where('tracking_no', $_tracking)
                    ->where('user_id', auth()->user()->id)
                    ->get();

                if ($matchedOrders->count() > 1) {
                    $_errMsg = Helper::trans('outbound-order-delivery-boxes.batch-labels.multiple-orders-matched');
                    foreach ($matchedOrders as $order) {
                        $_errMsg .= $order->orderId . ', ';
                    }
                    $_errMsg = rtrim(rtrim($_errMsg), ',');
                    $fails[] = [
                        'tracking' => $_tracking,
                        'error' => $_errMsg,
                    ];
                    continue;
                }
                if ($matchedOrders->count() < 1) {
                    $fails[] = [
                        'tracking' => $_tracking,
                        'error' => Helper::trans('outbound-order-delivery-boxes.batch-labels.no-order-matched'),
                    ];
                    continue;
                }

                $matchedOrder = $matchedOrders->first();
                //判断订单状态是否合适等。
                if ($matchedOrder->state !== OutboundOrder::STATE_DRAFT) {
                    $fails[] = [
                        'tracking' => $_tracking,
                        'error' => Helper::trans('outbound-order-delivery-boxes.batch-labels.invalid-state'),
                    ];
                    continue;
                }

                if (!isset($v['label_image_url']) || empty($v['label_image_url'])) {
                    $fails[] = [
                        'tracking' => $_tracking,
                        'error' => Helper::trans('outbound-order-delivery-boxes.batch-labels.label-not-uploaded'),
                    ];
                    continue;
                }
                if (!starts_with($v['label_image_url'], 'label-of')) {
                    $fails[] = [
                        'tracking' => $_tracking,
                        'error' => Helper::trans('outbound-order-delivery-boxes.batch-labels.label-format-error'),
                    ];
                    continue;
                }
                // {{{ 成功匹配，保存
                // label 转存，因为方法已弃用，所以不做处理 @wangdeer 2026-01-06
                $matchedOrder->label_image_url = $v['label_image_url'];
                $matchedOrder->save();
                $succeeds[] = [
                    'tracking' => $_tracking,
                    'orderId' => $matchedOrder->orderId,
                    'box_id' => $matchedOrder->id,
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
