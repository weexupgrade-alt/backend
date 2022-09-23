<?php

namespace App\Http\Controllers\Admin;

use App\Helper;
use App\Services\Charge\ChargeItem;
use App\OutboundOrder;
use App\ReturnOrder;
use Illuminate\Http\Request;
use App\Services\Charge\Manager\ChargeManager;

class ShippingOrdersController extends BaseController
{
    public function editOrderManually(Request $request, $id)
    {
        $orderType = $request->input('orderType');
        $order = $this->findOrderByIdAndType($id, $orderType);

        return $this->response($order);
    }

    public function updateOrderManually(Request $request, $id)
    {
        $orderType = $request->input('orderType');
        $order = $this->findOrderByIdAndType($id, $orderType);

        if ($request->input('updateType') == 'price') {
            $chargeItems = [];
            $charges = $request->only([
                ChargeManager::CHARGE_NAME_SHIPPING,
                ChargeManager::CHARGE_NAME_FUEL,
                ChargeManager::CHARGE_NAME_HANDLE,
                ChargeManager::CHARGE_NAME_SERVICE,
                ChargeManager::CHARGE_NAME_PACKING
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
            $order->tracking_no = $request->input('tracking_number');
            if (! Helper::checkTrackingFormat($order->tracking_no)) {
                return $this->response([], 'Tracking Number格式错误' . $order->tracking_no, 422);
            }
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
