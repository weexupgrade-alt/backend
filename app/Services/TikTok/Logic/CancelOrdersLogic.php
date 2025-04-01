<?php

namespace App\Services\TikTok\Logic;

use App\BulkOutboundOrder;
use App\Exceptions\LogicException;
use App\Models\Tiktok\TkOriginalOrder;
use App\OutboundOrder;
use App\Services\Notify\Feishu;
use App\Services\TikTok\Http\TikTokHttp;
use Illuminate\Support\Collection;

class CancelOrdersLogic
{
    public const TYPE_ADMIN_DELETE = 'admin-delete';
    public const TYPE_OUT_OF_STOCK = 'out-of-stock';
    public const TYPE_SHIPPING_CHANNEL_ERROR = 'shipping-channel-error';
    public const TYPE_ADDRESS_NOT_DELIVER = 'address-not-deliver';

    public const CANCEL_REASON_LIST = [
        self::TYPE_OUT_OF_STOCK           => 'seller_cancel_reason_out_of_stock',
        self::TYPE_SHIPPING_CHANNEL_ERROR => 'seller_cancel_reason_wrong_price',
        self::TYPE_ADDRESS_NOT_DELIVER    => 'seller_cancel_paid_reason_address_not_deliver',
        self::TYPE_ADMIN_DELETE           => 'seller_cancel_paid_reason_buyer_requested_cancellation',
    ];


    /**
     * @desc 请求取消一件代发订单
     *
     * @param  TkOriginalOrder  $tkOriginalOrder
     * @param  OutboundOrder    $outboundOrder
     * @param  string           $cancelType
     *
     * @throws LogicException
     */
    public static function requestCancelOrder(TkOriginalOrder $tkOriginalOrder, OutboundOrder $outboundOrder, string $cancelType): void
    {
        $shopInfo = $tkOriginalOrder->thirdPartyShopInfo;
        $skuInfo = collect($tkOriginalOrder->line_items)->groupBy('sku_id')->map(fn($item, $key) => ['sku_id' => (string)$key,'quantity' => $item->count()])->toArray();

        $postData = [
            'order_id' => $tkOriginalOrder->tk_order_id,
            'skus' => array_values($skuInfo),
            'order_line_item_ids' => collect($tkOriginalOrder->line_items)->pluck('id')->toArray(),
            'cancel_reason' => self::getCancelReason($cancelType),
        ];
        $append = [
            'original_order' => $tkOriginalOrder,
            'outbound_order' => $outboundOrder
        ];

        $res = TikTokHttp::sendRequest('request-cancel-order', $shopInfo, [], $postData, $append, Feishu::LEVEL_ERROR);

        if ($res['success'] !== true) {
            throw new LogicException("取消订单失败：" . $res['msg']);
        }

        if ($cancelType == self::TYPE_ADMIN_DELETE) {
            // 保存订单状态为管理员删单
            $tkOriginalOrder->state = TkOriginalOrder::STATE_ADMIN_DELETE;
            $tkOriginalOrder->save();
        }

        // 后续订单删除逻辑在订单取消的 Webhook 中执行
    }


