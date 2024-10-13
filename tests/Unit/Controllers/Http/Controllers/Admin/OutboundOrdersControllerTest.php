<?php

namespace Http\Controllers\Admin;

use App\Commodity;
use App\OrderItem;
use App\OutboundOrder;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Log;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

class OutboundOrdersControllerTest extends FeatureTestCase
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
     * parcelImgArchive - 包裹照、尺寸照片、尺寸数据存档 - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testParcelImgArchiveSuccess()
    {
        $outboundOrder = \factory(OutboundOrder::class)->create([
            'tracking_no' => 'trackingno' . \random_int(0, 100),
        ]);

        $queryData = [
            'trackingNo' => $outboundOrder->tracking_no,
            'length' => '10',
            'width' => '8',
            'height' => '6',
            'unit' => 'cm',
            'dimensionImageSrc' => config('filesystems.disks.oss.domains') . '/small/dimension-images/001.jpg',
            'parcelImageSrc' => config('filesystems.disks.oss.domains') . '/small/parcel-images/001.jpg',
        ];
        $response = $this->adminSignIn()->postJson(
            route('admin.outbound-orders.parcel-img-archive', ['id' => $outboundOrder->id]),
            $queryData,
            [
                'Zipto-Source' => 'PDA'
            ]
        );
        $response->assertStatus(200);

        // 刷新 订单
        $outboundOrder->refresh();
        unset($queryData['trackingNo']);
        $this->assertEquals($queryData, $outboundOrder->dimension_info);
    }

    /**
     * parcelImgArchive - 包裹照、尺寸照片、尺寸数据存档 - 表单验证失败
     * @test
     * @group Unit/Controllers
     */
    public function testParcelImgArchiveValidateError()
    {
        $outboundOrder = \factory(OutboundOrder::class)->create([
            'tracking_no' => 'trackingno' . \random_int(0, 100),
        ]);

        $queryDatas = [
            // 订单不存在
            [
                'id' => 234324243242,
                'trackingNo' => $outboundOrder->tracking_no,
                'length' => '10',
                'width' => '8',
                'height' => '6',
                'unit' => 'cm',
                'dimensionImageSrc' => 'https://oss.ali.com/bulk/dimension-images/001.jpg',
                'parcelImageSrc' => 'https://oss.ali.com/bulk/parcel-images/001.jpg',
            ],
            // tracking 和订单不匹配
            [
                'id' => $outboundOrder->id,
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
                'id' => $outboundOrder->id,
                'trackingNo' => $outboundOrder->tracking_no,
                'length' => '10',
                'width' => '8',
                'height' => '6',
                'unit' => 'cm',
                'dimensionImageSrc' => 'https://oss.ali.com/',
                'parcelImageSrc' => 'https://oss.ali.com/bulk/parcel-images/001.jpg',
            ],
            // 未解析到 parcelImageSrc 图片路径
            [
                'id' => $outboundOrder->id,
                'trackingNo' => $outboundOrder->tracking_no,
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
