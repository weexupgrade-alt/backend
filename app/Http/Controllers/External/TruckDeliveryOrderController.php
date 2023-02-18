<?php

namespace App\Http\Controllers\External;

use Illuminate\Http\Request;
use App\Exceptions\LogicException;
use App\Models\TruckDeliveryOrder;
use App\Models\ExternalShortLink;

class TruckDeliveryOrderController extends ShortLinkController
{
    public function limitedDetail(Request $request)
    {
        $code = $request->input('code');
        $link = $this->getLink($code);
        $order = $link->linkable;
        if ($link->linkable_type != TruckDeliveryOrder::class || empty($order)) {
            throw new LogicException('Delivery order has no associated');
        }
        $data = $order->only([
            'deliverySN',
            'emails',
            'arrivedAt',
            'shipUnloadAt',
            'freeChargeUntil',
            'freePerDiemUntil',
            'containerNumber',
        ]);
        $upload_code = ExternalShortLink::genCode();
        ExternalShortLink::create([
            'code' => $upload_code,
            'linkable_id' => $order->id,
            'linkable_type' => TruckDeliveryOrder::class,
            'redirect_to' => route('external.truck-delivery-order-detail', ['code' =>$upload_code])
        ]);

        $data['upload_code'] = $upload_code;
        return $this->response($data);
    }
    public function uploadDoFile(Request $request)
    {
        $code = $request->input('code');
        $do_url = $request->input('do_url');
        if (empty($code)) {
            throw new LogicException('Code required');
        }
        if (empty($do_url)) {
            throw new LogicException('DO file required');
        }
        $link = $this->getLink($code);
        $order = $link->linkable;
        if ($link->linkable_type != TruckDeliveryOrder::class || empty($order)) {
            throw new LogicException('Delivery order has no associated');
        }
        $order->editable('dourl')->saveDourl($do_url);
        $order->save();
        return $this->response();
    }
}
