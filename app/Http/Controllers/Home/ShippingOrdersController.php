<?php

namespace App\Http\Controllers\Home;

use App\Helper;
use App\Http\Requests\Home\ShippingOrdersController\EditOrderManuallyRequest;
use App\OutboundOrder;
use App\ReturnOrder;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Http\Request;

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
            GeneralParameterValidationParams::validateTrackingNumber()['rule'],
            GeneralParameterValidationParams::validateTrackingNumber()['message'],
        );
        $orderType = $request->input('orderType');
        $order = $this->findOrderByIdAndType($id, $orderType);

        $order->tracking_no = Helper::removeBlank($request->input('tracking_number'));

        $label = $request->input('label');
        if ($label && !starts_with($label, 'label-of-pdfs/')) {
            return $this->response([], 'Label url must starts with label-of-pdfs/', 422);
        }

        if ($label) {
            // 先保存 tracking_no 变更
            $order->save();

            // label 转存 client 自定义渠道补充物流信息上传 label, tracking_no，前端上传文件提交文件名
            $label = $order->renameLabelImageUrl($label);
        }

        $order->label_image_url = $label;

        $order->save();

        return $this->response();
    }

    private function findOrderByIdAndType($id, $type)
    {
        $order = null;

        if ($type == 'outbound') {
            $order = OutboundOrder::where('id', $id)->where('user_id', auth()->user()->id)->first();
        } elseif ($type == 'return-order') {
            $order = ReturnOrder::where('id', $id)->where('user_id', auth()->user()->id)->first();
        }

        return $order;
    }
}
