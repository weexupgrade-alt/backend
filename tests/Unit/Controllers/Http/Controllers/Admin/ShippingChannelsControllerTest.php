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
    }

    /**
     * @test
     * @group admin-get-shipping-channels
     * @return void
     */
    public function testGetShippingChannels()
    {
        $warehouseUsd = factory(Warehouse::class)->create([
            'currency' => Warehouse::CURRENCY_USD,
        ]);
        $warehouseCad = factory(Warehouse::class)->create([
            'currency' => Warehouse::CURRENCY_CAD,
        ]);
        // 初始化数据
        $this->artisan('ones:init-warehouse-bind-channel-key-data');

        // 拿个加币的渠道进行测试
        $response = $this->adminSignIn()->get(route('admin.shipping-channels.all', [
            'warehouse_id' => $warehouseCad->id,
        ]));

        $response->assertOk();
        $this->assertStringContainsString('PAC_SS', $response->content());

        // 现在拿取两个仓库进行测试，交集应该只有PAC_SS 这一个渠道
        $response = $this->adminSignIn()->get(route('admin.shipping-channels.all', [
            'warehouse_id' => $warehouseCad->id . ',' . $warehouseUsd->id,
        ]));
        $response->assertOk();
        $content = json_decode($response->content(), true);
        $this->assertCount(1, $content['data']);
        $this->assertStringContainsString('PAC_SS', $response->content());
    }
}
