<?php

namespace App\Http\Controllers\Api\Tiktok;

use App\Http\Controllers\Controller;
use App\Jobs\Tiktok\BulkOrderCancelStatus;
use App\Jobs\Tiktok\OrderCancelStatus;
use App\Models\Tiktok\ThirdPartyShopInfo;
use App\Models\Tiktok\TkOriginalOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApiController extends Controller
{
    /**
     * @desc  TikTok回调
     *
     * @param  Request  $request
     *
     * @return JsonResponse
     */
    public function webhook(Request $request): JsonResponse
    {
        $type = $request->input('type');
        $shopId = $request->input('shop_id');
        $shopInfo = ThirdPartyShopInfo::where('shop_id', $shopId)->first();

        if (!$shopInfo) {
            return $this->response();
        }

        try {
            if ($type == '11') {
                $this->cancellation($request, $shopInfo);
            }
        } catch (\Throwable $th) {
            // TODO: 日志记录
        }

        return $this->response();
    }


    /**
     * @desc   取消订单
     *
     * @param  Request             $request
     * @param  ThirdPartyShopInfo  $shopInfo
     *
     * @return void
     */
    private function cancellation(Request $request, ThirdPartyShopInfo $shopInfo)
    {
        $data = $request->json('data');
        if ($data['cancel_status'] != 'CANCELLATION_REQUEST_COMPLETE') {
            return;
        }

        $tkOrder = TkOriginalOrder::where('tk_order_id', $data['order_id'])->first();
        if (!$tkOrder) {
            return;
        }

        // 取消小包单
        if ($tkOrder->shipping_type == TkOriginalOrder::SHIPPING_TYPE_SELLER) {
            OrderCancelStatus::dispatch($shopInfo, collect([$tkOrder]))->onQueue('tiktok:order-cancel-status');
        }

        // 取消三方上传订单
        if ($tkOrder->shipping_type == TkOriginalOrder::SHIPPING_TYPE_TIKTOK) {
            BulkOrderCancelStatus::dispatch($shopInfo, collect([$tkOrder]))->onQueue('tiktok:bulk-order-cancel-status');
        }
    }
}
