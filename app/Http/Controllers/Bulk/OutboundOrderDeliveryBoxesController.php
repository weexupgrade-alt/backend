<?php

namespace App\Http\Controllers\Bulk;

use App\BulkOutboundOrderDeliveryBox;
use Illuminate\Http\Request;

class OutboundOrderDeliveryBoxesController extends BaseController
{
    protected function resourceQuery()
    {
        return BulkOutboundOrderDeliveryBox::query()->whereHas('delivery.order', function ($query) {
            $query->where('user_id', \Auth::user()->id);
        });
    }

    protected function findResource($id) : BulkOutboundOrderDeliveryBox
    {
        return $this->resourceQuery()->find($id);
    }

    public function edit($id)
    {
        $box = $this->findResource($id);
        return view('bulk.outbound-order-delivery-boxes.edit', ['box' => $box]);
    }

    public function update($id, Request $request)
    {
        $box = $this->findResource($id);

        $trackingNumber = $request->input('tracking_number');
        $box->tracking_no = $trackingNumber;

        if ($request->hasFile('label')) {
            $file = $request->label->store('labels', 'qiniu');
            $box->label_image_url = $file;
        }

        $box->save();
        return back()->with('message', '设置成功');
    }
}
