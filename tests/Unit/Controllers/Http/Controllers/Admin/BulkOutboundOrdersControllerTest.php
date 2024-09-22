<?php

namespace Http\Controllers\Admin;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\BulkOutboundOrderDeliveryBoxItem;
use App\BulkOutboundOrderDeliveryItem;
use App\BulkOutboundOrderDeliveryTempItem;
use App\Commodity;
use App\OrderItem;
use App\OutboundOrder;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Log;
use Tests\Traits\SignIn;

class BulkOutboundOrdersControllerTest extends \Tests\TestCase
{
    // 重置数据
    use DatabaseTransactions;

    // 方便登陆
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');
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
     * @group test-admin-bulk-outbound-order-show-query
     */
    public function testShowQuery(): void
    {
        // 整理数据
        $bulkCommodity = factory(BulkCommodity::class)->create();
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

        // 查询大宗出库单
        $url = '/admin/bulk-outbound-orders/' . $bulkOutbound->id;
        $response = $this->adminSignIn()->get($url);
        $content = json_decode($response->content(), true);
        $response->assertOk();
        // 查一下数据，看看 deliveries 里面 boxes 数据是不是空的， 是空的就对了
        $this->assertEmpty($content['data']['deliveries'][0]['boxes']);
    }

    /**
     * 大宗分箱查询
     * @test
     * @group test-admin-bulk-outbound-order-get-box-page-data
     */
    public function testGetBoxPageData()
    {
        // 整理数据
        $bulkCommodity = factory(BulkCommodity::class)->create();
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

        $url = "/admin/bulk-outbound-orders/{$bulkOutbound->id}/get-box-page-data?page=1&perPage=1";
        $response = $this->adminSignIn()->get($url);
        $response->assertOk();
        $content = json_decode($response->content(), true);
        // 2个箱子
        $this->assertEquals(2, $content['data']['total']);
    }

    /**
     * 大宗出库单，参考号批量查询测试
     * @test
     * @group zpc-0604
     */
    public function testIndexBatchReferenceQuery(): void
    {
        $arrData = [
            'commodity1' => factory(BulkCommodity::class)->create([
                'SKU' => 'SKU_001',
                'barCode' => 'BARCODE_001',
                'user_id' => 80000,
            ]),
            'commodity2' => factory(BulkCommodity::class)->create([
                'SKU' => 'SKU_002',
                'barCode' => 'BARCODE_002',
                'user_id' => 80000,
            ]),
        ];
        $arrOrderData = [
            'order1' => factory(BulkOutboundOrder::class)->create([
                'user_id' => 80000,
                'warehouse_id' => 1,
            ]),
            'order2' => factory(BulkOutboundOrder::class)->create([
                'user_id' => 80000,
                'warehouse_id' => 1,
            ]),
        ];
        $arrOrderDeliveryData = [
            'delivery1' => factory(BulkOutboundOrderDelivery::class)->create([
                'order_id' => $arrOrderData['order1']->id,
                'reference_1' => 'reference_1',
                'reference_2' => '',
            ]),
            'delivery2' => factory(BulkOutboundOrderDelivery::class)->create([
                'order_id' => $arrOrderData['order2']->id,
                'reference_1' => '',
                'reference_2' => 'reference_2',
            ]),
        ];

        // 登陆
        $this->adminSignIn();
        // 查询单个
        $response = $this->get('/admin/bulk-outbound-orders?' . http_build_query([
                'search-relatesMultiFieldsEquals-deliveries|reference_1,reference_2' => 'reference_1',
            ]));

        $response->assertOk();
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);

        // 查询多个
        $response = $this->get('/admin/bulk-outbound-orders?' . http_build_query([
                'search-relatesMultiFieldsEquals-deliveries|reference_1,reference_2' => 'reference_1,reference_2',
            ]));

