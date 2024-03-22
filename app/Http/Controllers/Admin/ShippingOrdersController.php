<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Requests\Admin\ShippingOrdersController\EditOrderManuallyRequest;
use App\Services\Charge\ChargeItem;
use App\OutboundOrder;
use App\ReturnOrder;
use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Http\Request;
use App\Services\Charge\Manager\ChargeManager;

class ShippingOrdersController extends BaseController
{
    public function editOrderManually(EditOrderManuallyRequest $request, $id)
    {
        $orderType = $request->input('orderType');
        $order = $this->findOrderByIdAndType($id, $orderType);

        return $this->response($order);
    }

    public function updateOrderManually(Request $request, $id)
    {
        if ($request->input('updateType') == 'tracking') {
            // 验证下tacking_number参数
            $request->validate(
                GeneralParameterValidationParams::$validateTrackingNumber['rule'],
                GeneralParameterValidationParams::$validateTrackingNumber['message'],
            );
        }
        $orderType = $request->input('orderType');
        $order = $this->findOrderByIdAndType($id, $orderType);

        if (!$order) {
            throw new LogicException('订单不存在或已作废');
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

        if ($request->input('updateType') == 'tracking') {
            $order->tracking_no = Helper::removeBlank($request->input('tracking_number'));
            $label = $request->input('label');

            if ($label && !starts_with($label, 'label-of-pdfs/')) {
                return $this->response([], 'Label url starts with label-of-pdfs/', 422);
            }

            $order->label_image_url = $label;
        }

        $order->save();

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
