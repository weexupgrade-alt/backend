<?php

namespace Http\Controllers\Admin;

use App\Commodity;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\OutboundOrderDeliveryBox;
use App\OutboundOrderDeliveryBoxItem;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Log;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;
use Tests\Traits\MockData;

class OutboundOrdersControllerTest extends FeatureTestCase
{
    // 重置数据
    use DatabaseTransactions;
    // 方便登陆
    use SignIn;
    // Mock数据
    use MockData;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs()->andReturn([
                'balance' => 1000,
                'credit' => 1000,
                'wallets' => [],
            ]);
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getChargePackages')->withAnyArgs()->andReturn([]);
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn($this->getChargeNamesMockData());
            $mock->shouldReceive('getOneDiscount')->withAnyArgs()->andReturn(null);
        });
    }

    /**
     * 参考号由模糊查询改为正常查询，测试一下
     * @test
     * @group zpc-0604
     */
    public function testIndexRefNoQuery(): void
    {
        $order = factory(OutboundOrder::class)->create([
            'warehouse_id' => 1,
            'ref_no' => 'zzz123zzz',
            'package_type' => 'package'
        ]);

        $order->ref_no = 'zzz123zzz';
        $order->save();

        // 查询一下
        $url = route('admin.outbound-orders.index', [
            'queryRefNo' => 'zzz123zzz',
        ]);
        $response = $this->adminSignIn()->get($url);
        $response->assertStatus(200);
        $content = json_decode($response->content(), true);
        // 可以查询出来
        $this->assertEquals(1, $content['data']['total']);
        $this->assertEquals('zzz123zzz', $content['data']['data'][0]['ref_no']);

        // 在来个按照之前的模糊查询，应该是查不出来的
        $url = route('admin.outbound-orders.index', [
            'queryRefNo' => 'zzz123',
        ]);
        $response = $this->adminSignIn()->get($url);
        $response->assertStatus(200);
        $content = json_decode($response->content(), true);
        // 查不出来
        $this->assertEquals(0, $content['data']['total']);
    }

    /**
     * @test
     * @group zpc-0604
     * @return void
     */
    public function testIndexBatchQuery(): void
    {
        $arrData = [
            'commodity1' => factory(Commodity::class)->create([
                'SKU' => 'SKU_001',
                'barCode' => 'BARCODE_001',
                'user_id' => 80000,
            ]),
            'commodity2' => factory(Commodity::class)->create([
                'SKU' => 'SKU_002',
                'barCode' => 'BARCODE_002',
                'user_id' => 80000,
            ]),
        ];
        $arrOrderData = [
            'order1' => factory(OutboundOrder::class)->create([
                'user_id' => 80000,
                'warehouse_id' => 1,
            ]),
            'order2' => factory(OutboundOrder::class)->create([
                'user_id' => 80000,
                'warehouse_id' => 1,
            ]),
        ];
        $arrOrderItemsData = [
            'item1' => factory(OrderItem::class)->create([
                'orderable_id' => $arrOrderData['order1']->id,
                'orderable_type' => OutboundOrder::class,
                'commodity_id' => $arrData['commodity1']->id,
            ]),
            'item2' => factory(OrderItem::class)->create([
                'orderable_id' => $arrOrderData['order2']->id,
                'orderable_type' => OutboundOrder::class,
                'commodity_id' => $arrData['commodity2']->id,
            ]),
        ];

        // 进行登陆
        $this->adminSignIn();

        // 查询一个sku
        $response = $this->get('/admin/outbound-orders?' . http_build_query([
                'SKU' => $arrData['commodity1']->SKU,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);

        // 批量查询SKU
        $response = $this->get('/admin/outbound-orders?' . http_build_query([
                'SKU' => $arrData['commodity1']->SKU . ',' . $arrData['commodity2']->SKU,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(2, $content['data']['total']);

        // 查询一个barCode
        $response = $this->get('/admin/outbound-orders?' . http_build_query([
                'SKU' => $arrData['commodity1']->barCode,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);

        // 批量查询barCode
        $response = $this->get('/admin/outbound-orders?' . http_build_query([
                'SKU' => $arrData['commodity1']->barCode . ',' . $arrData['commodity2']->barCode,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(2, $content['data']['total']);
    }


    /**
     * transfer 出库单，获取出库单详情
     * @test
     * @group test-admin-bulk-outbound-order-show-query
     */
    public function testTransferShowQuery(): void
    {
        // 整理数据
        $bulkCommodity = factory(Commodity::class)->create();
        $bulkOutbound = factory(OutboundOrder::class)->create([
            'warehouse_id' => 1,
            'order_type' => OutboundOrder::TYPE_TRANSFER,
            'user_id' => 80000,
        ]);
        // 两个箱子
        $box1 = factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $bulkOutbound->id,
        ]);
        $box2 = factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $bulkOutbound->id,
        ]);
        factory(OutboundOrderDeliveryBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $box1->id,
        ]);
        factory(OutboundOrderDeliveryBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $box2->id,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $bulkOutbound->id,
        ]);

        // 查询大宗出库单
        $url = '/admin/outbound-orders/' . $bulkOutbound->id;
        $response = $this->adminSignIn()->get($url);
        $content = json_decode($response->content(), true);
        $response->assertOk();
        // 查一下数据，看看 订单 里面 boxes 数据是不是空的， 是空的就对了
        $this->assertNotNull($content['data']);
        $this->assertArrayNotHasKey('boxes', $content['data']);
    }

    /**
     * transfer 分箱查询
     * @test
     * @group test-admin-bulk-outbound-order-get-box-page-data
     */
    public function testGetBoxPageData()
    {
        // 整理数据
        $bulkCommodity = factory(Commodity::class)->create();
        $bulkOutbound = factory(OutboundOrder::class)->create([
            'warehouse_id' => 1,
            'order_type' => OutboundOrder::TYPE_TRANSFER,
            'user_id' => 80000,
        ]);
        // 1个箱子
        $box1 = factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $bulkOutbound->id,
        ]);
        factory(OutboundOrderDeliveryBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $box1->id,
        ]);

        $url = "/admin/outbound-orders/{$bulkOutbound->id}/get-box-page-data?page=1&perPage=1";
        $response = $this->adminSignIn()->get($url);
        $response->assertOk();
        $content = json_decode($response->content(), true);
        // 1个箱子
        $this->assertEquals(1, $content['data']['total']);
    }

    /**
     * 大宗出库单，参考号批量查询测试
     * @test
     * @group zpc-0604
     */
    public function testIndexBatchReferenceQuery(): void
    {
        $arrData = [
            'commodity1' => factory(Commodity::class)->create([
                'SKU' => 'SKU_001',
                'barCode' => 'BARCODE_001',
                'user_id' => 80000,
            ]),
            'commodity2' => factory(Commodity::class)->create([
                'SKU' => 'SKU_002',
                'barCode' => 'BARCODE_002',
                'user_id' => 80000,
            ]),
        ];
        $arrOrderData = [
            'order1' => factory(OutboundOrder::class)->create([
                'user_id' => 80000,
                'warehouse_id' => 1,
                'reference_1' => 'reference_1',
            ]),
            'order2' => factory(OutboundOrder::class)->create([
                'user_id' => 80000,
                'warehouse_id' => 1,
            ]),
        ];
        // 登陆
        $this->adminSignIn();
        // 查询单个
        $response = $this->get('/admin/outbound-orders?' . http_build_query([
                'queryRefNo' => 'reference_1',
            ]));

        $response->assertOk();
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);

        // 查询多个， note: 小包是只能查询单个，目前先按照小包来处理
//        $response = $this->get('/admin/outbound-orders?' . http_build_query([
//                'search-relatesMultiFieldsEquals-deliveries|reference_1,reference_2' => 'reference_1,reference_2',
//            ]));
//
//        $response->assertOk();
//        $content = json_decode($response->content(), true);
//        $this->assertEquals(2, $content['data']['total']);
    }

    /**
     * @test
     * @group zpc-0604
     * @return void
     */
    public function testIndexBatchSkuQuery(): void
    {
        $arrData = [
            'commodity1' => factory(Commodity::class)->create([
                'SKU' => 'SKU_001',
                'barCode' => 'BARCODE_001',
                'user_id' => 80000,
            ]),
            'commodity2' => factory(Commodity::class)->create([
                'SKU' => 'SKU_002',
                'barCode' => 'BARCODE_002',
                'user_id' => 80000,
            ]),
        ];
        $arrOrderData = [
            'order1' => factory(OutboundOrder::class)->create([
                'user_id' => 80000,
                'warehouse_id' => 1,
            ]),
            'order2' => factory(OutboundOrder::class)->create([
                'user_id' => 80000,
                'warehouse_id' => 1,
            ]),
        ];
        $arrOrderItemData = [
            'item1' => factory(OrderItem::class)->create([
                'orderable_id' => $arrOrderData['order1']->id,
                'commodity_id' => $arrData['commodity1']->id,
            ]),
            'item2' => factory(OrderItem::class)->create([
                'orderable_id' => $arrOrderData['order2']->id,
                'commodity_id' => $arrData['commodity2']->id,
            ]),
        ];

        // 进行登陆
        $this->adminSignIn();

        // 查询一个sku
        $response = $this->get('/admin/outbound-orders?' . http_build_query([
                'SKU' => $arrData['commodity1']->SKU,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);

        // 批量查询SKU
        $response = $this->get('/admin/outbound-orders?' . http_build_query([
                'SKU' => $arrData['commodity1']->SKU . ',' . $arrData['commodity2']->SKU,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(2, $content['data']['total']);

        // 查询一个barCode
        $response = $this->get('/admin/outbound-orders?' . http_build_query([
                'SKU' => $arrData['commodity1']->barCode,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);

        // 批量查询barCode
        $response = $this->get('/admin/outbound-orders?' . http_build_query([
                'SKU' => $arrData['commodity1']->barCode . ',' . $arrData['commodity2']->barCode,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(2, $content['data']['total']);
    }
}
