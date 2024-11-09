<?php

namespace App\Http\Controllers\Home;

use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\Exceptions\LogicException;
use App\Helper;
use App\OrderAddress;
use App\OutboundOrder;
use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class OutboundOrderDeliveriesController extends BaseController
{
    protected function resourceQuery()
    {
        return BulkOutboundOrderDelivery::query()
            ->whereHas('order', function ($query) {
                $query->where('user_id', \Auth::user()->id);
            });
    }

    protected function findResource($id): BulkOutboundOrderDelivery
    {
        $delivery = $this->resourceQuery()->find($id);
        if (!$delivery) {
            throw new LogicException('找不到对应的出库订单,请检查订单是否已作废');
        }
        return $delivery;
    }

    public function edit($id)
    {
        $delivery = $this->findResource($id);
        $unfitBarcodes = $delivery->unfitCustomChannelBarcodes();

        return $this->response([
            'delivery' => $delivery,
            'unfitBarcodes' => $unfitBarcodes,
        ]);
    }

    public function batchEditTracking($id)
    {
        $delivery = $this->findResource($id);

        return $this->response([
            'delivery' => $delivery
        ]);
    }

    public function batchUploadTracking(Request $request, $id)
    {
        $delivery = $this->findResource($id);
        $trackings = $request->input('tracking_numbers');

        if (!$trackings) {
            return $this->response([], 'Trackings不可留空', 400);
        }

        $trackingList = explode(PHP_EOL, $trackings);

        foreach ($trackingList as $boxIndex => $tracking) {
            // 验证一下跟踪号格式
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

    public function addressEdit($id)
    {
        $delivery = $this->findResource($id);

        return $this->response([
            'delivery' => $delivery
        ]);
    }

    public function addressSave(Request $request, $id)
    {
        $delivery = $this->findResource($id);
        if (!$delivery->order->canChangeAddress()) {
            return $this->response([], '当前订单已获取Label,不能修改地址', 422);
        }
        $address = $request->only(['country', 'company_name', 'state', 'city', 'street1', 'street2', 'postal_code']);

        if ($delivery->shipTo) {
            $delivery->shipTo->update($address);
        } else {
            $deliveryAddress = new OrderAddress($address);
            $delivery->shipTo()->save($deliveryAddress);
        }

        return $this->response();
    }

    public function updateSlip($id, Request $request)
    {
        $isPartnered  = $request->input('is_partnered', false);
        $shipmentType = $request->input('shipment_type', null);
        $shippingChannelKey = $request->input('shipping_channel_key', null);
        $packingSlip = $request->input('packing_slip_url', null);
        $billOfLanding = $request->input('bill_of_landing', null);
        $customChannel = $request->input('custom_channel', 0);

        $delivery = $this->findResource($id);
        $delivery->is_partnered = $isPartnered;

        if ($shipmentType) {
            $delivery->shipment_type = $shipmentType;
        }

        if ($shippingChannelKey) {
            $delivery->shipping_channel_key = $shippingChannelKey;
        }

        // 自提渠道重置已计算出的运费
        $delivery->custom_channel = $customChannel;
        if ($customChannel == 1) {
            $delivery->resetBaseShippingCharge();
        }

        // slips/S2A2Cpu7Kp7bIS3sGtotfOr6wRaTFpaaGShJdiDE.pdf
        if ($packingSlip) {
            $delivery->packing_slip_url = $packingSlip;
        }

        // slips/6aMw6P5EGZIFgfkkJ3YS6PwZg8r4xuffgbFWzLvi.pdf
        if ($billOfLanding) {
            $delivery->bill_of_landing = $billOfLanding;
        }

        $delivery->save();

        return $this->response();
    }
}
