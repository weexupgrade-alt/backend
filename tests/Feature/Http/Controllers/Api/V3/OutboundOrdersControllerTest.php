<?php

namespace Tests\Feature\Http\Controllers\Api\V3;

use App\Commodity;
use App\Helper;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\Models\WarehouseShippingChannel;
use App\OutboundOrder;
use App\PackingMaterial;
use Database\Seeders\UsersERPNamesSeeder;
use Tests\FeatureTestCase;

// @codingStandardsIgnoreStart
class OutboundOrdersControllerTest extends FeatureTestCase
{
    protected string $testPDFBase64;
    protected string $testJPGBase64;
   public function setUp(): void
    {
        parent::setUp();
        $this->user->api_token = str_random(10);
        $this->user->erp_names = UsersERPNamesSeeder::userERPList('testing')['80000'];
        $this->user->save();
        $this->testPDFBase64 = base64_encode(file_get_contents(base_path('tests/old/files/test.pdf')));
        $this->testJPGBase64 = base64_encode(file_get_contents(base_path('tests/old/files/test.png')));

        // 对这个方法 注入 Helper.php -> uploadOss() 默认返回 https://pdf/test.pdf
        $this->mock(Helper::class, function ($mock) {
            $mock->shouldReceive('uploadOss')
                ->andReturn('https://pdf/test.pdf');
        });
    }

    /**
     * @return void
     * @group v33
     * @group outbound
     * 创建出库单
     * @group outboundOrdersStore
     */
    public function testOutboundOrdersStore()
    {
        $commodity = factory(Commodity::class)->create([
            'weight'  => 1,
            'length'  => 1,
            'width'   => 1,
            'height'  => 1,
            'user_id' => $this->user->id
        ]);
        $orderData = [
            'consigneeAddress'      =>
                [
                    'country'     => 'US',
                    'contactName' => 'NAME',
                    'street1'     => '4101 W 42nd Pl, Chicago',
                    'city'        => 'Chicago',
                    'state'       => 'IL',
                    'postalCode'  => '60632',
                    "phone"       => "131000000",
                ],
            'items'                 => [
                [
                    'commodityId' => $commodity->id,
                    'count'       => 1
                ],
            ],
            'shippingChannelKey'    => 'ZIPTO_HD_LTL',
            'isSigcon'              => false,
            // 随机生成 字符串
            'refNo'                 => (string)$this->faker->randomNumber(8),
            'shopName'              => '店铺name',
            'remark'                => '备注',
            'packageType'           => 'custom',
            'erpName'               => 'Other',
            'orderType'             => 'outbound_order',
            'erpOrderId'            => 'O' . $this->faker->randomNumber(8),
            'warehouseId'           => 1,
            'labelImageFileBase64'  => $this->testJPGBase64,
            'packingSlipFileBase64' => $this->testPDFBase64,
            'packingListFileBase64' => $this->testPDFBase64,
            'invoiceFileBase64'     => $this->testPDFBase64,
            'otherFileBase64'       => $this->testPDFBase64,
        ];

        $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(
            route('api.v3.outboundOrders.store'),
            $orderData
        )->assertStatus(422) //请选择其他渠道
        ->assertSee('\u6e20\u9053ZIPTO_HD_LTL\u4e0d\u53ef\u7528 \u8bf7\u9009\u62e9\u5176\u4ed6\u6e20\u9053');
        factory(PackingMaterial::class)->create([
            'barcode' => 'PAK_PAD',
            'type' => OutboundOrder::PACKAGE_TYPE_BUBBLE,
        ]);
        $orderData['shippingChannelKey'] = 'ZIPTO_EXP';
        factory(WarehouseShippingChannel::class)->create([
            'warehouse_id' => 1,
            'channel_key'  => $orderData['shippingChannelKey'],
            'status'       => WarehouseShippingChannel::STATUS_ACTIVE,
        ]);

        // 创建成功
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(
            route('api.v3.outboundOrders.store'),
            $orderData
        );
        $response->assertStatus(200);

        //错误的产品id
        $orderData['items'][0]['commodityId'] = "3333333333";
        $orderData['erpName'] = 'Other1';
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(
            route('api.v3.outboundOrders.store'),
            $orderData
        );
        $response->assertStatus(422);

        //产品ID不存在
        $message = $response->json('message');
        $this->assertStringContainsString('产品ID不存在', $message);

        //错误的erp
        $orderData['erpName'] = 'test';
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(
            route('api.v3.outboundOrders.store'),
            $orderData
        );
        $response->assertStatus(400);
        $message = $response->json('message');
        $this->assertStringContainsString('客户 80000 未开通该ERP, 请联系客服', $message);


        // 国家字段不规范 - 1. 超长 3 位 ，2 . 不在支持列表内
        $orderData['consigneeAddress']['country'] = 'USA';
        $orderData['erpName'] = 'Other1';
        $orderData['items'][0]['commodityId'] = $commodity->id;
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(
            route('api.v3.outboundOrders.store'),
            $orderData
        );
        $response->assertStatus(400);
        $message = $response->json('message');
        $this->assertStringContainsString(Helper::trans('outbound-order-transfer-request.messages.form-data-country-max'), $message);

        $orderData['consigneeAddress']['country'] = 'QQ';
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(
            route('api.v3.outboundOrders.store'),
            $orderData
        );
        $response->assertStatus(400);
        $message = $response->json('message');
        $this->assertStringContainsString(Helper::trans('outbound-order-transfer-request.messages.form-data-country-in'), $message);
    }

