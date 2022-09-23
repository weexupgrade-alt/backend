<?php

namespace App\Http\Controllers\Home;

use App\Helper;
use App\OutboundOrder;
use App\ReturnOrder;
use Illuminate\Http\Request;
use Auth;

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

        $order->tracking_no = $request->input('tracking_number');
        if (! Helper::checkTrackingFormat($order->tracking_no)) {
            return $this->response([], 'Tracking Number格式错误' . $order->tracking_no, 422);
        }

        $label = $request->input('label');
        if ($label && !starts_with($label, 'label-of-pdfs/')) {
            return $this->response([], 'Label url must starts with label-of-pdfs/', 422);
        }

        $order->label_image_url = $label;

        $order->save();

        return $this->response();
    }

    private function findOrderByIdAndType($id, $type)
    {
        $order = null;

        if ($type == 'outbound') {
            $order = OutboundOrder::where('id', $id)->where('user_id', Auth::user()->id)->first();
        } elseif ($type == 'return-order') {
            $order = ReturnOrder::where('id', $id)->where('user_id', Auth::user()->id)->first();
        }

        return $order;
    }
}