        $response->assertOk();
        $content = json_decode($response->content(), true);
        $this->assertEquals(2, $content['data']['total']);
    }

    /**
     * @test
     * @group zpc-0604
     * @return void
     */
    public function testIndexBatchSkuQuery(): void
    {
        $arrData = [
            'commodity1' => factory(BulkCommodity::class)->create([
                'SKU' => 'SKU_001',
                'barCode' => 'BARCODE_001',
                'user_id' => 80000,
            ]),
            'commodity2' => factory(BulkCommodity::class)->create([
                'SKU' => 'SKU_002',
                'barCode' => 'BARCODE_002',
                'user_id' => 80000,
            ]),
        ];
        $arrOrderData = [
            'order1' => factory(BulkOutboundOrder::class)->create([
                'user_id' => 80000,
                'warehouse_id' => 1,
            ]),
            'order2' => factory(BulkOutboundOrder::class)->create([
                'user_id' => 80000,
                'warehouse_id' => 1,
            ]),
        ];
        $arrOrderDeliveryData = [
            'delivery1' => factory(BulkOutboundOrderDelivery::class)->create([
                'order_id' => $arrOrderData['order1']->id,
            ]),
            'delivery2' => factory(BulkOutboundOrderDelivery::class)->create([
                'order_id' => $arrOrderData['order2']->id,
            ]),
        ];
        $arrOrderItemData = [
            'item1' => factory(BulkOutboundOrderDeliveryItem::class)->create([
                'delivery_id' => $arrOrderDeliveryData['delivery1']->id,
                'commodity_id' => $arrData['commodity1']->id,
            ]),
            'item2' => factory(BulkOutboundOrderDeliveryItem::class)->create([
                'delivery_id' => $arrOrderDeliveryData['delivery2']->id,
                'commodity_id' => $arrData['commodity2']->id,
            ]),
        ];

        // 进行登陆
        $this->adminSignIn();

        // 查询一个sku
        $response = $this->get('/admin/bulk-outbound-orders?' . http_build_query([
                'multiSkuOrBarCode' => $arrData['commodity1']->SKU,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);

        // 批量查询SKU
        $response = $this->get('/admin/bulk-outbound-orders?' . http_build_query([
                'multiSkuOrBarCode' => $arrData['commodity1']->SKU . ',' . $arrData['commodity2']->SKU,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(2, $content['data']['total']);

        // 查询一个barCode
        $response = $this->get('/admin/bulk-outbound-orders?' . http_build_query([
                'multiSkuOrBarCode' => $arrData['commodity1']->barCode,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);

        // 批量查询barCode
        $response = $this->get('/admin/bulk-outbound-orders?' . http_build_query([
                'multiSkuOrBarCode' => $arrData['commodity1']->barCode . ',' . $arrData['commodity2']->barCode,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(2, $content['data']['total']);
    }

    /**
     * parcelImgArchive - 包裹照、尺寸照片、尺寸数据存档 - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testParcelImgArchiveSuccess()
    {
        $bulkOutboundOrder = \factory(BulkOutboundOrder::class)->create([
            'type' => 'transfer',
            'order_type' => 'transfer',
        ]);

        for ($i = 0; $i < 2; $i++) {
            $BulkOutboundOrderDelivery = \factory(BulkOutboundOrderDelivery::class)->create([
                'order_id' => $bulkOutboundOrder->id,
            ]);

            for ($j = 0; $j < 2; $j++) {
                $box = \factory(BulkOutboundOrderDeliveryBox::class)->create([
                    'delivery_id' => $BulkOutboundOrderDelivery->id,
                    'tracking_no' => 'trackingno' . \random_int(0, 100) . $i . $j,
                ]);
            }
        }

        $queryData = [
            'trackingNo' => $box->tracking_no,
            'length' => '10',
            'width' => '8',
            'height' => '6',
            'unit' => 'cm',
            'dimensionImageSrc' => config('filesystems.disks.oss.domains') . '/bulk/dimension-images/001.jpg',
            'parcelImageSrc' => config('filesystems.disks.oss.domains') . '/bulk/parcel-images/001.jpg',
        ];
        $response = $this->adminSignIn()->postJson(
            route('admin.outbound-orders.parcel-img-archive', ['id' => $bulkOutboundOrder->id]),
            $queryData
        );
        $response->assertStatus(200);

        // 刷新 box
        $box->refresh();
        unset($queryData['trackingNo']);
        $this->assertEquals($queryData, $box->dimension_info);
    }

    /**
     * parcelImgArchive - 包裹照、尺寸照片、尺寸数据存档 - 表单验证失败
     * @test
     * @group Unit/Controllers
     */
    public function testParcelImgArchiveValidateError()
    {
        $bulkOutboundOrder = \factory(BulkOutboundOrder::class)->create([
            'type' => 'transfer',
            'order_type' => 'transfer',
        ]);

        for ($i = 0; $i < 2; $i++) {
            $BulkOutboundOrderDelivery = \factory(BulkOutboundOrderDelivery::class)->create([
                'order_id' => $bulkOutboundOrder->id,
            ]);

            for ($j = 0; $j < 2; $j++) {
                $box = \factory(BulkOutboundOrderDeliveryBox::class)->create([
                    'delivery_id' => $BulkOutboundOrderDelivery->id,
                    'tracking_no' => 'trackingno' . \random_int(0, 100) . $i . $j,
                ]);
            }
        }

        $queryDatas = [
            // 订单不存在
            [
                'id' => 234324243242,
                'trackingNo' => $box->tracking_no,
                'length' => '10',
                'width' => '8',
                'height' => '6',
                'unit' => 'cm',
                'dimensionImageSrc' => 'https://oss.ali.com/bulk/dimension-images/001.jpg',
                'parcelImageSrc' => 'https://oss.ali.com/bulk/parcel-images/001.jpg',
            ],
            // tracking 对应的 box 不存在
            [
                'id' => $bulkOutboundOrder->id,
                'trackingNo' => 'dsfdsfdsfds',
                'length' => '10',
                'width' => '8',
                'height' => '6',
                'unit' => 'cm',
                'dimensionImageSrc' => 'https://oss.ali.com/bulk/dimension-images/001.jpg',
                'parcelImageSrc' => 'https://oss.ali.com/bulk/parcel-images/001.jpg',
            ],
            // 未解析到 dimensionImageSrc 图片路径
            [
                'id' => $bulkOutboundOrder->id,
                'trackingNo' => $box->tracking_no,
                'length' => '10',
                'width' => '8',
                'height' => '6',
                'unit' => 'cm',
                'dimensionImageSrc' => 'https://oss.ali.com/',
                'parcelImageSrc' => 'https://oss.ali.com/bulk/parcel-images/001.jpg',
            ],
            // 未解析到 parcelImageSrc 图片路径
            [
                'id' => $bulkOutboundOrder->id,
                'trackingNo' => $box->tracking_no,
                'length' => '10',
                'width' => '8',
                'height' => '6',
                'unit' => 'cm',
                'dimensionImageSrc' => 'https://oss.ali.com/bulk/dimension-images/001.jpg',
                'parcelImageSrc' => 'https://oss.ali.com/',
            ],
        ];

        foreach ($queryDatas as $key => $queryData) {
            $response = $this->adminSignIn()->postJson(
                route('admin.outbound-orders.parcel-img-archive', ['id' => $queryData['id']]),
                $queryData
            );
            Log::info(\json_decode($response->getContent(), true));

            if (0 == $key) {
                $response->assertStatus(422);
            } else {
                $response->assertStatus(400);
            }
        }
    }
}
