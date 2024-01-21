<?php

namespace Http\Controllers\Bulk\OutboundOrdersControllerTest;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\BulkOutboundOrderDeliveryBoxItem;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;
use Tests\Traits\SignIn;

class ShowAndBoxTest extends TestCase
{
    // 重置数据
    use DatabaseTransactions;

    // 方便登陆
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('getUser')->withAnyArgs()->andReturn([
                'balance' => 10,
                'credit' => 10,
                'wallets' => [],
            ]);
            $mock->shouldReceive('getUsers')->withAnyArgs()->andReturn([
                'balance' => 10,
                'credit' => 10,
                'wallets' => [],
            ]);
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getOneDiscount')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => 'CHARGE_NAME_SHIPPING',
                    'name' => 'CHARGE_NAME_SHIPPING',
                ],
                [
                    'key' => 'CHARGE_NAME_HANDLE',
                    'chinese_name' => 'CHARGE_NAME_HANDLE',
                    'name' => 'CHARGE_NAME_HANDLE',
                ],
                [
                    'key' => 'CHARGE_NAME_CATEGORY',
                    'chinese_name' => 'CHARGE_NAME_CATEGORY',
                    'name' => 'CHARGE_NAME_CATEGORY',
                ],
                [
                    'key' => 'CHARGE_NAME_INBOUND_FIRST',
                    'chinese_name' => 'CHARGE_NAME_INBOUND_FIRST',
                    'name' => 'CHARGE_NAME_INBOUND_FIRST',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_LONG',
                    'chinese_name' => 'CHARGE_NAME_OVER_LONG',
                    'name' => 'CHARGE_NAME_OVER_LONG',
                ],
                [
                    'key' => 'CHARGE_NAME_CHECK',
                    'chinese_name' => 'CHARGE_NAME_CHECK',
                    'name' => 'CHARGE_NAME_CHECK',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_WEIGHT',
                    'chinese_name' => 'CHARGE_NAME_OVER_WEIGHT',
                    'name' => 'CHARGE_NAME_OVER_WEIGHT',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_LARGE',
                    'chinese_name' => 'CHARGE_NAME_OVER_LARGE',
                    'name' => 'CHARGE_NAME_OVER_LARGE',
                ],
                [
                    'key' => 'CHARGE_NAME_BUSY_SEASON',
                    'chinese_name' => 'CHARGE_NAME_BUSY_SEASON',
                    'name' => 'CHARGE_NAME_BUSY_SEASON',
                ],
                [
                    'key' => 'CHARGE_NAME_PACKING',
                    'chinese_name' => 'CHARGE_NAME_PACKING',
                    'name' => 'CHARGE_NAME_PACKING',
                ],
                [
                    'key' => 'CHARGE_NAME_CHANGE_BARCODE',
                    'chinese_name' => 'CHARGE_NAME_CHANGE_BARCODE',
                    'name' => 'CHARGE_NAME_CHANGE_BARCODE',
                ],
                [
                    'key' => 'CHARGE_NAME_PICKUP_SELF',
                    'chinese_name' => 'CHARGE_NAME_PICKUP_SELF',
                    'name' => 'CHARGE_NAME_PICKUP_SELF',
                ],
                [
                    'key' => 'CHARGE_NAME_ADDRESS_REMOTE',
                    'chinese_name' => 'CHARGE_NAME_ADDRESS_REMOTE',
                    'name' => 'CHARGE_NAME_ADDRESS_REMOTE',
                ]
            ]);
        });
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
    }

    /**
     * 大宗出库单，获取大宗出库单详情
     * @test
     * @group test-home-bulk-outbound-order-show-query
     */
    public function testShowQuery(): void
    {
        // 整理数据
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
        ]);
        $bulkOutbound = factory(BulkOutboundOrder::class)->create([
            'warehouse_id' => 1,
            'type' => 'transfer',
            'user_id' => 80000,
        ]);
        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutbound->id,
        ]);
        // 两个箱子
        $box1 = factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
        ]);
        $box2 = factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
        ]);
        factory(BulkOutboundOrderDeliveryBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $box1->id,
        ]);
        factory(BulkOutboundOrderDeliveryBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $box2->id,
        ]);

        $user = User::query()->find(80000);
        // 查询大宗出库单
        $url = '/bulk-service/outbound-orders/' . $bulkOutbound->id;
        $response = $this->signIn($user)->get($url);
        $content = json_decode($response->content(), true);
//        print_r($content);die;
        $response->assertOk();
        // 查一下数据，看看 deliveries 里面 boxes 数据是不是空的， 是空的就对了
        $this->assertEmpty($content['data']['order']['deliveries'][0]['boxes']);
    }

    /**
     * 大宗分箱查询
     * @test
     * @group test-home-bulk-outbound-order-get-box-page-data
     */
    public function testGetBoxPageData()
    {
        // 整理数据
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
        ]);
        $bulkOutbound = factory(BulkOutboundOrder::class)->create([
            'warehouse_id' => 1,
            'type' => 'transfer',
            'user_id' => 80000,
        ]);
        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutbound->id,
        ]);
        // 两个箱子
        $box1 = factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
        ]);
        $box2 = factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
        ]);
        factory(BulkOutboundOrderDeliveryBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $box1->id,
        ]);
        factory(BulkOutboundOrderDeliveryBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $box2->id,
        ]);

        $user = User::query()->find(80000);
        $url = "/bulk-service/outbound-orders/{$bulkOutbound->id}/get-box-page-data?page=1&perPage=1";
        $response = $this->signIn($user)->get($url);
        $response->assertOk();
        $content = json_decode($response->content(), true);
        // 2个箱子
        $this->assertEquals(2, $content['data']['total']);

        $this->assertArrayHasKey('items', $content['data']['data'][0]);
    }
}
