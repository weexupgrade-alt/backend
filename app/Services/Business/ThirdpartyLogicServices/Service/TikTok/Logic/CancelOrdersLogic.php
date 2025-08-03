<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\TikTok\Logic;

use App\Exceptions\LogicException;
use App\Models\Tiktok\ThirdPartyShopInfo;
use App\Models\Tiktok\TkOriginalOrder;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\TikTok\Http\TikTokHttp;
use App\Services\Internal\Notify\Feishu;

// @codingStandardsIgnoreStart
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
     * @param  ThirdPartyShopInfo  $shopInfo
     * @param  TkOriginalOrder     $tkOriginalOrder
     * @param  OutboundOrder       $outboundOrder
     * @param  string              $cancelType
     *
     * @return array
     */
    public static function requestCancelOrder(ThirdPartyShopInfo $shopInfo, TkOriginalOrder $tkOriginalOrder, OutboundOrder $outboundOrder, string $cancelType): array
    {
        // $skuInfo = collect($tkOriginalOrder->line_items)
        //     ->groupBy('sku_id')
        //     ->map(fn ($item, $key) => ['sku_id' => (string)$key, 'quantity' => $item->count()])
        //     ->values()
        //     ->toArray();

        $postData = [
            'order_id'      => $tkOriginalOrder->tk_order_id,
            // 'skus'                => $skuInfo,
            // 'order_line_item_ids' => collect($tkOriginalOrder->line_items)->pluck('id')->values()->toArray(),
            'cancel_reason' => self::getCancelReason($cancelType),
        ];
        $append = [
            'original_order' => $tkOriginalOrder,
            'outbound_order' => $outboundOrder
        ];

        /** @psalm-suppress UndefinedClass */
        return TikTokHttp::sendRequest('request-cancel-order', $shopInfo, [], $postData, $append, Feishu::LEVEL_ERROR);

        // if (!$res['success']) {
        //     throw new LogicException("至美通请求tk取消一件代发订单失败：" . $res['msg']);
        // }
        //
        // if ($cancelType == self::TYPE_ADMIN_DELETE) {
        //     // 保存订单状态为管理员删单
        //     $tkOriginalOrder->state = TkOriginalOrder::STATE_ADMIN_DELETE;
        //     $tkOriginalOrder->save();
        // }
        // 后续订单删除逻辑在订单取消的 Webhook 中执行
    }


    /**
     * @desc 请求取消三方上传单订单
     *
     * @param  ThirdPartyShopInfo  $shopInfo
     * @param  TkOriginalOrder     $tkOriginalOrder
     * @param  OutboundOrder   $outboundOrder
     * @param  string              $cancelType
     *
     * @return array
     */
    public static function requestCancelBulkOrder(ThirdPartyShopInfo $shopInfo, TkOriginalOrder $tkOriginalOrder, OutboundOrder $outboundOrder, string $cancelType): array
    {
        // $skuInfo = collect($tkOriginalOrder->line_items)
        //     ->groupBy('sku_id')
        //     ->map(fn ($item, $key) => ['sku_id' => (string)$key, 'quantity' => $item->count()])
        //     ->values()
        //     ->toArray();

        $postData = [
            'order_id'      => $tkOriginalOrder->tk_order_id,
            // 'skus'                => $skuInfo,
            // 'order_line_item_ids' => collect($tkOriginalOrder->line_items)->pluck('id')->values()->toArray(),
            'cancel_reason' => self::getCancelReason($cancelType),
        ];

        $append = [
            'original_order' => $tkOriginalOrder,
            'outbound_order' => $outboundOrder
        ];

        /** @psalm-suppress UndefinedClass */
        return TikTokHttp::sendRequest('request-cancel-bulk-order', $shopInfo, [], $postData, $append, Feishu::LEVEL_ERROR);

        // if (!$res['success']) {
        //     throw new LogicException("至美通请求tk取消三方上传订单失败：" . $res['msg']);
        // }
        //
        // if ($cancelType == self::TYPE_ADMIN_DELETE) {
        //     // 保存订单状态为管理员删单
        //     $tkOriginalOrder->state = TkOriginalOrder::STATE_ADMIN_DELETE;
        //     $tkOriginalOrder->save();
        // }
        // 后续订单删除逻辑在订单取消的 Webhook 中执行
    }


    /**
     * @desc 删除订单 - TK订单和至美通订单
     *
     * @param  TkOriginalOrder  $tkOrder
     * @param  string           $tag
     *
     * @throws LogicException
     */
    public static function bulkCancelOrder(TkOriginalOrder $tkOrder, string $tag): void
    {
        // 更新订单状态
        $res = PullOrdersLogic::getOrderDetail(collect([$tkOrder]));
        if (!$res['success']) {
            throw new LogicException("更新订单详情失败：" . $res['msg']);
        }

        $updatedIds = collect($res['orders'])->pluck('id')->toArray();
        $orderIds = [$tkOrder->tk_order_id];
        if (array_diff($updatedIds, $orderIds)) {
            throw new LogicException("Tk订单更新有误,原始订单ID:" . join(',', $orderIds) . ",更新订单ID:" . join(',', $updatedIds));
        }

        $tkOrder->refresh();                    # 取消刷新订单以后tag会被覆盖为none
        if ($tkOrder->status !== 'CANCELLED') {
            throw new LogicException("尝试删除未取消的订单：" . $tkOrder->id);
        }

        if (strtolower($tag) == strtolower(TkOriginalOrder::COMBINE_TAG)) {
            $bulkOutboundOrder = $tkOrder->bulkOutboundOrders()->first();
            if ($tkOrder->state !== TkOriginalOrder::STATE_ADMIN_DELETE && !$bulkOutboundOrder->canDelete()) {
                throw new LogicException("tk店主尝试删除不在至美通可删除状态范围内的订单：" . $bulkOutboundOrder->id);
            }
            // 合单 一个出库单对应多个tk订单
            $bulkOutboundOrder->tkOriginalOrder->each(function ($tkOriginalOrder) use ($bulkOutboundOrder) {
                // 解除订单关联
                $tkOriginalOrder->bulkOutboundOrders()->detach($bulkOutboundOrder->id);
                // 如果订单状态不是管理员删单
                if ($tkOriginalOrder->state !== TkOriginalOrder::STATE_ADMIN_DELETE) {
                    // 标记订单为package_change
                    $tkOriginalOrder->state = TkOriginalOrder::STATE_PACKAGE_CHANGE;
                    $tkOriginalOrder->abnormal_reason = '三方带面单-合并单其中一个订单被取消';
                    $tkOriginalOrder->save();
                }
            });
            // 删除tk订单
            $tkOrder->delete();
            // 删除出库单
            $bulkOutboundOrder->delete();
        } else {
            if ($tkOrder->state !== TkOriginalOrder::STATE_ADMIN_DELETE) {
                /** @psalm-suppress UndefinedMagicPropertyFetch */
                $canNotDelete = $tkOrder->bulkOutboundOrders->contains(function ($bulkOutboundOrder) {
                    return !$bulkOutboundOrder->canDelete();
                });
                if ($canNotDelete) {
                    // 非管理员删单 && 出库单状态不在可删除状态内
                    throw new LogicException("tk店主尝试删除不在至美通可删除状态范围内的订单：" . $tkOrder->bulkOutboundOrders->pluck('id')->implode(','));
                }
            }
            // 拆单 一个tk订单对应多个出库单 删除被拆到的出库单
            /** @psalm-suppress UndefinedMagicPropertyFetch */
            $tkOrder->bulkOutboundOrders->each(function ($bulkOutboundOrder) use ($tkOrder) {
                // 解除关联
                $tkOrder->bulkOutboundOrders()->detach($bulkOutboundOrder->id);
                // 删除出库单
                $bulkOutboundOrder->delete();
                // TODO 是不是可能有的出库单无法被删除的情况？如果请求是来自于tk那不会存在这个问题，上面已经判断过了，但是如果是来自于至美通的管理员删单，有可能被拆的单存在订单状态差异较大的问题
            });
            // 删除tk订单
            $tkOrder->delete();
        }
    }


    /**
     * @desc 删除订单 - TK订单和至美通订单
     *
     * @param  TkOriginalOrder  $tkOrder
     * @param  string           $tag
     *
     * @throws LogicException
     */
    public static function cancelOrder(TkOriginalOrder $tkOrder, string $tag): void
    {
        // 更新订单状态
        $res = PullOrdersLogic::getOrderDetail(collect([$tkOrder]));
        if (!$res['success']) {
            throw new LogicException("更新订单详情失败：" . $res['msg']);
        }

        $updatedIds = collect($res['orders'])->pluck('id')->toArray();
        $orderIds = [$tkOrder->tk_order_id];
        if (array_diff($updatedIds, $orderIds)) {
            throw new LogicException("Tk订单更新有误,原始订单ID:" . join(',', $orderIds) . ",更新订单ID:" . join(',', $updatedIds));
        }

        $tkOrder->refresh();
        if ($tkOrder->status !== 'CANCELLED') {
            throw new LogicException("尝试删除未取消的订单：" . $tkOrder->id);
        }

        if (strtolower($tag) == strtolower(TkOriginalOrder::COMBINE_TAG)) {
            $outboundOrder = $tkOrder->outboundOrders()->first();
            // 非管理员删单 && 出库单状态不在可删除状态内
            if ($tkOrder->state !== TkOriginalOrder::STATE_ADMIN_DELETE && !in_array($outboundOrder->state, OutboundOrder::canDeleteStates())) {
                throw new LogicException("tk店主尝试删除不在至美通可删除状态范围内的订单：" . $outboundOrder->id);
            }
            // 合单 一个出库单对应多个tk订单
            $outboundOrder->tkOriginalOrder->each(function ($tkOriginalOrder) use ($outboundOrder) {
                // 解除订单关联
                $tkOriginalOrder->outboundOrders()->detach($outboundOrder->id);
                // 如果订单状态不是管理员删单
                if ($tkOriginalOrder->state !== TkOriginalOrder::STATE_ADMIN_DELETE) {
                    // 标记订单为package_change
                    $tkOriginalOrder->state = TkOriginalOrder::STATE_PACKAGE_CHANGE;
                    $tkOriginalOrder->abnormal_reason = '一件代发-合并单其中一个订单被取消';
                    $tkOriginalOrder->save();
                }
            });
            // 删除tk订单
            $tkOrder->delete();
            // 删除出库单
            $outboundOrder->delete();
        } else {
            if ($tkOrder->state !== TkOriginalOrder::STATE_ADMIN_DELETE) {
                /** @psalm-suppress UndefinedMagicPropertyFetch */
                $canNotDelete = $tkOrder->outboundOrders->pluck('state')->contains(function ($state) {
                    return !in_array($state, OutboundOrder::canDeleteStates());
                });
                if ($canNotDelete) {
                    // 非管理员删单 && 出库单状态不在可删除状态内
                    throw new LogicException("tk店主尝试删除不在至美通可删除状态范围内的订单：" . $tkOrder->outboundOrders->pluck('id')->implode(','));
                }
            }
            // 拆单 一个tk订单对应多个出库单 删除被拆到的出库单
            /** @psalm-suppress UndefinedMagicPropertyFetch */
            $tkOrder->outboundOrders->each(function ($outboundOrder) use ($tkOrder) {
                // 解除关联
                $tkOrder->outboundOrders()->detach($outboundOrder->id);
                // 删除出库单
                $outboundOrder->delete();
                // TODO 是不是可能有的出库单无法被删除的情况？如果请求是来自于tk那不会存在这个问题，上面已经判断过了，但是如果是来自于至美通的管理员删单，有可能被拆的单存在订单状态差异较大的问题
            });
            // 删除tk订单
            $tkOrder->delete();
        }
    }


    /**
     * @desc 获取取消原因
     *
     * @param  string  $cancelType
     *
     * @return string
     */
    public static function getCancelReason(string $cancelType): string
    {
        return self::CANCEL_REASON_LIST[$cancelType] ?? '';
    }
}
// @codingStandardsIgnoreEnd
