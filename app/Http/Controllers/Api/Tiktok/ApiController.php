<?php

namespace App\Http\Controllers\Api\Tiktok;

use App\Helper;
use App\Http\Controllers\Controller;
use App\Jobs\Tiktok\CustomerLabelOrderCancelStatus;
use App\Jobs\Tiktok\OrderCancelStatus;
use App\Models\Tiktok\ThirdPartyShopInfo;
use App\Models\Tiktok\TkOriginalOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class ApiController extends Controller
{
    // 定义要处理的取消订单的状态
    public const CANCEL_STATE = [
        TkOriginalOrder::STATE_DISTRIBUTED,
        TkOriginalOrder::STATE_PACKAGE_CHANGE,
        TkOriginalOrder::STATE_ADMIN_DELETE
    ];

    /**
     * @desc  TikTok回调
     *
     * @param  Request  $request
     *
     * @return JsonResponse
     */
    public function webhook(Request $request): JsonResponse
    {
        $shopId = $request->input('shop_id');

        $type = $request->input('type');
        if ($type != '11') {
            return $this->response();
        }

        $data = $request->json('data');
        if ($data['cancel_status'] != 'CANCELLATION_REQUEST_COMPLETE') {
            return $this->response();
        }

        $shopInfo = ThirdPartyShopInfo::where('shop_id', $shopId)->first();
        if (!$shopInfo) {
            return $this->response();
        }

        try {
            $this->cancellation($data, $shopInfo);
        } catch (Throwable $th) {
            // TODO: 日志记录
        }

        return $this->response();
    }


    /**
     * @desc   取消订单
     *
     * @param  array               $data
     * @param  ThirdPartyShopInfo  $shopInfo
     *
     * @return void
     */
    private function cancellation(array $data, ThirdPartyShopInfo $shopInfo)
    {
        // 这个订单至美通就没有拉过来
        $tkOrder = TkOriginalOrder::where('tk_order_id', $data['order_id'])->first();
        if (!$tkOrder) {
            return;
        }
        // TODO 这里需要考虑仓库就是订单的实际的状态 如果不能删除那就不要往下继续处理了 && 管理员删单是不是也必须是在一定状态下可以删？
        // 只处理已分发并且没有出现异常的订单
        if (in_array($tkOrder->state, self::CANCEL_STATE)) {
            // 取消小包单
            if ($tkOrder->shipping_type == TkOriginalOrder::SHIPPING_TYPE_SELLER) {
                OrderCancelStatus::dispatch($shopInfo, $tkOrder, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('tiktok:order-cancel-status');
            }
            // 取消三方上传订单
            if ($tkOrder->shipping_type == TkOriginalOrder::SHIPPING_TYPE_TIKTOK) {
                CustomerLabelOrderCancelStatus::dispatch($shopInfo, $tkOrder, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('tiktok:bulk-order-cancel-status');
            }
        }
    }
}
