<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Admin\ShippingOrdersController\EditOrderManuallyRequest;
use App\Http\Requests\Admin\ShippingOrdersController\UpdateOrderManuallyRequest;
use App\Jobs\Temu\OrderShippingInfoPush;
use App\OutboundOrder;
use App\ReturnOrder;
use App\Services\Business\Charge\ChargeItem;
use App\Services\Business\Charge\Manager\ChargeManager;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;

class ShippingOrdersController extends BaseController
{
    public function editOrderManually(EditOrderManuallyRequest $request, $id)
    {
        $orderType = $request->input('orderType');
        $order = $this->findOrderByIdAndType($id, $orderType);

        return $this->response($order);
    }

    public function updateOrderManually(UpdateOrderManuallyRequest $request, $id)
    {
        if ($request->input('updateType') == 'tracking') {
            // 验证下tacking_number参数
            $request->validate(
                GeneralParameterValidationParams::validateTrackingNumber()['rule'],
                GeneralParameterValidationParams::validateTrackingNumber()['message'],
            );
        }

        $orderType = $request->input('orderType');
        $order = $this->findOrderByIdAndType($id, $orderType);

        if (!$order) {
            throw new LogicException(Helper::trans('outbound-orders.common.order-not-found'));
        }

        if ($request->input('updateType') == 'price') {
            $chargeItems = [];
            $charges = $request->only([
                ChargeManager::getChargeName('CHARGE_NAME_SHIPPING'),
                ChargeManager::getChargeName('CHARGE_NAME_FUEL'),
                ChargeManager::getChargeName('CHARGE_NAME_HANDLE'),
                ChargeManager::getChargeName('CHARGE_NAME_SERVICE'),
                ChargeManager::getChargeName('CHARGE_NAME_PACKING')
            ]);

            foreach ($charges as $key => $value) {
                if ($value) {
                    $chargeItems[] = new ChargeItem($key, $value);
                }
            }

            $priceTable = $order->getPriceTable($chargeItems);
            $order->price_table = $priceTable;
        }

        $temuPushOrderInfo = false;
        if ($request->input('updateType') == 'tracking') {
            if ($order instanceof OutboundOrder && $order->isSmallOrder() && $order->temuBatchOrder) {
                if (!$order->temuBatchOrder->canChangeOrderInfo()) {
                    throw new LogicException(Helper::trans('shipping-orders.update-order-manually.temu-order-cannot-modify'));
                }
                $temuPushOrderInfo = true;
            }
            $order->tracking_no = Helper::removeBlank($request->input('tracking_number'));
            $label = $request->input('label');

            if ($label && !starts_with($label, 'label-of-pdfs/')) {
                return $this->response([], 'Label url starts with label-of-pdfs/', 422);
            }

            if ($label) {
                // 先保存 tracking_no 变更
                $order->save();

                // label 转存 host 端 自定义渠道补充物流信息上传 label， tracking_no 前端上传文件提交文件名
                $label = $order->renameLabelImageUrl($label);
            }

            $order->label_image_url = $label;
        }

        $order->save();

        // 编辑Tracking后更新TEMU订单
        if ($temuPushOrderInfo) {
            OrderShippingInfoPush::dispatch($order, $order->currentState(), $order->currentState(), Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('temu:order-shipping-info-push');
        }

        return $this->response($order);
    }

    private function findOrderByIdAndType($id, $type)
    {
        $order = null;

        if ($type == 'outbound') {
            $order = OutboundOrder::find($id);
        } elseif ($type == 'return-order') {
            $order = ReturnOrder::find($id);
        }

        return $order;
    }
}
