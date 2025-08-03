<?php

namespace App\Http\Controllers\Admin;

use App\BulkOutboundOrder;
use App\Exceptions\LogicException;
use App\Helper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\OutboundOrderDeliveriesController\AddressSaveRequest;
use App\Http\Requests\Admin\OutboundOrderDeliveriesController\BatchUploadTrackingRequest;
use App\OrderAddress;
use App\OutboundOrderDeliveryBox;
use App\Services\Global\Validation\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;

class OutboundOrderDeliveriesController extends Controller
{
    /**
     * 批量更新订单箱子的 tracking
     * @param int $id 订单ID
     * @param BatchUploadTrackingRequest $request
     * @return JsonResponse
     * @throws LogicException
     */
    public function batchUploadTracking($id, BatchUploadTrackingRequest $request)
    {
        Helper::deprecatedLog("batchUploadTracking");
        $order = $request->input('order');

        if ($order->isNotTransfer()) {
            throw new LogicException(Helper::trans('outbound-order-deliveries.batch-upload-tracking.order-type-not-supported', [
                'order_type' => $order->order_type
            ]));
        }

        $trackings = $request->input('tracking_numbers');

        $trackingList = explode(PHP_EOL, $trackings);

        foreach ($trackingList as $boxIndex => $tracking) {
            // 验证一下跟踪号格式
            Validator::make(
                ['tracking_number' => $tracking],
                GeneralParameterValidationParams::validateTrackingNumber()['rule'],
                GeneralParameterValidationParams::validateTrackingNumber()['message']
            )->validate();

            // 根据Tracking索引找到对应箱子
            $box = $order->boxes()->skip($boxIndex)->take(1)->orderBy("id", "asc")->first();

            // 检查跟踪号是否已被使用
            $boxes = OutboundOrderDeliveryBox::where('outbound_order_boxes.tracking_no', $tracking)
                ->leftjoin('outbound_orders', 'outbound_order_boxes.order_id', '=', 'outbound_orders.id')
                ->where('outbound_orders.state', 'finished')
                ->select("outbound_order_boxes.*")
                ->get();
            if ($tracking && $boxes->isEmpty() === false) {
                return $this->response([], Helper::trans('validate.common.duplicate-tracking'), 422);
            }

            if (!$box) {
                continue;
            }

            $box->tracking_no = Helper::removeBlank($tracking);
            $box->save();
        }

        return $this->response();
    }

    public function addressSave(AddressSaveRequest $request, $id)
    {
        /** @var BulkOutboundOrder $order */
        $order = $request->input('order');
        $address = $request->all();
        $addressData['company_name'] = $address['company_name'];
        $addressData['country'] = $address['country'];
        $addressData['state'] = $address['state'];
        $addressData['city'] = $address['city'];
        $addressData['street1'] = $address['street1'];
        $addressData['street2'] = isset($address['street2']) ? $address['street2'] : null;
        $addressData['street3'] = isset($address['street3']) ? $address['street3'] : null;
        $addressData['postal_code'] = $address['postal_code'];

        if ($order->shipTo) {
            $order->shipTo->update($addressData);
        } else {
            $deliveryAddress = new OrderAddress($addressData);
            $order->shipTo()->save($deliveryAddress);
        }

        return $this->response();
    }
}
