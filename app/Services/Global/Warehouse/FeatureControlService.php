<?php

namespace App\Services\Global\Warehouse;

use App\Exceptions\LogicException;
use App\Helper;
use App\Models\WarehouseShippingChannel;
use App\OutboundOrder;
use App\ShippingChannel;
use App\Warehouse;

class FeatureControlService
{
    /**
     * 仓库功能常量
     */
    public const FEATURE_INBOUND_CREATE = 'inbound_create';// 入库单创建
    public const FEATURE_OUTBOUND_CREATE = 'outbound_create';// 出库单创建
    public const FEATURE_RETURN_CREATE = 'return_create';// 退件单创建

    /**
     * 出库单子功能常量
     */
    public const FEATURE_OUTBOUND_SUB_TYPE_MAP = [
        OutboundOrder::TYPE_OUTBOUND_ORDER => 'outbound_order',
        OutboundOrder::TYPE_CUSTOMER_LABEL => 'customer_label',
        OutboundOrder::TYPE_BILL_TO_THIRD => 'bill_to_third',
        OutboundOrder::TYPE_TRANSFER => 'transfer',
    ];

    /**
     * 业务名称映射
     */
    // @codingStandardsIgnoreStart
    public const FEATURE_NAME_MAP = [
        self::FEATURE_INBOUND_CREATE => '入库单',
        self::FEATURE_OUTBOUND_CREATE => '出库单',
        self::FEATURE_RETURN_CREATE => '退件退仓单',
    ];

    /**
     * 出库单子功能名称映射
     */
    public const FEATURE_OUTBOUND_SUB_TYPE_NAME_MAP = [
        OutboundOrder::TYPE_OUTBOUND_ORDER => '一件代发',
        OutboundOrder::TYPE_CUSTOMER_LABEL => '三方上传',
        OutboundOrder::TYPE_BILL_TO_THIRD => '三方直连',
        OutboundOrder::TYPE_TRANSFER => '批量中转',
    ];
    // @codingStandardsIgnoreEnd

    /**
     * 检查仓库是否支持特定功能
     *
     * @param int $warehouseId 仓库ID
     * @param string $feature 功能标识
     * @param string|null $subType 子类型 (如：出库单类型)
     * @throws LogicException
     */
    public static function checkWarehouseFeature(int $warehouseId, string $feature, string $subType = null)
    {
        $warehouse = Warehouse::find($warehouseId);
        if (!$warehouse) {
            return;
        }

        $config = $warehouse->feature_config ?? [];

        // 如果未配置，默认开启
        if (isset($config[$feature])) {
            $isEnabled = $config[$feature];

            if (is_array($isEnabled) && $subType) {
                // 处理子类型 (如：出库单类型)
                // 转换出库单类型为配置 key
                if ($feature === self::FEATURE_OUTBOUND_CREATE && isset(self::FEATURE_OUTBOUND_SUB_TYPE_MAP[$subType])) {
                    $configKey = self::FEATURE_OUTBOUND_SUB_TYPE_MAP[$subType];
                    // 如果子类型明确设置为 false
                    if (isset($isEnabled[$configKey]) && $isEnabled[$configKey] === false) {
                         $featureName = self::FEATURE_NAME_MAP[$feature];
                         $subTypeName = self::FEATURE_OUTBOUND_SUB_TYPE_NAME_MAP[$subType] ?? $subType;
                         throw new LogicException(Helper::trans('warehouse-not-support-sub-feature', ['code' => $warehouse->code, 'subType' => $subTypeName, 'feature' => $featureName]));
                    }
                } elseif (isset($isEnabled[$subType]) && $isEnabled[$subType] === false) {
                     // 兼容其他子类型直接使用 key 的情况
                     $featureName = self::FEATURE_NAME_MAP[$feature];
                     throw new LogicException(Helper::trans('warehouse-not-support-sub-feature', ['code' => $warehouse->code, 'subType' => $subType, 'feature' => $featureName]));
                }
            } elseif ($isEnabled === false) {
                 $featureName = self::FEATURE_NAME_MAP[$feature] ;
                 throw new LogicException(Helper::trans('warehouse-not-support-feature', ['code' => $warehouse->code, 'feature' => $featureName]));
            }
        }
    }

    /**
     * 检查渠道是否支持创建订单
     *
     * @param string $channelKey 渠道Key
     * @param string $feature 功能标识 (outbound_create | return_create)
     * @param int|null $warehouseId
     * @param string|null $subType 子类型 出库单类型
     * @throws LogicException
     */
    public static function checkChannelFeature(string $channelKey, string $feature, int $warehouseId = null, string $subType = null)
    {
        if (empty($channelKey) || $channelKey === 'truck') {//放行特殊渠道truck限制
            return;
        }

        // 检查仓库维度的渠道配置
        if ($warehouseId) {
            $channelsConfig = WarehouseShippingChannel::getWarehouseChannelsConfig($warehouseId);
            $warehouseChannel = $channelsConfig[$channelKey] ?? null;

            if ($warehouseChannel) {
                if ($feature === self::FEATURE_OUTBOUND_CREATE) {
                    if (empty($warehouseChannel['is_support_outbound_create'])) {
                        throw new LogicException(Helper::trans('warehouse-channel-not-support-outbound', ['channel' => $channelKey]));
                    }
                    // 检查子类型
                    if ($subType && !empty($warehouseChannel['supported_outbound_types'])) {
                        if (!in_array($subType, $warehouseChannel['supported_outbound_types'])) {
                            $subTypeName = self::FEATURE_OUTBOUND_SUB_TYPE_NAME_MAP[$subType] ?? $subType;
                            throw new LogicException(Helper::trans('warehouse-channel-not-support-outbound-subtype', ['channel' => $channelKey, 'subType' => $subTypeName]));
                        }
                    }
                }
                if ($feature === self::FEATURE_RETURN_CREATE && empty($warehouseChannel['is_support_return_create'])) {
                    throw new LogicException(Helper::trans('warehouse-channel-not-support-return', ['channel' => $channelKey]));
                }
            } else {
                // 如果渠道未绑定仓库，抛出异常
                throw new LogicException(Helper::trans('warehouse-channel-not-bind', ['channel' => $channelKey]));
            }
        }
    }

    /**
     * 检查仓库与渠道的绑定限制
     *
     * @param int $warehouseId 仓库ID
     * @param string $channelKey 渠道Key
     * @throws LogicException
     */
    public static function checkWarehouseChannelRestriction(int $warehouseId, string $channelKey)
    {
        if (empty($channelKey) || empty($warehouseId)) {
            return;
        }
        WarehouseShippingChannel::checkWarehouseBindChannelValid($warehouseId, $channelKey);
    }
}
