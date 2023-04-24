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
            throw new LogicException('未找到关联的送货单');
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
            'redirect_to' => route('external.truck-delivery-order-detail', ['code' => $upload_code])
        ]);
        // 使链接失效
        $link->valid = false;
        $link->save();
        $data['upload_code'] = $upload_code;
        return $this->response($data);
    }
    public function uploadDoFile(Request $request)
    {
        $code = $request->input('code');
        $do_url = $request->input('do_url');
        if (empty($code)) {
            throw new LogicException('Code无效');
        }
        if (empty($do_url)) {
            throw new LogicException('请上传DO文件');
        }
        $link = $this->getLink($code);
        $order = $link->linkable;
        if ($link->linkable_type != TruckDeliveryOrder::class || empty($order)) {
            throw new LogicException('未找到关联的送货单');
        }
        $order->editable('dourl')->saveDourl($do_url);
        $order->save();
        // 使链接失效
        $link->valid = false;
        $link->save();
        return $this->response();
    }
}
