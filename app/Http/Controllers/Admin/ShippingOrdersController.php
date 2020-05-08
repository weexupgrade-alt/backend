<?php

namespace App\Http\Controllers\Admin;

use App\ChargeItem;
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

        return view('admin.shipping-orders.edit-order-manually', compact('order'));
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
            $trackingNumber = $request->input('tracking_number');
            $order->tracking_no = $trackingNumber;

            if ($request->hasFile('label')) {
                $file = $request->label->store('labels', 'qiniu');
                $order->label_image_url = $file;
            }
        }

        $order->save();

        if ($request->isJson()) {
            return response()->json($order->toArray());
        } else {
            return back()->with('message', '操作成功');
        }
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
