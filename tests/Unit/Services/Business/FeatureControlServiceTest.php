<?php

namespace Tests\Unit\Services\Business;

use App\Exceptions\LogicException;
use App\Helper;
use App\Models\WarehouseShippingChannel;
use App\Services\Business\FeatureControlService;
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
        FeatureControlService::checkWarehouseFeature($warehouse->id, FeatureControlService::FEATURE_OUTBOUND_CREATE, \App\OutboundOrder::TYPE_OUTBOUND_ORDER);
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

        FeatureControlService::checkWarehouseFeature($warehouse->id, FeatureControlService::FEATURE_OUTBOUND_CREATE, \App\OutboundOrder::TYPE_OUTBOUND_ORDER);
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
}
