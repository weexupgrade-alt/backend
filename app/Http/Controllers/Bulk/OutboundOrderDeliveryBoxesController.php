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

    protected function findResource($id): BulkOutboundOrderDeliveryBox
    {
        return $this->resourceQuery()->find($id);
    }

    public function edit($id)
    {
        $box = $this->findResource($id);
        return $this->response(['box' => $box]);
    }

    public function update($id, Request $request)
    {
        $box = $this->findResource($id);

        $label = $request->input('label');

        if ($label && !starts_with($label, 'label-of—pdfs/')) {
            return $this->response([], 'Label url must starts with label-of—pdfs/', 422);
        }

        $tracking_no = $request->input('tracking_number');
        $boxes = BulkOutboundOrderDeliveryBox::where('bulk_outbound_order_delivery_boxes.tracking_no', $tracking_no)
            ->leftjoin('bulk_outbound_order_deliveries','bulk_outbound_order_delivery_boxes.delivery_id','=','bulk_outbound_order_deliveries.id')
            ->leftjoin('bulk_outbound_orders','bulk_outbound_order_deliveries.order_id','=','bulk_outbound_orders.id')
            ->where('bulk_outbound_orders.state','finished')
            ->select("bulk_outbound_order_delivery_boxes.*")
            ->get();

        if ($boxes) {
            if (count($boxes) > 1 || array_first($boxes)->id != $id) {
                return $this->response([], 'Duplicate tracking are used', 422);
            }
        }

        $box->tracking_no     = $tracking_no;
        $box->label_image_url = $label;

        $box->save();

        return $this->response();
    }
}
