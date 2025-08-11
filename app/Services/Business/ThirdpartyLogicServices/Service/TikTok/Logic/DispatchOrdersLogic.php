<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\TikTok\Logic;

use App\Helper;
use App\Jobs\Tiktok\OrderConfirmStatus;
use App\Models\Tiktok\ThirdPartyShopCommodityMap;
use App\Models\Tiktok\TkOriginalOrder;
use App\OutboundOrder;
use App\Services\Business\Notify\TikTokNotify;
use App\Services\Business\ThirdpartyLogicServices\Repository\Abstract\InternalService;
use App\Services\Business\ThirdpartyLogicServices\Repository\Business\OutboundOrderService;
use App\Services\Business\ThirdpartyLogicServices\Service\TikTok\Exceptions\TiktokException;
use App\Services\Business\ThirdpartyLogicServices\Service\TikTok\Tools\TikTokTools;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

// @codingStandardsIgnoreStart
class DispatchOrdersLogic
{
    // 国家代码
    public static array $country = [
        'United States' => 'US',
    ];


    /**
     * @desc 分发tk小包普通订单
     *
     * @param  TkOriginalOrder  $order
     *
     * @return void
     * @throws Throwable
     */
    public static function shipBySellerNormalOrder(TkOriginalOrder $order): void
    {
        /** @psalm-suppress UndefinedMagicPropertyFetch */
        $shopInfo = $order->thirdPartyShopInfo;
        try {
            DB::beginTransaction();

            // 至美通出库单数据
            $data = [
                'user_id'              => $shopInfo->user_id,
                'warehouse_id'         => TikTokTools::getWarehouse($order->warehouse_code)->id,
                'ref_no'               => 'tiktok一件代发-普通单-出库单-' . $order->tk_order_id,
                'shipping_channel_key' => '',                                                       # 分包之后计算获取
                'is_sigcon'            => false,
                'remark'               => 'tiktok一件代发-普通单-出库单-' . $order->tk_order_id,
                'items'                => [],
            ];

            // 地址信息
            $consignee = $order->recipient_address;
            $address = [
                'country'      => $consignee['region_code'],
                'contact_name' => $consignee['name'],
                'phone'        => $consignee['phone_number'] ?? '',
                'street1'      => $consignee['address_line1'],
                'street2'      => $consignee['address_line2'] ?? '',
                'street3'      => $consignee['address_line3'] ?? '',
                'state'        => $consignee['district_info'][1]['address_name'] ?? '',
                'city'         => $consignee['district_info'][3]['address_name'] ?? '',
                'postal_code'  => $consignee['postal_code'],
                'email'        => $consignee['email'] ?? '',
            ];
            $data['address'] = $address;
            /** @psalm-suppress UndefinedMagicPropertyFetch */
            auth()->login($order->user);

            $allTkSkuIds = collect($order->line_items)->pluck('sku_id')->unique();
            $bulkCommoditiesSkuMap = ThirdPartyShopCommodityMap::whereIn('third_party_sku_id', $allTkSkuIds)
                ->where(['third_party_shop_info_id' => $shopInfo->id])
                ->where('platform', ThirdPartyShopCommodityMap::PLATFORM_TIKTOK)
                ->get()
                ->keyBy('third_party_sku_id');
            $lienItems = collect($order->line_items);
            $packageId = '';                        # 没有上传物流单号的时候接口里拿不到包裹 ID

            $package = [
                'package_id'             => $packageId,
                'line_items_id'          => $lienItems->pluck('id')->toArray(),
                'tracking_number'        => '',             # 一件代发单分发的时候没有物流单号
                'shipping_provider_id'   => '',             # 一件代发单分发的时候没有物流商
                'shipping_provider_name' => '',             # 一件代发单分发的时候没有物流商
                'items'                  => $lienItems->groupBy('sku_id')->map(function (Collection $lineItems, string $skuId) use ($bulkCommoditiesSkuMap) {
                    $bulkCommodity = $bulkCommoditiesSkuMap->get($skuId);
                    if (!$bulkCommodity) {
                        throw new TiktokException(TiktokException::COMMODITY_NOT_BIND['msg'], TiktokException::COMMODITY_NOT_BIND['code']);
                    }

                    return [
                        'key'   => $bulkCommodity->local_sku_id,
                        'count' => $lineItems->count(),
                    ];
                }),
            ];
            $data['items'] = $package['items']->values()->toArray();
            $shippingChannelKey = ShippingChannelLogic::getShippingChannelKey($order, $address, $package);
            $data['shipping_channel_key'] = $shippingChannelKey;

            /** @var OutboundOrderService $service */
            $service = InternalService::getService(InternalService::TYPE_OUTBOUNT_ORDER);
            $outboundOrder = $service::store($data);

            // 中间表记录关联
            /** @psalm-suppress UndefinedMagicPropertyFetch */
            $outboundOrder->tkOriginalOrder()->attach($order->id, [
                'user_id'                => $order->user_id,
                'package_id'             => $packageId,
                'order_line_item_ids'    => $package['line_items_id'],
                'shipping_provider_id'   => $package['shipping_provider_id'],
                'shipping_provider_name' => $package['shipping_provider_name'],
                'split_or_combine_tag'   => TkOriginalOrder::NORMAL_TAG,
                'zipto_order_type'       => OutboundOrder::TYPE_OUTBOUND_ORDER,
                'tk_order_id'            => $order->tk_order_id,
            ]);

            // 更新订单状态
            $order->update(['state' => TkOriginalOrder::STATE_DISTRIBUTED]);
            DB::commit();

            // 分发订单确认队列
            OrderConfirmStatus::dispatch($shopInfo, collect([$order]), $outboundOrder, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('tiktok:order-confirm-status')->afterCommit();
        } catch (Throwable $e) {
            DB::rollBack();
            $order->update(['state' => TkOriginalOrder::STATE_EXCEPTION, 'abnormal_reason' => $e->getMessage() . '小包普通单分发失败：' . $e->getTraceAsString(), 'abnormal_code' => $e->getCode() ?? null]); /** @phpstan-ignore-line */
            // 飞书通知
            TikTokNotify::dispatchOrderFail($shopInfo, 'shipBySellerNormalOrder', ['msg' => $e->getMessage(), 'tk_order_id' => $order->tk_order_id, 'trace' => $e->getTraceAsString()], Feishu::LEVEL_ERROR);
        }
    }
}
// @codingStandardsIgnoreEnd
