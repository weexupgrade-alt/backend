<?php

namespace Http\Controllers\Admin\WarehouseBindChannelControllerTest;

use App\ChannelsConfig;
use App\Models\WarehouseShippingChannel;
use App\OutboundOrder;
use App\ShippingChannel;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\TestCase;
use Tests\old\Traits\SignIn;

// @codingStandardsIgnoreStart
class IndexTest extends TestCase
{
    // 重置数据
    use DatabaseTransactions;

    // 方便登陆
    use SignIn;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => 'CHARGE_NAME_SHIPPING',
                    'name' => 'CHARGE_NAME_SHIPPING',
                ]
            ]);
        });
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
    }

    /**
     * 测试后端渠道绑定仓库列表接口
     * @test
     * @group warehouse-bind-channel-api2
     * @return void
     */
    public function testIndex()
    {
        factory(WarehouseShippingChannel::class)->create([
            'warehouse_id' => 1,
            'channel_key' => 'PAC_SS',
        ]);
        factory(WarehouseShippingChannel::class)->create([
            'warehouse_id' => 1,
            'channel_key' => 'POST_CAD',
        ]);
        factory(WarehouseShippingChannel::class)->create([
            'warehouse_id' => 1,
            'channel_key' => 'UPS_GRD',
        ]);
        $this->adminSignIn();

        $url = route('admin.warehouse-bind-channels.index', [
            'warehouse_id' => 1233
        ]);
        $response = $this->get($url);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertEquals("仓库不存在", $content['message']);

        $url = route('admin.warehouse-bind-channels.index', [
            'warehouse_id' => 1
        ]);

        $response = $this->getJson($url);

        $content = json_decode($response->content(), true);
        $response->assertOk();
        $this->assertArrayHasKey('bind_channel', $content['data']);
        $this->assertArrayHasKey('all_channel', $content['data']);
        $this->assertArrayHasKey('support', $content['data']['all_channel']);
        $this->assertArrayHasKey('not_support', $content['data']['all_channel']);
        
        $bindChannelKeys = array_column($content['data']['bind_channel'], 'key');
        $this->assertContains('PAC_SS', $bindChannelKeys);
        $this->assertContains('POST_CAD', $bindChannelKeys);
        $this->assertContains('UPS_GRD', $bindChannelKeys);
    }

    /**
     * 测试后端渠道绑定仓库列表接口
     * @test
     * @group warehouse-bind-channel-api
     * @return void
     */
    public function testSave()
    {
        // 先清空数据表
        WarehouseShippingChannel::query()->delete();
        // 默认两个已有的渠道
        factory(WarehouseShippingChannel::class)->create([
            'warehouse_id' => 1,
            'channel_key' => 'UPS_GRD',
        ]);
        factory(WarehouseShippingChannel::class)->create([
            'warehouse_id' => 1,
            'channel_key' => 'UPS_CAD_GRD',
        ]);
        $url = route('admin.warehouse-bind-channels.save');
        $this->adminSignIn();
        $types = [OutboundOrder::TYPE_CUSTOMER_LABEL, OutboundOrder::TYPE_OUTBOUND_ORDER, OutboundOrder::TYPE_TRANSFER, OutboundOrder::TYPE_BILL_TO_THIRD];
        $response = $this->post($url, [
            'warehouse_id' => 1233,
            'channels' => [
                ['key' => 'PAC_SS', 'is_support_outbound_create' => true, 'is_support_return_create' => true, 'supported_outbound_types' => $types],
            ],
        ]);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertEquals("仓库不存在", $content['message']);

        $response = $this->post($url, [
            'warehouse_id' => 1,
            'channels' => [
                ['key' => 'TEST_CHANNEL', 'is_support_outbound_create' => true, 'is_support_return_create' => true, 'supported_outbound_types' => $types],
            ],
        ]);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertEquals("TEST_CHANNEL 渠道不存在", $content['message']);

        // 新增两个渠道的绑定，并且删除两个个已有的渠道绑定
        $response = $this->post($url, [
            'warehouse_id' => 1,
            'channels' => [
                ['key' => 'PAC_SS', 'is_support_outbound_create' => true, 'is_support_return_create' => true, 'supported_outbound_types' => $types],
                ['key' => 'POST_CAD', 'is_support_outbound_create' => true, 'is_support_return_create' => true, 'supported_outbound_types' => $types],
            ],
        ]);
        $response->assertOk();
        $all = WarehouseShippingChannel::query()->where('warehouse_id', 1)->get();

        $this->assertCount(4, $all);
        // 验证下数据是否成功写入修改
        $all->filter(function ($item) {
            return in_array($item->channel_key, ['PAC_SS', 'POST_CAD']);
        })->each(function ($item) {
            $this->assertTrue($item->status);
        });
        $all->filter(function ($item) {
            return in_array($item->channel_key, ['UPS_GRD', 'UPS_CAD_GRD']);
        })->each(function ($item) {
            $this->assertFalse($item->status);
        });
    }

    /**
     * @return void
     * 单元测试 所有渠道的所属国家正确
     * @group test223
     */
    public function testAllChannelCountryCorrect()
    {
        // 只有POST_CAD、UPS_CAD_GRD是 CA
        // PAC_SS是 USER
        // 取出渠道配置文件的
        // 其他都是 US
        $channelsConfigFile = config('shipping.channel_config.channels_config_file');
        ChannelsConfig::query()->each(function ($item) use ($channelsConfigFile) {
            // 获取渠道子类的渠道国家
            $shipping = ShippingChannel::get($item->key);
            $channelCountry = $shipping->country;
            if ($item->key === 'POST_CAD' || $item->key === 'UPS_CAD_GRD') {
                $this->assertEquals('CA', $channelCountry, "渠道 {$item->key} 的国家应该是 CA");
            } elseif ($item->key === 'PAC_SS') {
                $this->assertEquals('USER', $channelCountry, "渠道 {$item->key} 的国家应该是 USER");
            } else {
                $this->assertEquals('US', $channelCountry, "渠道 {$item->key} 的国家应该是 US");
            }
            // 判断 key 等于 $shipping->key
            $this->assertEquals($item->key, $shipping->key, "渠道 {$item->key} 的 key 应该是 {$item->key}");

            $configContent = config('shipping.channel_config.' . $channelsConfigFile[$shipping->class]);
            // $configContent 只保留 key
            $configContent = array_keys($configContent);
            // 断言存在 in_array
            $this->assertTrue(in_array($item->key, $configContent), "渠道 {$item->key} 不在渠道配置文件中");
        });
    }
    /**
     * 测试保存带有出库单类型限制的渠道绑定
     */
    public function testSaveWithOutboundTypes()
    {
        $this->adminSignIn();
        $url = route('admin.warehouse-bind-channels.save');
        // 先清空数据表
        WarehouseShippingChannel::query()->delete();

        $response = $this->post($url, [
            'warehouse_id' => 1,
            'channels' => [
                [
                    'key' => 'PAC_SS',
                    'is_support_outbound_create' => true,
                    'is_support_return_create' => true,
                    'supported_outbound_types' => [OutboundOrder::TYPE_OUTBOUND_ORDER, OutboundOrder::TYPE_TRANSFER]
                ],
            ],
        ]);

        $response->assertOk();

        $channel = WarehouseShippingChannel::where('warehouse_id', 1)
            ->where('channel_key', 'PAC_SS')
            ->first();

        $this->assertNotNull($channel);
        $this->assertEquals([OutboundOrder::TYPE_OUTBOUND_ORDER, OutboundOrder::TYPE_TRANSFER], $channel->supported_outbound_types);
    }

    /**
     * 测试保存无效的出库单类型限制的渠道绑定
     */
    public function testSaveWithInvalidOutboundTypes()
    {
        $this->adminSignIn();
        $url = route('admin.warehouse-bind-channels.save');

        $response = $this->post($url, [
            'warehouse_id' => 1,
            'channels' => [
                [
                    'key' => 'PAC_SS',
                    'is_support_outbound_create' => true,
                    'is_support_return_create' => true,
                    'supported_outbound_types' => ['TYPE']
                ],
            ],
        ]);

        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertStringContainsString('channels.0.supported_outbound_types.0', $content['message']);
    }
}
// @codingStandardsIgnoreEnd
