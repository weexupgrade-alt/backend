<?php

namespace App\Http\Controllers\External;

use App\Exceptions\LogicException;
use App\Helper;
use App\Models\ExternalShortLink;
use App\Models\TruckDeliveryOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TruckDeliveryOrderController extends ShortLinkController
{
    protected function getDeliveryOrder(string|null $code): TruckDeliveryOrder
    {
        if (empty($code)) {
            throw new LogicException(Helper::trans('truck-delivery-order.get-delivery-order.code-invalid'));
        }
        $link = $this->getLink($code);
        $order = $link->linkable;
        if ($link->linkable_type != TruckDeliveryOrder::class || empty($order)) { /** @phpstan-ignore-line */
            throw new LogicException(Helper::trans('truck-delivery-order.get-delivery-order.not-found'));
        }
        return $order; /** @phpstan-ignore-line */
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
            throw new LogicException(Helper::trans('truck-delivery-order.upload-do-file.require-do-file'));
        }
        $order = $this->getDeliveryOrder($code);
        $order->editable('dourl')->saveDourl($doUrl);
        $order->save();
        // 使链接失效
        ExternalShortLink::setInValid(TruckDeliveryOrder::class, $order->id);
        return $this->response();
    }
}
