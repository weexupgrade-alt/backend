<?php

namespace Http\Controllers\Admin\WarehouseBindChannelControllerTest;

use App\Models\WarehouseShippingChannel;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;
use Tests\Traits\SignIn;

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
     * @group warehouse-bind-channel-api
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
        $this->assertContains('PAC_SS', $content['data']['bind_channel']);
        $this->assertContains('POST_CAD', $content['data']['bind_channel']);
        $this->assertContains('UPS_GRD', $content['data']['bind_channel']);
    }

    /**
     * 测试后端渠道绑定仓库列表接口
     * @test
     * @group warehouse-bind-channel-api
     * @return void
     */
    public function testSave()
    {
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

        $response = $this->post($url, [
            'warehouse_id' => 1233,
            'channels' => [
                'PAC_SS',
            ],
        ]);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertEquals("仓库不存在", $content['message']);

        $response = $this->post($url, [
            'warehouse_id' => 1,
            'channels' => [
                'TEST_CHANNEL',
            ],
        ]);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertEquals("TEST_CHANNEL 渠道不存在", $content['message']);

        // 新增两个渠道的绑定，并且删除两个个已有的渠道绑定
        $response = $this->post($url, [
            'warehouse_id' => 1,
            'channels' => [
                'PAC_SS',
                'POST_CAD',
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
}
