<?php

namespace Tests\Unit\Services\Global\Warehouse;

use App\Exceptions\LogicException;
use App\Helper;
use App\Models\WarehouseShippingChannel;
use App\OutboundOrder;
use App\Services\Global\Warehouse\FeatureControlService;
use App\ShippingChannel;
use App\Warehouse;
use Tests\TestCase;

class FeatureControlServiceTest extends TestCase
{
    /**
     * 测试仓库功能开启时检查通过
     */
    public function testCheckWarehouseFeatureSuccess()
    {
        $warehouse = factory(Warehouse::class)->create([
            'feature_config' => [
                FeatureControlService::FEATURE_INBOUND_CREATE => true
            ]
        ]);

        // 不应抛出异常
        FeatureControlService::checkWarehouseFeature($warehouse->id, FeatureControlService::FEATURE_INBOUND_CREATE);
        $this->assertTrue(true);
    }

    /**
     * 测试仓库功能关闭时抛出异常
     */
    public function testCheckWarehouseFeatureSuccessDisabled()
    {
        $warehouse = factory(Warehouse::class)->create([
            'feature_config' => [
                FeatureControlService::FEATURE_INBOUND_CREATE => false
            ]
        ]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(Helper::trans('warehouse-not-support-feature', ['code' => $warehouse->code, 'feature' => '入库单']));
        FeatureControlService::checkWarehouseFeature($warehouse->id, FeatureControlService::FEATURE_INBOUND_CREATE);
    }

    /**
     * 测试仓库子功能类型关闭时抛出异常
     */
    public function testCheckWarehouseFeatureSuccessDisabled2()
    {
        $warehouse = factory(Warehouse::class)->create([
            'feature_config' => [
                FeatureControlService::FEATURE_OUTBOUND_CREATE => [
                    'outbound_order' => false
                ]
            ]
        ]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(Helper::trans('warehouse-not-support-sub-feature', ['code' => $warehouse->code, 'subType' => '一件代发', 'feature' => '出库单']));
        FeatureControlService::checkWarehouseFeature($warehouse->id, FeatureControlService::FEATURE_OUTBOUND_CREATE, OutboundOrder::TYPE_OUTBOUND_ORDER);
    }

    /**
     * 测试仓库子功能类型开启时检查通过
     */
    public function testCheckChannelFeatureSuccessEnabled()
    {
        $warehouse = factory(Warehouse::class)->create([
            'feature_config' => [
                FeatureControlService::FEATURE_OUTBOUND_CREATE => [
                    'outbound_order' => true
                ]
            ]
        ]);

        FeatureControlService::checkWarehouseFeature($warehouse->id, FeatureControlService::FEATURE_OUTBOUND_CREATE, OutboundOrder::TYPE_OUTBOUND_ORDER);
        $this->assertTrue(true);
    }

    /**
     * 测试仓库渠道限制 - 允许创建
     */
    public function testCheckChannelFeatureSuccessEnabled2()
    {
        $warehouse = factory(Warehouse::class)->create();

        // 创建绑定关系并启用出库单创建
        WarehouseShippingChannel::create([
            'warehouse_id' => $warehouse->id,
            'channel_key' => 'ZIPTO_EXP',
            'is_support_outbound_create' => true
        ]);

        FeatureControlService::checkChannelFeature('ZIPTO_EXP', FeatureControlService::FEATURE_OUTBOUND_CREATE, $warehouse->id);
        $this->assertTrue(true);
    }

    /**
     * 测试仓库渠道限制 - 禁止创建
     */
    public function testCheckChannelFeatureSuccessDisabled()
    {
        $warehouse = factory(Warehouse::class)->create();

        // 创建绑定关系但禁用出库单创建
        WarehouseShippingChannel::create([
            'warehouse_id' => $warehouse->id,
            'channel_key' => 'ZIPTO_EXP',
            'is_support_outbound_create' => false
        ]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(Helper::trans('warehouse-channel-not-support-outbound', ['channel' => 'ZIPTO_EXP']));
        FeatureControlService::checkChannelFeature('ZIPTO_EXP', FeatureControlService::FEATURE_OUTBOUND_CREATE, $warehouse->id);
    }

    /**
     * 测试仓库渠道限制 - 指定出库单类型支持
     */
    public function testCheckChannelFeatureWithSubTypeSuccess()
    {
        $warehouse = factory(Warehouse::class)->create();

        // 创建绑定关系，支持 'outbound_order' 类型
        WarehouseShippingChannel::create([
            'warehouse_id' => $warehouse->id,
            'channel_key' => 'ZIPTO_EXP',
            'is_support_outbound_create' => true,
            'supported_outbound_types' => [OutboundOrder::TYPE_OUTBOUND_ORDER]
        ]);

        // 检查支持的类型，应通过
        FeatureControlService::checkChannelFeature('ZIPTO_EXP', FeatureControlService::FEATURE_OUTBOUND_CREATE, $warehouse->id, OutboundOrder::TYPE_OUTBOUND_ORDER);
        $this->assertTrue(true);
    }

    /**
     * 测试仓库渠道限制 - 指定出库单类型不支持
     */
    public function testCheckChannelFeatureWithSubTypeDisabled()
    {
        $warehouse = factory(Warehouse::class)->create();

        // 创建绑定关系，仅支持 outbound_order 类型
        WarehouseShippingChannel::create([
            'warehouse_id' => $warehouse->id,
            'channel_key' => 'ZIPTO_EXP',
            'is_support_outbound_create' => true,
            'supported_outbound_types' => [OutboundOrder::TYPE_OUTBOUND_ORDER]
        ]);

        // 检查不支持的类型 transfer 抛出异常
        $this->expectException(LogicException::class);
        $subTypeName = FeatureControlService::FEATURE_OUTBOUND_SUB_TYPE_NAME_MAP[OutboundOrder::TYPE_TRANSFER];
        $this->expectExceptionMessage(Helper::trans('warehouse-channel-not-support-outbound-subtype', ['channel' => 'ZIPTO_EXP', 'subType' => $subTypeName]));
        
        FeatureControlService::checkChannelFeature('ZIPTO_EXP', FeatureControlService::FEATURE_OUTBOUND_CREATE, $warehouse->id, OutboundOrder::TYPE_TRANSFER);
    }
}
