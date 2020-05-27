<?php

namespace App\Http\Controllers\Admin;

use App\BulkOutboundOrderDelivery;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;

class BulkOutboundOrderDeliveriesController extends Controller
{
    public function batchEditTracking($id)
    {
        $delivery = BulkOutboundOrderDelivery::find($id);

        return $this->response(compact('delivery'));
    }

    public function batchUploadTracking($id, Request $request)
    {
        $delivery = BulkOutboundOrderDelivery::find($id);
        $trackings = $request->input('tracking_numbers');

        if (!$trackings) {
            return $this->response([], 'Trackings不可留空', 400);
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

        return $this->response();
    }
}
