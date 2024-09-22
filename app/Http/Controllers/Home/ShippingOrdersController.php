<?php

namespace App\Http\Controllers\Home;

use App\Helper;
use App\Http\Requests\Home\ShippingOrdersController\EditOrderManuallyRequest;
use App\OutboundOrder;
use App\ReturnOrder;
use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Http\Request;
use Auth;

/**
 * @whj-notice
 */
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
        // 验证下tacking_number参数
        $request->validate(
            GeneralParameterValidationParams::$validateTrackingNumber['rule'],
            GeneralParameterValidationParams::$validateTrackingNumber['message'],
        );
        $orderType = $request->input('orderType');
        $order = $this->findOrderByIdAndType($id, $orderType);

        $order->tracking_no = Helper::removeBlank($request->input('tracking_number'));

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
