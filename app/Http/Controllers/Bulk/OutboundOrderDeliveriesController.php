<?php

namespace App\Http\Controllers\Bulk;

use App\BulkOutboundOrderDelivery;
use App\OrderAddress;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Validation\ValidationException;

class OutboundOrderDeliveriesController extends BaseController
{
    protected function resourceQuery()
    {
        return BulkOutboundOrderDelivery::query()->whereHas('order', function ($query) {
            $query->where('user_id', \Auth::user()->id);
        });
    }

    protected function findResource($id): BulkOutboundOrderDelivery
    {
        return $this->resourceQuery()->find($id);
    }

    public function edit($id)
    {
        $delivery = $this->findResource($id);
        $unfitBarcodes = $delivery->unfitCustomChannelBarcodes();

        return view('bulk.outbound-order-deliveries.edit', [
            'delivery' => $delivery,
            'unfitBarcodes' => $unfitBarcodes,
        ]);
    }

    public function batchEditTracking($id)
    {
        $delivery = $this->findResource($id);

        return view('bulk.outbound-order-deliveries.edit-tracking', [
            'delivery' => $delivery
        ]);
    }

    public function batchUploadTracking(Request $request, $id)
    {
        $delivery = $this->findResource($id);
        $trackings = $request->input('tracking_numbers');

        if (!$trackings) {
            return back()->with(['message' => 'Trackings不可留空', 'alert-class' => 'danger']);
        }

        $trackingList = explode(PHP_EOL, $trackings);

        foreach ($trackingList as $boxIndex => $tracking) {
            // 根据Tracking索引找到对应箱子
            $box = $delivery->boxes()->skip($boxIndex)->take(1)->orderBy("id", "asc")->first();

            if (!$box) {
                continue;
            }

            $box->tracking_no = trim($tracking);
            $box->save();
        }

        return back()->with('message', '上传成功');
    }

    public function addressEdit($id)
    {
        $delivery = $this->findResource($id);

        return view('bulk.outbound-order-deliveries.edit-address', [
            'delivery' => $delivery
        ]);
    }

    public function addressSave(Request $request, $id)
    {
        $delivery = $this->findResource($id);
        $address = $request->all();
        $addressData['company_name'] = $address['company_name'];
        $addressData['state'] = $address['state'];
        $addressData['city'] = $address['city'];
        $addressData['street1'] = $address['street1'];
        $addressData['postal_code'] = $address['postal_code'];

        if ($delivery->shipTo) {
            $delivery->shipTo->update($addressData);
        } else {
            $deliveryAddress = new OrderAddress($addressData);
            $delivery->shipTo()->save($deliveryAddress);
        }

        return back()->with('message', '设置成功');
    }

    public function updateSlip($id, Request $request)
    {
        $isPartnered  = $request->input('is_partnered', false);
        $shipmentType = $request->input('shipment_type', '');
        $shippingChannelKey = $request->input('shipping_channel_key', '');

        $delivery = $this->findResource($id);
        $delivery->is_partnered = $isPartnered;

        if (!empty($shipmentType)) {
            $delivery->shipment_type = $shipmentType;
        }

        if (!empty($shippingChannelKey)) {
            $delivery->shipping_channel_key = $shippingChannelKey;
        }

        if ($request->hasFile('packing_slip')) {
            $file = $request->packing_slip->store('slips', 'qiniu');
            $delivery->packing_slip_url = $file;
        }

        if ($request->hasFile('bill_of_landing')) {
            $file = $request->bill_of_landing->store('slips', 'qiniu');
            $delivery->bill_of_landing = $file;
        }

        $delivery->save();

        return back()->with('message', '设置成功');
    }
}
