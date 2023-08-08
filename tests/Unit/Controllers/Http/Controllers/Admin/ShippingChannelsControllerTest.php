<?php

namespace Http\Controllers\Admin;

use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\Traits\SignIn;

class ShippingChannelsControllerTest extends \Tests\TestCase
{
    // 回滚测试数据
    use DatabaseTransactions;

    // 方便生成fake数据
    use WithFaker;

    // 方便登录
    use SignIn;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
    }

    /**
     * @test
     * @group admin-get-shipping-channels
     * @return void
     */
    public function testGetShippingChannels()
    {
        $warehouseCad = factory(Warehouse::class)->create([
            'currency' => Warehouse::CURRENCY_CAD,
        ]);
        // 初始化数据
        $this->artisan('ones:init-warehouse-bind-channel-key-data');

        // 拿个加币的渠道进行测试
        $response = $this->adminSignIn()->get('/admin/shipping-channels?' . http_build_query([
                'warehouse_id' => $warehouseCad->id,
            ]));

        $response->assertOk();
        $this->assertStringContainsString('PAC_SS', $response->content());
    }

    /**
     * @test
     * @group admin-get-shipping-channels
     * @return void
     */
    public function testGetShippingChannelsForBatchWarehouseId()
    {
        $warehouseUsd = factory(Warehouse::class)->create([
            'currency' => Warehouse::CURRENCY_USD,
        ]);
        $warehouseCad = factory(Warehouse::class)->create([
            'currency' => Warehouse::CURRENCY_CAD,
        ]);
        // 初始化数据
        $this->artisan('ones:init-warehouse-bind-channel-key-data');

        // 直接不传递参数，获取所有渠道
        $response = $this->adminSignIn()->get(
            route(
                'admin.shipping-channels.batch-query-warehouse-channels'
            )
        );

        $content = json_decode($response->content(), true);
        $warehouseIds = Warehouse::query()->get()->pluck('id')->toArray();
        $this->assertEquals($warehouseIds, array_keys($content['data']));

        // 拿个加币的渠道进行测试
        $response = $this->adminSignIn()->get(
            route(
                'admin.shipping-channels.batch-query-warehouse-channels',
                [
                    'warehouse_id' => $warehouseCad->id,
                ]
            )
        );

        $response->assertOk();
        $content = json_decode($response->content(), true);
        $this->assertStringContainsString('PAC_SS', $response->content());
        $this->assertArrayHasKey($warehouseCad->id, $content['data']);

        // 拿两个仓库进行测试
        $response = $this->adminSignIn()->get(
            route(
                'admin.shipping-channels.batch-query-warehouse-channels',
                [
                    'warehouse_id' => $warehouseCad->id . ',' . $warehouseUsd->id,
                ]
            )
        );
        $response->assertOk();
        $content = json_decode($response->content(), true);
        $this->assertArrayHasKey($warehouseCad->id, $content['data']);
        $this->assertArrayHasKey($warehouseUsd->id, $content['data']);
    }
}
