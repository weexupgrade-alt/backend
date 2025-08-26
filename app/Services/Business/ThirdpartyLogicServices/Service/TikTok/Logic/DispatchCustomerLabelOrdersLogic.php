<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\TikTok\Logic;

use App\Helper;
use App\Jobs\Tiktok\CustomerLabelOrderConfirmStatus;
use App\Models\Tiktok\ThirdPartyShopCommodityMap;
use App\Models\Tiktok\TkOriginalOrder;
use App\OutboundOrder;
use App\Services\Business\Notify\TikTokNotify;
use App\Services\Business\ThirdpartyLogicServices\Repository\Abstract\InternalService;
use App\Services\Business\ThirdpartyLogicServices\Repository\Business\CustomerLabelOrderService;
use App\Services\Business\ThirdpartyLogicServices\Service\TikTok\Exceptions\TiktokException;
use App\Services\Business\ThirdpartyLogicServices\Service\TikTok\Http\TikTokHttp;
use App\Services\Business\ThirdpartyLogicServices\Service\TikTok\Tools\TikTokTools;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

// @codingStandardsIgnoreStart
class DispatchCustomerLabelOrdersLogic
{
    use TikTokHttp;


    /**
     * @desc   分发 SHIPPING_TYPE_TIKTOK 拆单订单
     *
     * @param  TkOriginalOrder  $order
     *
     * @return void
     * @throws Throwable
     */
    public static function shipByTkSplitOrder(TkOriginalOrder $order): void
    {
        // 最小事务单元-一个tk订单就是一个事务单元
        /** @psalm-suppress UndefinedMagicPropertyFetch */
        $shopInfo = $order->thirdPartyShopInfo;
        try {
            DB::beginTransaction();
            $shippingProviderName = $order->shipping_provider;
            $checkBulkSupportLogisticsProduct = TikTokTools::checkBulkSupportLogisticsProduct($order->warehouse_code, $shippingProviderName);
            if (!$checkBulkSupportLogisticsProduct) {
                throw new TiktokException(TiktokException::UN_SUPPORT_LOGISTICS_PRODUCT['msg'], TiktokException::UN_SUPPORT_LOGISTICS_PRODUCT['code']);
            }
            $warehouseId = TikTokTools::getWarehouse($order->warehouse_code)->id;
            $userId = $order->user_id;
            $refNo = 'tiktok平台自提-上传-拆分单-出库单-' . $order->tk_order_id;        // 参考号非必填，这里写tk的订单号
            $deliveries = [
                'reference_1' => 'tiktok平台自提-上传-拆分单-出库单-' . $order->tk_order_id,
            ];
            // 拿到当前订单里所有的tk_sku_id
            $allTkSkuIds = collect($order->line_items)->pluck('sku_id')->unique();
            // 去映射表查商品在至美通里的id
            $bulkCommoditiesSkuMap = ThirdPartyShopCommodityMap::whereIn('third_party_sku_id', $allTkSkuIds)
                ->where(['third_party_shop_info_id' => $shopInfo->id])
                ->where('platform', ThirdPartyShopCommodityMap::PLATFORM_TIKTOK)
                ->get()
                ->keyBy('third_party_sku_id');

            // 三方单肯定有package_id，所以这里直接按package_id分组
            $packages = collect($order->line_items)
                ->groupBy('package_id')
                ->map(function (Collection $items, string $packageId) use ($bulkCommoditiesSkuMap) {
                    return [
                        'package_id'             => $packageId,
                        'lien_items_id'          => $items->pluck('id')->toArray(),
                        'tracking_number'        => $items->first()['tracking_number'],
                        'shipping_provider_id'   => $items->first()['shipping_provider_id'],
                        'shipping_provider_name' => $items->first()['shipping_provider_name'],
                        'items'                  => $items->groupBy('sku_id')->map(function (Collection $lineItems, string $skuId) use ($bulkCommoditiesSkuMap) {
                            $bulkCommodity = $bulkCommoditiesSkuMap->get($skuId);
                            if (!$bulkCommodity) {
                                throw new TiktokException(TiktokException::COMMODITY_NOT_BIND['msg'], TiktokException::COMMODITY_NOT_BIND['code']);
                            }

                            return [
                                'id'    => $bulkCommodity->local_sku_id,
                                'count' => $lineItems->count(),
                            ];
                        }),
                    ];
                });

            $bulkOrders = $packages->map(function ($package, string $packageId) use ($shopInfo, $warehouseId, $userId, $refNo, $deliveries, $order) {
                $boxes = [
                    [
                        "_id"                => $packageId,
                        'items'              => $package['items']->values()->toArray(),
                        'label_image_base64' => TikTokTools::getLabelImageBase64($shopInfo, $packageId),
                        'tracking_no'        => $package['tracking_number'],
                    ]
                ];
                // 构造存储数据
                $data = [
                    'warehouse_id' => $warehouseId,
                    'order_type'   => OutboundOrder::TYPE_CUSTOMER_LABEL,
                    'is_transport' => false,
                    'user_id'      => $userId,
                    'ref_no'       => $refNo,
                    'deliveries'   => $deliveries,
                    'boxes'        => $boxes
                ];
                // 模拟用户登录
                /** @psalm-suppress UndefinedMagicPropertyFetch */
                auth()->login($order->user);
                // 创建大宗三方出库单
                /** @var CustomerLabelOrderService $service */
                $service = InternalService::getService(InternalService::TYPE_CUSTOMER_LABEL);
                $bulkOrder = $service::store($data);

                // 中间表记录关联
                $bulkOrder->tkOriginalOrder()->attach($order->id, [
                    'user_id'                => $userId,
                    'package_id'             => $packageId,
                    'order_line_item_ids'    => $package['lien_items_id'],
                    'shipping_provider_id'   => $package['shipping_provider_id'],
                    'shipping_provider_name' => $package['shipping_provider_name'],
                    'split_or_combine_tag'   => TkOriginalOrder::SPLIT_TAG,
                    'zipto_order_type'       => OutboundOrder::TYPE_CUSTOMER_LABEL,
                    'tk_order_id'            => $order->tk_order_id,
                    'tracking_number'        => $package['tracking_number'],
                ]);

                return $bulkOrder;
            });

            // 更新订单状态为已分发
            $order->update(['state' => TkOriginalOrder::STATE_DISTRIBUTED]);
            DB::commit();

            // 确认大宗出库单状态
            $bulkOrders->each(function (OutboundOrder $bulkOutboundOrder) use ($order, $shopInfo) {
                CustomerLabelOrderConfirmStatus::dispatch($shopInfo, collect([$order]), $bulkOutboundOrder, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('tiktok:bulk-order-confirm-status')->afterCommit();
            });
        } catch (Throwable $e) {
            DB::rollBack();
            // 标记订单为异常
            $order->update(['state' => TkOriginalOrder::STATE_EXCEPTION, 'abnormal_reason' => $e->getMessage() . '三方上传拆单分发失败：' . $e->getTraceAsString(), 'abnormal_code' => $e->getCode() ?? null]); /** @phpstan-ignore-line */
            TikTokNotify::dispatchOrderFail($shopInfo, 'shipByTkSplitOrder', ['msg' => $e->getMessage(), 'tk_order_id' => $order->tk_order_id, 'trace' => $e->getTraceAsString()], Feishu::LEVEL_ERROR);
        }
    }


    /**
     * @desc   分发 SHIPPING_TYPE_TIKTOK 合单订单
     *
     * @param  Collection  $orders
     * @param  string      $packageId
     *
     * @return void
     * @throws Throwable
     */
    public static function shipByTkCombineOrder(Collection $orders, string $packageId): void
    {
        $shopInfo = $orders->first()->thirdPartyShopInfo;
        try {
            DB::beginTransaction();
            // 检查所有的tk订单的仓库id是否一致
            $warehouseIds = $orders->pluck('warehouse_code')->unique();
            if ($warehouseIds->count() !== 1) {
                throw new TiktokException(TiktokException::MORE_THAN_ONE_WAREHOUSE['msg'], TiktokException::MORE_THAN_ONE_WAREHOUSE['code']);
            }
            $warehouseCode = $orders->first()->warehouse_code;
            $shippingProviderName = $orders->first()->shipping_provider;
            $checkBulkSupportLogisticsProduct = TikTokTools::checkBulkSupportLogisticsProduct($warehouseCode, $shippingProviderName);
            if (!$checkBulkSupportLogisticsProduct) {
                throw new TiktokException(TiktokException::UN_SUPPORT_LOGISTICS_PRODUCT['msg'], TiktokException::UN_SUPPORT_LOGISTICS_PRODUCT['code']);
            }
            $warehouseId = TikTokTools::getWarehouse($orders->first()->warehouse_code)->id;
            $userId = $orders->first()->user_id;
            $refNo = 'tiktok平台自提-上传-合并单-出库单-' . $orders->pluck('tk_order_id')->implode('-');        // 参考号非必填，这里写tk的订单号
            $deliveries = [
                'reference_1' => 'tiktok平台自提-上传-合并单-出库单-' . $orders->pluck('tk_order_id')->implode('-'),
            ];

            // 拿到当前订单里所有的tk_sku_id
            $allTkSkuIds = $orders->pluck('line_items.*.sku_id')->flatten()->unique();

            // 去映射表查商品在至美通里的id
            $bulkCommoditiesSkuMap = ThirdPartyShopCommodityMap::whereIn('third_party_sku_id', $allTkSkuIds)
                ->where(['third_party_shop_info_id' => $shopInfo->id])
                ->where('platform', ThirdPartyShopCommodityMap::PLATFORM_TIKTOK)
                ->get()
                ->keyBy('third_party_sku_id');
            $lienItems = $orders->pluck('line_items')->flatten(1);

            // 构建包裹数据
            $package = [
                'package_id'             => $packageId,
                'line_items_id'          => $lienItems->pluck('id')->toArray(),
                'tracking_number'        => $lienItems->first()['tracking_number'],
                'shipping_provider_id'   => $lienItems->first()['shipping_provider_id'],
                'shipping_provider_name' => $lienItems->first()['shipping_provider_name'],
                'items'                  => $lienItems->groupBy('sku_id')->map(function (Collection $lineItems, string $skuId) use ($bulkCommoditiesSkuMap) {
                    $bulkCommodity = $bulkCommoditiesSkuMap->get($skuId);
                    if (!$bulkCommodity) {
                        throw new TiktokException(TiktokException::COMMODITY_NOT_BIND['msg'], TiktokException::COMMODITY_NOT_BIND['code']);
                    }

                    return [
                        'id'    => $bulkCommodity->local_sku_id,
                        'count' => $lineItems->count(),
                    ];
                }),
            ];

            $boxes = [
                [
                    "_id"                => $packageId,
                    'items'              => $package['items']->values()->toArray(),
                    'label_image_base64' => TikTokTools::getLabelImageBase64($shopInfo, $packageId),
                    'tracking_no'        => $package['tracking_number'],
                ]
            ];

            // 构造存储数据
            $data = [
                'warehouse_id' => $warehouseId,
                'order_type'   => OutboundOrder::TYPE_CUSTOMER_LABEL,
                'is_transport' => false,
                'user_id'      => $userId,
                'ref_no'       => $refNo,
                'deliveries'   => $deliveries,
                'boxes'        => $boxes
            ];
            // 模拟用户登录
            auth()->login($orders->first()->user);
            // 创建大宗三方出库单
            /** @var CustomerLabelOrderService $service */
            $service = InternalService::getService(InternalService::TYPE_CUSTOMER_LABEL);
            $bulkOrder = $service::store($data);

            // 中间表记录关联
            $orders->each(function (TkOriginalOrder $tkOriginalOrder) use ($bulkOrder, $userId, $packageId, $package) {
                $bulkOrder->tkOriginalOrder()->attach($tkOriginalOrder->id, [
                    'user_id'                => $userId,
                    'package_id'             => $packageId,
                    'order_line_item_ids'    => $package['line_items_id'],
                    'shipping_provider_id'   => $package['shipping_provider_id'],
                    'shipping_provider_name' => $package['shipping_provider_name'],
                    'split_or_combine_tag'   => TkOriginalOrder::COMBINE_TAG,
                    'zipto_order_type'       => OutboundOrder::TYPE_CUSTOMER_LABEL,
                    'tk_order_id'            => $tkOriginalOrder->tk_order_id,
                    'tracking_number'        => $package['tracking_number'],
                ]);
            });

            // 更新所有订单状态为已分发
            $orders->each(fn (TkOriginalOrder $order) => $order->update(['state' => TkOriginalOrder::STATE_DISTRIBUTED]));
            DB::commit();

            // 确认大宗出库单状态
            CustomerLabelOrderConfirmStatus::dispatch($shopInfo, $orders, $bulkOrder, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('tiktok:bulk-order-confirm-status')->afterCommit();
        } catch (Throwable $e) {
            DB::rollBack();
            // 标记订单为异常
            $orders->each(function (TkOriginalOrder $order) use ($e) {
                $order->update(['state' => TkOriginalOrder::STATE_EXCEPTION, 'abnormal_reason' => $e->getMessage() . '三方上传合单分发失败：' . $e->getTraceAsString(), 'abnormal_code' => $e->getCode() ?? null]); /** @phpstan-ignore-line */
            });
            TikTokNotify::dispatchOrderFail($shopInfo, 'shipByTkCombineOrder', ['msg' => $e->getMessage(), 'tk_order_id' => $orders->pluck('tk_order_id')->toArray(), 'trace' => $e->getTraceAsString()], Feishu::LEVEL_ERROR);
        }
    }


    /**
     * @desc   分发 SHIPPING_TYPE_TIKTOK 普通订单
     *
     * @param  TkOriginalOrder  $order
     *
     * @return void
     * @throws Throwable
     */
    public static function shipByTkNormalOrder(TkOriginalOrder $order): void
    {
        // 最小事务单元-一个tk订单就是一个事务单元
        /** @psalm-suppress UndefinedMagicPropertyFetch */
        $shopInfo = $order->thirdPartyShopInfo;
        try {
            DB::beginTransaction();
            $shippingProviderName = $order->shipping_provider;
            $checkBulkSupportLogisticsProduct = TikTokTools::checkBulkSupportLogisticsProduct($order->warehouse_code, $shippingProviderName);
            if (!$checkBulkSupportLogisticsProduct) {
                throw new TiktokException(TiktokException::UN_SUPPORT_LOGISTICS_PRODUCT['msg'], TiktokException::UN_SUPPORT_LOGISTICS_PRODUCT['code']);
            }
            $warehouseId = TikTokTools::getWarehouse($order->warehouse_code)->id;
            $userId = $order->user_id;
            $refNo = 'tiktok平台自提-上传-普通单-出库单-' . $order->tk_order_id;        // 参考号非必填，这里写tk的订单号
            $deliveries = [
                'reference_1' => 'tiktok平台自提-上传-普通单-出库单-' . $order->tk_order_id,
            ];
            // 拿到当前订单里所有的tk_sku_id
            $allTkSkuIds = collect($order->line_items)->pluck('sku_id')->unique();
            // 去映射表查商品在至美通里的id
            $bulkCommoditiesSkuMap = ThirdPartyShopCommodityMap::whereIn('third_party_sku_id', $allTkSkuIds)
                ->where(['third_party_shop_info_id' => $shopInfo->id])
                ->where('platform', ThirdPartyShopCommodityMap::PLATFORM_TIKTOK)
                ->get()
                ->keyBy('third_party_sku_id');

            // 三方单肯定有package_id, 拿第一个package_id
            $lienItems = collect($order->line_items);
            $packageId = $lienItems->first()['package_id'];

            $package = [
                'package_id'             => $packageId,
                'lien_items_id'          => $lienItems->pluck('id')->toArray(),
                'tracking_number'        => $lienItems->first()['tracking_number'],
                'shipping_provider_id'   => $lienItems->first()['shipping_provider_id'],
                'shipping_provider_name' => $lienItems->first()['shipping_provider_name'],
                'items'                  => $lienItems->groupBy('sku_id')->map(function (Collection $lineItems, string $skuId) use ($bulkCommoditiesSkuMap) {
                    $bulkCommodity = $bulkCommoditiesSkuMap->get($skuId);
                    if (!$bulkCommodity) {
                        throw new TiktokException(TiktokException::COMMODITY_NOT_BIND['msg'], TiktokException::COMMODITY_NOT_BIND['code']);
                    }

                    return [
                        'id'    => $bulkCommodity->local_sku_id,
                        'count' => $lineItems->count(),
                    ];
                }),
            ];

            $boxes = [
                [
                    "_id"                => $packageId,
                    'items'              => $package['items']->values()->toArray(),
                    'label_image_base64' => TikTokTools::getLabelImageBase64($shopInfo, $packageId),
                    'tracking_no'        => $package['tracking_number'],
                ]
            ];

            // 构造存储数据
            $data = [
                'warehouse_id' => $warehouseId,
                'order_type'   => OutboundOrder::TYPE_CUSTOMER_LABEL,
                'is_transport' => false,
                'user_id'      => $userId,
                'ref_no'       => $refNo,
                'deliveries'   => $deliveries,
                'boxes'        => $boxes
            ];
            // 模拟用户登录
            /** @psalm-suppress UndefinedMagicPropertyFetch */
            auth()->login($order->user);
            // 创建大宗三方出库单
            /** @var CustomerLabelOrderService $service */
            $service = InternalService::getService(InternalService::TYPE_CUSTOMER_LABEL);
            $bulkOrder = $service::store($data);

            // 中间表记录关联
            $bulkOrder->tkOriginalOrder()->attach($order->id, [
                'user_id'                => $userId,
                'package_id'             => $packageId,
                'order_line_item_ids'    => $package['lien_items_id'],
                'shipping_provider_id'   => $package['shipping_provider_id'],
                'shipping_provider_name' => $package['shipping_provider_name'],
                'split_or_combine_tag'   => TkOriginalOrder::NORMAL_TAG,
                'zipto_order_type'       => OutboundOrder::TYPE_CUSTOMER_LABEL,
                'tk_order_id'            => $order->tk_order_id,
                'tracking_number'        => $package['tracking_number'],
            ]);

            // 更新订单状态为已分发
            $order->update(['state' => TkOriginalOrder::STATE_DISTRIBUTED]);
            DB::commit();

            // 确认大宗出库单状态
            CustomerLabelOrderConfirmStatus::dispatch($shopInfo, collect([$order]), $bulkOrder, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('tiktok:bulk-order-confirm-status')->afterCommit();
        } catch (Throwable $e) {
            DB::rollBack();
            // 标记订单为异常
            $order->update(['state' => TkOriginalOrder::STATE_EXCEPTION, 'abnormal_reason' => $e->getMessage() . '三方上传普通单分发失败：' . $e->getTraceAsString(), 'abnormal_code' => $e->getCode() ?? null]); /** @phpstan-ignore-line */
            TikTokNotify::dispatchOrderFail($shopInfo, 'shipByTkNormalOrder', ['msg' => $e->getMessage(), 'tk_order_id' => $order->tk_order_id, 'trace' => $e->getTraceAsString()], Feishu::LEVEL_ERROR);
        }
    }
}
// @codingStandardsIgnoreEnd
