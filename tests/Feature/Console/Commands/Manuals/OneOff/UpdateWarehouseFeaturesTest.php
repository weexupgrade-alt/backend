<?php

namespace Tests\Feature\Console\Commands\Manuals\OneOff;

use App\Models\WarehouseShippingChannel;
use App\ShippingOrder;
use App\Warehouse;
use Tests\TestCase;

class UpdateWarehouseFeaturesTest extends TestCase
{
    /**
     * 测试更新仓库物流渠道逻辑
     * 场景 A: 渠道为 UPS_GRD，且支持类型为空（默认全部），更新后应排除 outbound_order
     */
    public function testHandleUpdateShippingChannelsUpsGrdEmptyTypes()
    {
        $warehouse = factory(Warehouse::class)->create(['feature_config' => ['inbound_create' => true]]);
        $channel = factory(WarehouseShippingChannel::class)->create([
            'warehouse_id' => $warehouse->id,
            'channel_key' => 'UPS_GRD',
            'supported_outbound_types' => [], // 使用空数组代替 null
        ]);

        $this->artisan('one-off:update-warehouse-features')
            ->assertExitCode(0);

        $channel->refresh();
        $this->assertNotNull($channel->supported_outbound_types);
        $this->assertNotContains(ShippingOrder::TYPE_OUTBOUND_ORDER, $channel->supported_outbound_types);
        $this->assertContains(ShippingOrder::TYPE_CUSTOMER_LABEL, $channel->supported_outbound_types);
        $this->assertContains(ShippingOrder::TYPE_BILL_TO_THIRD, $channel->supported_outbound_types);
        $this->assertContains(ShippingOrder::TYPE_TRANSFER, $channel->supported_outbound_types);
    }

    /**
     * 测试更新仓库物流渠道逻辑
     * 场景 B: 渠道为 UPS_GRD，且支持类型包含 outbound_order，更新后应移除
     */
    public function testHandleUpdateShippingChannelsUpsGrdWithOutboundOrder()
    {
        // 显式设置 feature_config 为数组，避免工厂默认生成字符串导致解析错误
        $warehouse = factory(Warehouse::class)->create(['feature_config' => ['inbound_create' => true]]);
        $channel = factory(WarehouseShippingChannel::class)->create([
            'warehouse_id' => $warehouse->id,
            'channel_key' => 'UPS_GRD',
            'supported_outbound_types' => [
                ShippingOrder::TYPE_OUTBOUND_ORDER,
                ShippingOrder::TYPE_CUSTOMER_LABEL
            ],
        ]);

        $this->artisan('one-off:update-warehouse-features')
            ->assertExitCode(0);

        $channel->refresh();
        $this->assertNotContains(ShippingOrder::TYPE_OUTBOUND_ORDER, $channel->supported_outbound_types);
        $this->assertContains(ShippingOrder::TYPE_CUSTOMER_LABEL, $channel->supported_outbound_types);
        $this->assertCount(1, $channel->supported_outbound_types);
    }

    /**
     * 测试更新仓库物流渠道逻辑
     * 场景 C: 渠道不是 UPS_GRD，更新后应保持不变
     */
    public function testHandleUpdateShippingChannelsOtherChannel()
    {
        // 显式设置 feature_config 为数组
        $warehouse = factory(Warehouse::class)->create(['feature_config' => ['inbound_create' => true]]);
        $channel = factory(WarehouseShippingChannel::class)->create([
            'warehouse_id' => $warehouse->id,
            'channel_key' => 'OTHER_CHANNEL',
            'supported_outbound_types' => [ShippingOrder::TYPE_OUTBOUND_ORDER],
        ]);

        $this->artisan('one-off:update-warehouse-features')
            ->assertExitCode(0);

        $channel->refresh();
        $this->assertContains(ShippingOrder::TYPE_OUTBOUND_ORDER, $channel->supported_outbound_types);
    }

    /**
     * 测试更新仓库功能配置逻辑
     * 场景 A: 仓库在允许列表中 (ON1)，inbound_create 保持不变 (假设原为 true)
     */
    public function testHandleUpdateWarehouseFeaturesAllowedWarehouse()
    {
        $warehouse = factory(Warehouse::class)->create([
            'code' => 'ON1',
            'feature_config' => ['inbound_create' => true],
        ]);

        $this->artisan('one-off:update-warehouse-features')
            ->assertExitCode(0);

        $warehouse->refresh();
        $this->assertTrue($warehouse->feature_config['inbound_create']);
    }

    /**
     * 测试更新仓库功能配置逻辑
     * 场景 B: 仓库不在允许列表中 (TEST_WH)，inbound_create 应变为 false
     */
    public function testHandleUpdateWarehouseFeaturesDisallowedWarehouse()
    {
        $warehouse = factory(Warehouse::class)->create([
            'code' => 'TEST_WH',
            'feature_config' => ['inbound_create' => true],
        ]);

        $this->artisan('one-off:update-warehouse-features')
            ->assertExitCode(0);

        $warehouse->refresh();
        $this->assertFalse($warehouse->feature_config['inbound_create']);
    }

    /**
     * 测试更新仓库功能配置逻辑
     * 场景 C: 仓库不在允许列表中，且 feature_config 为空，更新后应添加 inbound_create = false
     */
    public function testHandleUpdateWarehouseFeaturesDisallowedWarehouseEmptyConfig()
    {
        $warehouse = factory(Warehouse::class)->create([
            'code' => 'TEST_WH_2',
            'feature_config' => null,
        ]);

        $this->artisan('one-off:update-warehouse-features')
            ->assertExitCode(0);

        $warehouse->refresh();
        $this->assertArrayHasKey('inbound_create', $warehouse->feature_config);
        $this->assertFalse($warehouse->feature_config['inbound_create']);
    }
}