    /**
     * 批量中转 创建测试
     * @group test101
     */
    public function testStoreTransfer()
    {
        // 创建一个产品
        $commodity = factory(Commodity::class)->create(
            [
                'user_id' => 80000,
                'weight' => 1,
                'length' => 1,
                'width' => 1,
                'height' => 1
            ]
        );
        // 创建一个入库订单
        $order = factory(InboundOrder::class)->create(
            [
                'user_id' => 80000,
                'warehouse_id' => 1,
                'is_transport' => true
            ]
        );
        $order->state = InboundOrder::STATE_ON_SHELVES;
        $order->save();
        $entryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $order->id,
            'order_id' => null
        ]);
        $entryBox->state = InboundOrderBox::STATE_CHECKED;
        $entryBox->save();
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $entryBox->id,
            'count' => 1,
            'mounted_count' => 1,
            'real_count' => 1,
        ]);
        $entryBox2 = factory(InboundOrderBox::class)->create([
            'entry_id' => $order->id,
            'order_id' => null
        ]);
        $entryBox2->state = InboundOrderBox::STATE_CHECKED;
        $entryBox2->save();
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $entryBox2->id,
            'count' => 1,
            'mounted_count' => 1,
            'real_count' => 1,
        ]);

        $order2 = factory(InboundOrder::class)->create(
            [
                'user_id' => 80000,
                'warehouse_id' => 1,
                'is_transport' => true
            ]
        );
        $order2->state = InboundOrder::STATE_ON_SHELVES;
        $order2->save();
        $entryBox22 = factory(InboundOrderBox::class)->create([
            'entry_id' => $order2->id,
            'order_id' => null,
        ]);
        $entryBox22->state = InboundOrderBox::STATE_CHECKED;
        $entryBox22->save();
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $entryBox22->id,
            'count' => 1,
            'mounted_count' => 1,
            'real_count' => 1,
        ]);
        $entryBox21 = factory(InboundOrderBox::class)->create([
            'entry_id' => $order2->id,
            'order_id' => null,
        ]);
        $entryBox21->state = InboundOrderBox::STATE_CHECKED;
        $entryBox21->save();
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $entryBox22->id,
            'count' => 1,
            'mounted_count' => 1,
            'real_count' => 1,
        ]);



        $data = [
            "erpName" => "Other",
            'erpOrderId' => 'O' . $this->faker->randomNumber(8),
            "isTransport" => true,
            "warehouseId" => 1,
            "boxItems" => [
                [
                    "entryId" => $order->entryId,
                    "boxId" => $entryBox->id,
                ]
                ,[
                    "entryId" => $order->entryId,
                    "boxId" => $entryBox2->id,
                ],
                [
                    "entryId" => $order2->entryId,
                    "boxId" => $entryBox22->id,
                ],
            ],
            "formData" => [
                "warehouseName" => "Amazon",
                "warehouseCode" => "MEM1",
                "thirdPartOrderId" => "ddh",
                "street1" => "3292 E Holmes Rd",
                "street2" => "test2",
                "country" => "US",
                "state" => "TN",
                "city" => "Memphis",
                "postalCode" => "38118",
                "subBoxType" => true,
                "reference" => "test2"
            ],
            "packingListFileBase64" => $this->testPDFBase64,
            "invoiceFileBase64" => $this->testPDFBase64,
            "otherFileBase64" => $this->testPDFBase64
        ];
        $data['warehouseId'] = 1;
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/outbound-orders/transfer', $data);
        $response->assertStatus(200);
        // 断言 packing slip url 被正确写入
        $order = OutboundOrder::query()->latest('id')->first();
        // 检查字段
        $this->assertNotEmpty($order->packing_list_url, $data['packingListFileBase64']);
        $this->assertNotEmpty($order->invoice_url, $data['invoiceFileBase64']);
        $this->assertNotEmpty($order->other_url, $data['otherFileBase64']);
        $this->assertEquals($order->erp_name, $data['erpName']);
        $this->assertEquals($order->erp_order_id, $data['erpOrderId']);
        $this->assertEquals($order->is_transport, $data['isTransport']);
        $this->assertEquals($order->warehouse_id, $data['warehouseId']);
        $this->assertEquals($order->reference_1, $data['formData']['reference']);
        $this->assertEquals($order->sub_box_type, $data['formData']['subBoxType']);

       // 2. 测试 国家字段 不规范
        $data['formData']['country'] = 'USA';
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/outbound-orders/transfer', $data);
        $response->assertStatus(400);
        $message = $response->json('message');
        $this->assertStringContainsString(Helper::trans('outbound-order-transfer-request.messages.form-data-country-max'), $message);

        $data['formData']['country'] = 'QQ';
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/outbound-orders/transfer', $data);
        $response->assertStatus(400);
        $message = $response->json('message');
        $this->assertStringContainsString(Helper::trans('outbound-order-transfer-request.messages.form-data-country-in'), $message);


    }


}
// @codingStandardsIgnoreEnd
