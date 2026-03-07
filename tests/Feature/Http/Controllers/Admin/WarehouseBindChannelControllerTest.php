<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\ChannelsConfig;
use App\Models\WarehouseShippingChannel;
use App\Warehouse;
use Tests\FeatureTestCase;

class WarehouseBindChannelControllerTest extends FeatureTestCase
{
    /**
     * 测试获取绑定渠道列表成功，且包含新字段
     */
    public function testIndexSuccess()
    {
        $warehouse = factory(Warehouse::class)->create(['country' => 'US']);

        $channelKey = ChannelsConfig::query()->first();

        // 创建绑定关系
        WarehouseShippingChannel::create([
            'warehouse_id' => $warehouse->id,
            'channel_key' => $channelKey->key,
            'is_support_outbound_create' => true,
            'is_support_return_create' => false,
            'status' => WarehouseShippingChannel::STATUS_ACTIVE
        ]);

        $response = $this->adminSignIn()->get(route('admin.warehouse-bind-channels.index', ['warehouse_id' => $warehouse->id]));

        $response->assertStatus(200);
        $response->assertJsonFragment([
            'key' => $channelKey->key,
            'is_support_outbound_create' => true,
            'is_support_return_create' => false
        ]);
    }

    /**
     * 测试保存渠道绑定配置成功
     */
    public function testSaveSuccess()
    {
        $warehouse = factory(Warehouse::class)->create(['country' => 'US']);
        $channelKey = ChannelsConfig::query()->value('key');

        $data = [
            'warehouse_id' => $warehouse->id,
            'channels' => [
                [
                    'key' => $channelKey,
                    'is_support_outbound_create' => false,
                    'is_support_return_create' => true,
                    'supported_outbound_types' => [
                        'customer_label',
                        'bill_to_third',
                    ]
                ]
            ]
        ];

        $response = $this->adminSignIn()->post(route('admin.warehouse-bind-channels.save'), $data);

        $response->assertStatus(200);

        // 验证数据库
        $this->assertDatabaseHas('warehouse_shipping_channels', [
            'warehouse_id' => $warehouse->id,
            'channel_key' => $channelKey,
            'is_support_outbound_create' => false,
            'is_support_return_create' => true,
            'status' => WarehouseShippingChannel::STATUS_ACTIVE
        ]);
    }
}
