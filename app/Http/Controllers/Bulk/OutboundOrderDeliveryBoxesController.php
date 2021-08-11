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

        $box->tracking_no = $request->input('tracking_number');
        $box->label_image_url = $label;

        $box->save();
        return $this->response();
    }
}
