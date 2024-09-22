<?php

namespace App\Http\Controllers\Admin;

use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\Helper;
use App\Http\Controllers\Controller;
use App\OrderAddress;
use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class OutboundOrderDeliveriesController extends Controller
{
    // 废弃
    // public function batchEditTracking($id)
    // {
    //     $delivery = BulkOutboundOrderDelivery::find($id);

    //     return $this->response($delivery);
    // }

    public function batchUploadTracking($id, Request $request)
    {
        $delivery = BulkOutboundOrderDelivery::find($id);
        $trackings = $request->input('tracking_numbers');

        if (!$trackings) {
            return $this->response([], 'Trackings不可留空', 400);
        }

        $trackingList = explode(PHP_EOL, $trackings);

        foreach ($trackingList as $boxIndex => $tracking) {
            // 验证一下 tracking
            Validator::make(
                ['tracking_number' => $tracking],
                GeneralParameterValidationParams::$validateTrackingNumber['rule'],
                GeneralParameterValidationParams::$validateTrackingNumber['message']
            )->validate();
            // 根据Tracking索引找到对应箱子
            $box = $delivery->boxes()->skip($boxIndex)->take(1)->orderBy("id", "asc")->first();

            $boxes = BulkOutboundOrderDeliveryBox::where('bulk_outbound_order_delivery_boxes.tracking_no', $tracking)
                ->leftjoin('bulk_outbound_order_deliveries', 'bulk_outbound_order_delivery_boxes.delivery_id', '=', 'bulk_outbound_order_deliveries.id')
                ->leftjoin('bulk_outbound_orders', 'bulk_outbound_order_deliveries.order_id', '=', 'bulk_outbound_orders.id')
                ->where('bulk_outbound_orders.state', 'finished')
                ->select("bulk_outbound_order_delivery_boxes.*")
                ->get();
            if ($tracking && $boxes->isEmpty() === false) {
                return $this->response([], 'Duplicate tracking are used', 422);
            }

            if (!$box) {
                continue;
            }

            $box->tracking_no = Helper::removeBlank($tracking);
            $box->save();
        }

        return $this->response();
    }

    // 废弃
    // public function addressEdit($id)
    // {
    //     $delivery = BulkOutboundOrderDelivery::find($id);

    //     return $this->response([
    //         'delivery' => $delivery
    //     ]);
    // }

    public function addressSave(Request $request, $id)
    {
        $delivery = BulkOutboundOrderDelivery::find($id);
        $address = $request->all();
        $addressData['company_name'] = $address['company_name'];
        $addressData['country'] = $address['country'];
        $addressData['state'] = $address['state'];
        $addressData['city'] = $address['city'];
        $addressData['street1'] = $address['street1'];
        $addressData['street2'] = isset($address['street2']) ? $address['street2'] : null;
        $addressData['street3'] = isset($address['street3']) ? $address['street3'] : null;
        $addressData['postal_code'] = $address['postal_code'];

        if ($delivery->shipTo) {
            $delivery->shipTo->update($addressData);
        } else {
            $deliveryAddress = new OrderAddress($addressData);
            $delivery->shipTo()->save($deliveryAddress);
        }

        return $this->response();
    }
}