    /**
     * @desc 请求取消三方上传单订单
     *
     * @param  TkOriginalOrder    $tkOriginalOrder
     * @param  BulkOutboundOrder  $outboundOrder
     * @param  string             $cancelType
     *
     * @throws LogicException
     */
    public static function requestCancelBulkOrder(TkOriginalOrder $tkOriginalOrder, BulkOutboundOrder $outboundOrder, string $cancelType): void
    {
        $shopInfo = $tkOriginalOrder->thirdPartyShopInfo;
        $skuInfo = collect($tkOriginalOrder->line_items)->groupBy('sku_id')->map(fn($item, $key) => ['sku_id' => (string)$key,'quantity' => $item->count()])->toArray();

        $postData = [
            'order_id' => $tkOriginalOrder->tk_order_id,
            'skus' => array_values($skuInfo),
            'order_line_item_ids' => collect($tkOriginalOrder->line_items)->pluck('id')->toArray(),
            'cancel_reason' => self::getCancelReason($cancelType),
        ];
        $append = [
            'original_order' => $tkOriginalOrder,
            'outbound_order' => $outboundOrder
        ];

        $res = TikTokHttp::sendRequest('request-cancel-bulk-order', $shopInfo, [], $postData, $append, Feishu::LEVEL_ERROR);

        if ($res['success'] !== true) {
            throw new LogicException("取消订单失败：" . $res['msg']);
        }

        if ($cancelType == self::TYPE_ADMIN_DELETE) {
            // 保存订单状态为管理员删单
            $tkOriginalOrder->state = TkOriginalOrder::STATE_ADMIN_DELETE;
            $tkOriginalOrder->save();
        }

        // 后续订单删除逻辑在订单取消的 Webhook 中执行
    }


    /**
     * @desc 删除订单 - TK订单和至美通订单
     *
     * @param  Collection $tkOrders
     *
     * @throws LogicException
     */
    public static function cancelOrder(Collection $tkOrders): void
    {
        // 更新订单状态
        $res = PullOrdersLogic::getOrderDetail($tkOrders);
        if ($res['success'] !== true) {
            throw new LogicException("更新订单详情失败：" . $res['msg']);
        }
        $updatedIds = collect($res['orders'])->pluck('id')->toArray();
        $orderIds = $tkOrders->pluck('tk_order_id')->toArray();
        $diff = array_diff($updatedIds, $orderIds);
        if (count($diff) > 0) {
            throw new LogicException("Tk订单更新有误，原始订单ID:" . join(',', $orderIds) . ",更新订单ID:" . join(',', $updatedIds));
        }

        // 至美通订单通过TK订单关联关系查询
        $outboundOrders = collect();
        $tkOrders->map(function ($tkOrder) use (&$outboundOrders) {
            /** @var TkOriginalOrder $tkOrder */
            $tkOrder->refresh();
            if ($tkOrder->status !== 'CANCELLED') {
                throw new LogicException("尝试删除未取消的订单：" . $tkOrder->id);
            }
            if ($tkOrder->shipping_type == TkOriginalOrder::SHIPPING_TYPE_SELLER) {
                // 解除关联
                $tkOrder->outboundOrders()->detach($tkOrder->outboundOrders->pluck('id')->toArray());
                // 将关联的至美通订单加入待删除列表, 并确保唯一性
                $outboundOrders = $outboundOrders->union($tkOrder->outboundOrders()->get());
            }
            if ($tkOrder->shipping_type == TkOriginalOrder::SHIPPING_TYPE_TIKTOK) {
                $tkOrder->BulkOutboundOrders()->detach($tkOrder->BulkOutboundOrders->pluck('id')->toArray());
                $outboundOrders = $outboundOrders->union($tkOrder->BulkOutboundOrders()->get());
            }
            $tkOrder->delete();
        });

        // 批量删除至美通订单
        $outboundOrders->map(function ($outboundOrder) {
            // TODO: ZIPTO 订单出库后无法删除，但TK单仍可取消
            $outboundOrder->delete();
        });
    }


    /**
     * @desc 获取取消原因
     *
     * @param  string           $cancelType
     *
     * @return string
     */
    public static function getCancelReason(string $cancelType): string
    {
        return self::CANCEL_REASON_LIST[$cancelType] ?? '';
    }


    /**
     * @desc 获取取消原因
     *
     * @param  string           $cancelType
     *
     * @return string
     */
    public static function getCancelState(string $cancelType): string
    {
        if ($cancelType == self::TYPE_ADMIN_DELETE) {
            return TkOriginalOrder::STATE_ADMIN_DELETE;
        }
        return TkOriginalOrder::STATE_EXCEPTION;
    }
}
