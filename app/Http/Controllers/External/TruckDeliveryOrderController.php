<?php

namespace App\Http\Controllers\External;

use Illuminate\Http\Request;
use App\Exceptions\LogicException;
use App\Models\TruckDeliveryOrder;
use App\Models\ExternalShortLink;
use Illuminate\Http\JsonResponse;

class TruckDeliveryOrderController extends ShortLinkController
{
    protected function getDeliveryOrder(string|null $code): TruckDeliveryOrder
    {
        if (empty($code)) {
            throw new LogicException('Code无效');
        }
        $link = $this->getLink($code);
        $order = $link->linkable;
        if ($link->linkable_type != TruckDeliveryOrder::class || empty($order)) {
            throw new LogicException('未找到关联的送货单');
        }
        return $order;
    }
    public function limitedDetail(Request $request): JsonResponse
    {
        $code = $request->input('code');
        $order = $this->getDeliveryOrder($code);
        $data = $order->only([
            'deliverySN',
            'emails',
            'arrivedAt',
            'shipUnloadAt',
            'freeChargeUntil',
            'freePerDiemUntil',
            'containerNumber',
        ]);
        // 使链接失效
        ExternalShortLink::setInValid(TruckDeliveryOrder::class, $order->id);
        // 所有关联送货单的链接失效后创建新的上传code
        $uploadCode = ExternalShortLink::genCode();
        ExternalShortLink::create([
            'code' => $uploadCode,
            'linkable_id' => $order->id,
            'linkable_type' => TruckDeliveryOrder::class,
            'redirect_to' => route('external.truck-delivery-order-detail', ['code' => $uploadCode])
        ]);
        $data['upload_code'] = $uploadCode;
        return $this->response($data);
    }
    public function uploadDoFile(Request $request): JsonResponse
    {
        $code = $request->input('code');
        $doUrl = $request->input('do_url');
        if (empty($doUrl)) {
            throw new LogicException('请上传DO文件');
        }
        $order = $this->getDeliveryOrder($code);
        $order->editable('dourl')->saveDourl($doUrl);
        $order->save();
        // 使链接失效
        ExternalShortLink::setInValid(TruckDeliveryOrder::class, $order->id);
        return $this->response();
    }
}
