<?php

namespace App\Http\Controllers\Home;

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

        return view('home.shipping-orders.edit-order-manually', compact('order'));
    }

    public function updateOrderManually(Request $request, $id)
    {
        $orderType = $request->input('orderType');
        $order = $this->findOrderByIdAndType($id, $orderType);

        $trackingNumber = $request->input('tracking_number');
        $order->tracking_no = $trackingNumber;

        if ($request->hasFile('label')) {
            $file = $request->label->store('labels', 'qiniu');
            $order->label_image_url = $file;
        }

        $order->save();

        return back()->with('message', '设置成功');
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
