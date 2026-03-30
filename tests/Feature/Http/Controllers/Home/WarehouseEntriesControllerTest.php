<?php

namespace Tests\Feature\Http\Controllers\Home;

use App\Commodity;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\Models\Acl\WarehouseCommodity;
use App\Models\Acl\WarehouseUser;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\User;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Home/WarehouseEntriesController.php
 */
// @codingStandardsIgnoreStart
class WarehouseEntriesControllerTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        Http::fake([
            '*v1/pdf/warehouse-entry-print*' => Http::response(['url' => 'https://test.pdf'], 200)
        ]);
        $this->mockUserPanel([]);
        $userInfo = User::where(['id' => 80000])->first();
        $this->signIn($userInfo);
    }

    /**
     * @return void
     * @todo 上传文件暂不支持测试
     * @group 332
     */
    public function testBatchStore()
    {
        $bodyList = array(
            0 =>
                array(
                    'language' => 'zh_CN',
                    'file' =>
                        array(),
                ),
        );
        foreach ($bodyList as $body) {
            $response = $this->json('POST', 'home/warehouse-entries/batch-create', $body);
            $response->assertStatus(422);
            $resMessage = $response->json('message');
            $this->assertEquals('上传文件为空', $resMessage);
        }
    }

    /**
     * @return void
     */
    public function testPrint()
    {
        $userId = 80000;
        $warehouseId = 1;
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);
        $entry = factory(InboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => $warehouseId,
            'entryId' => $this->faker->word(),
            'is_official_shipper' => true,
        ]);
        $warehouseEntryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        $warehouseEntryBoxItem = factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $warehouseEntryBox->id,
        ]);
        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id' => $userId,
            'entry_id' => $entry->id,
            'warehouse_id' => 1,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $outboundOrder->id,
            'orderable_type' => OutboundOrder::class
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $outboundOrder->id,
            'orderable_type' => OutboundOrder::class
        ]);
        $bodyList = array(
            0 =>
                array(
                    'language' => 'zh_CN',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/warehouse-entries/482735105882853376/print
             * method = GET
             * body = [{"token":"eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOi8vMTcyLjMxLjM2LjE5L2xvZ2luIiwiaWF0IjoxNjgwMzE1NTUxLCJleHAiOjE2ODA0MDE5NTEsIm5iZiI6MTY4MDMxNTU1MSwianRpIjoiZFdvNXdza2tCbGFieGhlZyIsInN1YiI6IjgyMDIyIiwicHJ2IjoiODdlMGFmMWVmOWZkMTU4MTJmZGVjOTcxNTNhMTRlMGIwNDc1NDZhYSJ9.3e8b80iNoqdsD6vsAktnAz0i-qOBYxHuv_5h5k0ISCw","language":"zh_CN"}]
             */
            $response = $this->json('GET', 'home/warehouse-entries/' . $entry->id . '/print', $body);
            $response->assertStatus(200);
        }
    }

    public function testPrintWithErrorId()
    {
        $response = $this->json('GET', 'home/warehouse-entries/' . $this->faker->numberBetween(1, 9999999) . '/print');
        $response->assertStatus(422);
    }


    /**
     * @return void
     */
    public function testChangeState()
    {
        $userId = 80000;
        $warehouseId = 1;
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);
        $entry = factory(InboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => $warehouseId,
            'entryId' => $this->faker->word(),
            'is_official_shipper' => true,
        ]);
        $warehouseEntryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $warehouseEntryBox->id,
        ]);

        $response = $this->json('PATCH', route('home.warehouse-entries.change-state', [
            'id' => $entry->id,
            'event' => 'confirm_shipping',
        ]));
        $response->assertStatus(200);

        // 测试头程单不存在或已删除，不能执行该操作
        $response = $this->json('PATCH', route('home.warehouse-entries.change-state', [
            'id' => 23432,
            'event' => 'confirm_shipping',
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->getContent(), true);
        $this->assertEquals('头程单不存在或已删除，不能执行该操作', $content['message']);
    }

    public function testIndex()
    {
        $bodyList = array(
            0 =>
                array(
                    'state' => 'on_shelves',
                    'exportExcel' => true,
                    'language' => 'zh_CN',
                ),
            1 =>
                array(
                    'state' => 'deleted',
                    'language' => 'zh_CN',
                ),
            2 =>
                array(
                    'state' => 'user_shipping',
                    'language' => 'zh_CN',
                ),
            3 =>
                array(
                    'language' => 'zh_CN',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/warehouse-entries
             * method = HEAD
             * body = [{"state":"on_shelves","exportExcel":"true","token":"eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOi8vMTcyLjMxLjM2LjE5L2xvZ2luIiwiaWF0IjoxNjgyMjk4MjY4LCJleHAiOjE2ODIzODQ2NjgsIm5iZiI6MTY4MjI5ODI2OCwianRpIjoiV2k2RUdIdzFucDR0dThEOSIsInN1YiI6IjgyMTk5IiwicHJ2IjoiODdlMGFmMWVmOWZkMTU4MTJmZGVjOTcxNTNhMTRlMGIwNDc1NDZhYSIsImVtcGxveWVlX3Rva2VuIjpudWxsfQ.kd7x2pYxY0GCsO4jnEg_EfT4WJ-xG-f2EhrDCg3uwbw","language":"zh_CN"}]
             */
            $response = $this->json('HEAD', 'home/warehouse-entries', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testStoreSuccess()
    {
        $userId = 80000;
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);

        $formData = [
            'data' => [
                'isOfficialShipper' => false,
                'entryType' => 'express',
                'trackingNumber' => '00000000',
                'warehouseId' => 1,
                'boxes' => [
                    [
                        'box_id' => 1,
                        'count' => 1,
                        'items' => [
                            [
                                'id' => $commodity->id,
                                'count' => 1,
                            ],
                        ],
                    ],
                ],
            ]
        ];


        $response = $this->json('POST', 'home/warehouse-entries', $formData);
        $response->assertStatus(200);

        $this->assertEquals(1, InboundOrder::query()
            ->where([
                'user_id' => '80000',
                'trackingNumber' => '00000000',
                'entry_type' => 'express',
                'is_official_shipper' => false,
                'is_transport' => false,
                'load_type' => null,
            ])
            ->count());

        $formData1 = $formData;
        $formData1['data']['entryType'] = InboundOrder::TYPE_FULL;
        $formData1['data']['loadType'] = InboundOrder::LOAD_TYPE_FLOOR;

        $response = $this->json('POST', 'home/warehouse-entries', $formData1);
        $response->assertStatus(200);


        $this->assertEquals(1, InboundOrder::query()
            ->where([
                'user_id' => '80000',
                'trackingNumber' => '00000000',
                'entry_type' => InboundOrder::TYPE_FULL,
                'load_type' => InboundOrder::LOAD_TYPE_FLOOR,
                'is_official_shipper' => false,
                'is_transport' => false,
            ])
            ->count());

        $warehouseId = User::query()
            ->where('id', $userId)
            ->value('default_warehouse');

        // 仓库-产品关系，仓库客户关系是否建立
        $this->assertTrue(
            WarehouseCommodity::query()
                ->where([
                    'warehouse_id' => $warehouseId,
                    'commodity_id' => $commodity->id,
                ])
                ->exists()
        );

        $this->assertTrue(
            WarehouseUser::query()
                ->where([
                    'warehouse_id' => $warehouseId,
                    'user_id' => $userId,
                ])
                ->exists()
        );
    }

    /**
     * 进行一个数据量超大的测试
     * @return void
     */
    public function testStoreFailWhenBoxItemTooMany()
    {
        $user = User::query()->find(80000);
        $url = route('home.warehouse-entries.store');
        // 整理一下数据
        $commodity1 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        // 整理请求数据
        $request = [
            'data' => [
                'isOfficialShipper' => false,
                'entryType' => 'express',
                'trackingNumber' => 'zxczxc',
                'commercialInvoiceUrl' => null,
                'packingListUrl' => null,
                'customsFileUrl' => null,
                'warehouseId' => 1,
                'boxes' => [
                    // 1500个箱子，每个箱子里面有1个商品， 那么就是 1500 个产品数据插入，以及 1500个箱子数据插入，3000个数据插入，超过了限制
                    [
                        'count' => 1500,
                        'items' => [
                            [
                                'id' => $commodity1->id,
                                'count' => 1,
                            ]
                        ]
                    ],
                ],
            ],
        ];
        $response = $this->signIn($user)->post($url, $request);
        $response->assertStatus(422);
        $response->assertJson([
            'message' => '箱子以及箱子物品数量过多，请使用批量创建功能来进行创建或修改。',
        ]);

        // 创建一个正常的
        $request = [
            'data' => [
                'isOfficialShipper' => false,
                'entryType' => 'express',
                'trackingNumber' => 'zxczxc',
                'commercialInvoiceUrl' => null,
                'packingListUrl' => null,
                'customsFileUrl' => null,
                'warehouseId' => 1,
                'boxes' => [
                    // 1500个箱子，每个箱子里面有1个商品， 那么就是 1500 个产品数据插入，以及 1500个箱子数据插入，3000个数据插入，超过了限制
                    [
                        'count' => 1000,
                        'items' => [
                            [
                                'id' => $commodity1->id,
                                'count' => 1,
                            ]
                        ]
                    ],
                ],
            ],
        ];
        $response = $this->signIn($user)->post($url, $request);
        $response->assertOk();
    }

    /**
     * @test
     * 先测试一个普通的创建入库单主要看下 item_count 写入是否正常
     * @group test-warehouse-entry-store-item-count-ok
     * @group zpc-test-231227
     */
    public function testStoreWhenItemCountOk(): void
    {
        $user = User::query()->find(80000);
        $url = route('home.warehouse-entries.store');
        // 整理一下数据
        $commodity1 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $commodity2 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);

        // 整理请求数据
        $request = [
            'data' => [
                'isOfficialShipper' => false,
                'entryType' => 'express',
                'trackingNumber' => 'zxczxc',
                'commercialInvoiceUrl' => null,
                'packingListUrl' => null,
                'customsFileUrl' => null,
                'warehouseId' => 1,
                'boxes' => [
                    [
                        'box_id' => 1,
                        'count' => 1,
                        'items' => [
                            [
                                'id' => $commodity1->id,
                                'count' => 2,
                            ]
                        ]
                    ],
                    [
                        'box_id' => 2,
                        'count' => 1,
                        'items' => [
                            [
                                'id' => $commodity2->id,
                                'count' => 3,
                            ]
                        ]
                    ]
                ],
            ],
        ];
        $response = $this->signIn($user)->post($url, $request);
        $response->assertOk();
        // 看下头程单 item_count 数量是否正确
        $entry = InboundOrder::query()->where('user_id', 80000)->orderByDesc('id')->first();
        $this->assertEquals(5, $entry->item_count);

        // 好，创建没问题， item_count 成功写入，那么试一下修改，修改头程单的时候，item_count 是否会自动更新
        $url = '/home/warehouse-entries/' . $entry->id;
        // 整理修改数据
        $request = [
            'data' => [
                'isOfficialShipper' => false,
                'entryType' => 'express',
                'trackingNumber' => 'zxczxc',
                'commercialInvoiceUrl' => null,
                'packingListUrl' => null,
                'customsFileUrl' => null,
                'warehouseId' => 1,
                'boxes' => [
                    [
                        'box_id' => 1,
                        'count' => 1,
                        'items' => [
                            [
                                'id' => $commodity1->id,
                                'count' => 12,
                            ]
                        ]
                    ],
                    [
                        'box_id' => 2,
                        'count' => 1,
                        'items' => [
                            [
                                'id' => $commodity2->id,
                                'count' => 13,
                            ]
                        ]
                    ]
                ],
            ],
        ];
        $response = $this->signIn($user)->patch($url, $request);
        $response->assertOk();
        $entry->refresh();
        // 验证下数据准确性
        $this->assertEquals(25, $entry->item_count);
    }

    /**
     * @return void
     */
    public function testShow()
    {
        $entry = factory(InboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
        ]);
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/warehouse-entries/482041698856341504
             * method = GET
             * body = [[]]
             */
            $response = $this->json('GET', 'home/warehouse-entries/' . $entry->id, $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testUpdate()
    {
        $userId = 80000;
        $warehouseId = 1;
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);
        $entry = factory(InboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => $warehouseId,
            'entryId' => $this->faker->word(),
        ]);
        $warehouseEntryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        $warehouseEntryBoxItem = factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $warehouseEntryBox->id,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'data' =>
                        array(
                            'isOfficialShipper' => false,
                            'entryType' => 'express',
                            'trackingNumber' => '1ZCC78500302010099',
                            'commercialInvoiceUrl' => null,
                            'packingListUrl' => null,
                            'customsFileUrl' => null,
                            'remark' => '温生海运，编号A-13箱，',
                            'warehouseId' => $warehouseId,
                            'boxes' =>
                                array(
                                    0 =>
                                        array(
                                            'box_id' => $warehouseEntryBox->id,
                                            'count' => 1,
                                            'items' =>
                                                array(
                                                    0 =>
                                                        array(
                                                            'id' => $commodity->id,
                                                            'count' => 50,
                                                        ),
                                                ),
                                        ),
                                ),
                        ),
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/warehouse-entries/481397543712985088
             * method = PATCH
             * body = [{"data":{"isOfficialShipper":false,"entryType":"express","trackingNumber":"1ZCC78500302010099","commercialInvoiceUrl":null,"packingListUrl":null,"customsFileUrl":null,"remark":"\u6e29\u751f\u6d77\u8fd0\uff0c\u7f16\u53f7A-13\u7bb1\uff0c","boxes":[{"box_id":1,"items":[{"id":"422656831962353664","count":50}]},{"box_id":2,"items":[{"id":"422661642166341632","count":35}]},{"box_id":3,"items":[{"id":"422661642166341632","count":35}]},{"box_id":4,"items":[{"id":122271,"count":60}]},{"box_id":5,"items":[{"id":113720,"count":14},{"id":110808,"count":54}]},{"box_id":6,"items":[{"id":113720,"count":14},{"id":110808,"count":54}]},{"box_id":7,"items":[{"id":124171,"count":35},{"id":122495,"count":40},{"id":110545,"count":100}]},{"box_id":8,"items":[{"id":116065,"count":98}]},{"box_id":9,"items":[{"id":"352295336548634624","count":50},{"id":110810,"count":100},{"id":110198,"count":100},{"id":116064,"count":30},{"id":116065,"count":2}]},{"box_id":10,"items":[{"id":130935,"count":50},{"id":122574,"count":30},{"id":"477326281244020736","count":50},{"id":"352295762639589376","count":80}]},{"box_id":11,"items":[{"id":124069,"count":180}]},{"box_id":12,"items":[{"id":"478474464221335552","count":60},{"id":118115,"count":20},{"id":124069,"count":120}]},{"box_id":13,"items":[{"id":113720,"count":18},{"id":118115,"count":80}]}]}}]
             */
            $response = $this->json('PATCH', 'home/warehouse-entries/' . $entry->id, $body);
            $response->assertStatus(200);

            $entry->refresh();
            $this->assertEquals('1ZCC78500302010099', $entry->trackingNumber);
            $this->assertEquals('温生海运，编号A-13箱，', $entry->remark);
        }
    }

    /**
     * @return void
     */
    //    public function testDestroy()
    //    {
    //        $entry = factory(InboundOrder::class)->create([
    //            'user_id' => 80000,
    //            'warehouse_id' => 1,
    //            'entryId' => $this->faker->word(),
    //        ]);
    //        $bodyList = array(
    //            0 =>
    //                array(),
    //        );
    //        foreach ($bodyList as $body) {
    //            /**
    //             * url = /home/warehouse-entries/482504152564502528
    //             * method = DELETE
    //             * body = [[]]
    //             */
    //            $response = $this->json('DELETE', 'home/warehouse-entries/' . $entry->id, $body);
    //            $response->assertStatus(200);
    //        }
    //    }

    /**
     * @return void
     */
    public function testEntryDetail()
    {
        $entry = factory(InboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
        ]);
        $bodyList = array(
            0 =>
                array(
                    'g' => '1680316651844',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/warehouse-entries/479168337214050304/detail
             * method = GET
             * body = [{"g":"1680316651844"}]
             */
            $response = $this->json('GET', 'home/warehouse-entries/' . $entry->id . '/detail', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testUpdateBeforeShipping()
    {
        $userId = 80000;
        $warehouseId = 1;
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);
        $entry = factory(InboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => $warehouseId,
            'entryId' => $this->faker->word(),
        ]);
        $entry->state = InboundOrder::STATE_CONFIRMED;
        $entry->save();
        $warehouseEntryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        $warehouseEntryBoxItem = factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $warehouseEntryBox->id,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'isOfficialShipper' => false,
                    'entryType' => 'express',
                    'trackingNumber' => '396444130537',
                    'commercialInvoiceUrl' => null,
                    'packingListUrl' => null,
                    'customsFileUrl' => null,
                    'remark' => null,
                    'warehouseId' => $warehouseId,
                    'boxes' =>
                        array(
                            0 =>
                                array(
                                    'box_id' => $warehouseEntryBox->id,
                                    'count' => 1,
                                    'items' =>
                                        array(
                                            0 =>
                                                array(
                                                    'id' => $commodity->id,
                                                    'count' => 60,
                                                ),
                                        ),
                                ),
                        ),
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/warehouse-entries/482041698856341504/update-before-shipping
             * method = PATCH
             * body = [{"isOfficialShipper":false,"entryType":"express","trackingNumber":"396444130537","commercialInvoiceUrl":null,"packingListUrl":null,"customsFileUrl":null,"remark":null,"boxes":[{"box_id":1,"items":[{"id":"425200370168500224","count":60}]},{"box_id":2,"items":[{"id":"425200370168500224","count":60}]},{"box_id":3,"items":[{"id":"425200370168500224","count":60}]},{"box_id":4,"items":[{"id":"425200370168500224","count":60}]},{"box_id":5,"items":[{"id":"425200370168500224","count":60}]},{"box_id":6,"items":[{"id":"425200370168500224","count":60}]},{"box_id":7,"items":[{"id":"425200370168500224","count":60}]},{"box_id":8,"items":[{"id":"425200370168500224","count":60}]},{"box_id":9,"items":[{"id":"413201418497953792","count":120}]},{"box_id":10,"items":[{"id":"413201418497953792","count":120}]},{"box_id":11,"items":[{"id":130944,"count":14}]},{"box_id":12,"items":[{"id":"479533926201823232","count":40},{"id":130944,"count":10}]},{"box_id":13,"items":[{"id":130948,"count":10},{"id":130950,"count":3}]},{"box_id":14,"items":[{"id":130954,"count":5},{"id":"479535391595171840","count":6}]},{"box_id":15,"items":[{"id":130951,"count":8}]},{"box_id":16,"items":[{"id":134990,"count":18}]},{"box_id":17,"items":[{"id":134990,"count":18}]},{"box_id":18,"items":[{"id":134990,"count":18}]},{"box_id":19,"items":[{"id":126751,"count":24}]},{"box_id":20,"items":[{"id":126751,"count":24}]},{"box_id":21,"items":[{"id":126751,"count":24}]}]}]
             */
            $response = $this->json('PATCH', 'home/warehouse-entries/' . $entry->id . '/update-before-shipping', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * 测试下，如果头程箱子数量超过1000个，并且物品也合起来超过1000个，查看下更新的时候，是否能正常的删除箱子
     * @return void
     */
    public function testUpdateWhenBoxesAndItemsExceed1000Delete()
    {
        $userId = 80000;
        $warehouseId = 1;
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);
        $entry = factory(InboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => $warehouseId,
            'entryId' => $this->faker->word(),
        ]);
        $entry->state = InboundOrder::STATE_CONFIRMED;
        $entry->save();
        $warehouseEntryBox = factory(InboundOrderBox::class, 1200)->create([
            'entry_id' => $entry->id,
        ]);
        $body = array(
            'isOfficialShipper' => false,
            'entryType' => 'express',
            'trackingNumber' => '396444130537',
            'commercialInvoiceUrl' => null,
            'packingListUrl' => null,
            'customsFileUrl' => null,
            'remark' => null,
            'warehouseId' => $warehouseId,
            'boxes' =>
                array(
                    0 =>
                        array(
                            'box_id' => $warehouseEntryBox[0]->id,
                            'count' => 1,
                            'items' =>
                                array(
                                    0 =>
                                        array(
                                            'id' => $commodity->id,
                                            'count' => 60,
                                        ),
                                ),
                        ),
                ),
        );
        $response = $this->json('PATCH', 'home/warehouse-entries/' . $entry->id . '/update-before-shipping', $body);
        $response->assertStatus(200);

        // 这个时候，应该1200个箱子都被删除完了，只剩下了 1个箱子
        $entry->refresh();
        $this->assertEquals(1, $entry->boxes->count());
    }

    public function testUpdateBeforeShipping2()
    {
        $userId = 80000;
        $warehouseId = 1;
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);
        $entry = factory(InboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => $warehouseId,
            'entryId' => $this->faker->word(),
        ]);
        $entry->state = InboundOrder::STATE_CONFIRMED;
        $entry->save();
        $warehouseEntryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        $warehouseEntryBoxItem = factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $warehouseEntryBox->id,
        ]);
        $body = array(
            'isOfficialShipper' => false,
            'entryType' => 'express',
            'trackingNumber' => '396444130537',
            'commercialInvoiceUrl' => null,
            'packingListUrl' => null,
            'customsFileUrl' => null,
            'remark' => null,
            'warehouseId' => $warehouseId,
            'boxes' =>
                array(
                    0 =>
                        array(
                            'box_id' => $warehouseEntryBox->id,
                            'count' => 1,
                            'items' =>
                                array(
                                    0 =>
                                        array(
                                            'id' => $commodity->id,
                                            'count' => 60,
                                        ),
                                ),
                        ),
                ),
        );
        $response = $this->json('PATCH', 'home/warehouse-entries/' . $entry->id . '/update-before-shipping', $body);
        $response->assertStatus(200);

        $entry->refresh();
        $boxes = $entry->boxes;
        $this->assertEquals(InboundOrderBox::STATE_WAIT, $boxes[0]['state']);
    }

    /**
     * @test
     * @group home-warehouse-entries
     * @return void
     */
    public function testspreadBatchDelete(): void
    {
        $arrData = [
            'ware1' => factory(InboundOrder::class)->create([
                'user_id' => 80000,
                'trackingNumber' => 'test_kuaidi_0001',
                'warehouse_id' => 1,
            ]),
            'ware2' => factory(InboundOrder::class)->create([
                'user_id' => 80000,
                'trackingNumber' => 'test_kuaidi_0002',
                'warehouse_id' => 1,
            ])
        ];
        $user = User::query()->where(['id' => 80000])->first();

        $requestData = [
            'state' => InboundOrder::STATE_DRAFT,
            'ids' => [
                $arrData['ware1']->id,
                $arrData['ware2']->id,
            ],
        ];

        $response = $this->signIn($user)->delete(route('home.warehouse-entries.spread-batch-delete', $requestData));
        $content = json_decode($response->content(), true);
        $this->assertEquals(2, $content['data']['totalTargetNum']);

        unset($requestData['state']);
        $response = $this->signIn($user)->delete(route('home.warehouse-entries.spread-batch-delete', $requestData));
        $content = json_decode($response->content(), true);
        $this->assertEquals('状态字段为必填项。', $content['message']);

        $requestData['state'] = InboundOrder::STATE_ON_SHELVES;
        $response = $this->signIn($user)->delete(route('home.warehouse-entries.spread-batch-delete', $requestData));
        $content = json_decode($response->content(), true);
        $this->assertEquals('请先选择合适的状态。', $content['message']);
    }

    /**
     * @return void
     */
    public function testStoreRequestValidate()
    {
        $userId = 80000;
        $warehouseId = 1;
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);
        $entry = factory(InboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => $warehouseId,
            'entryId' => $this->faker->word(),
        ]);
        $warehouseEntryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        $warehouseEntryBoxItem = factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $warehouseEntryBox->id,
        ]);

        $formData = [
            'data' => [
                'isOfficialShipper' => false,
                'entryType' => 'express',
                'trackingNumber' => '00000000',
                'warehouseId' => $warehouseId,
                'boxes' => [
                    [
                        'box_id' => $warehouseEntryBox->id,
                        'count' => 1,
                        'items' => [
                            [
                                'id' => $commodity->id,
                                'count' => 1,
                            ],
                        ],
                    ],
                ],
            ]
        ];

        $formData1 = $formData;
        unset($formData1['data']['isOfficialShipper']);
        $response = $this->json('POST', 'home/warehouse-entries', $formData1);
        $response->assertStatus(400);

        $response->assertExactJson([
            'message' => '是否至美通承运必填，请核对',
            'code' => 400
        ]);

        $formData2 = $formData;
        unset($formData2['data']['entryType']);
        $response = $this->json('POST', 'home/warehouse-entries', $formData2);
        $response->assertStatus(400);

        $response->assertExactJson([
            'message' => '发货类型必填',
            'code' => 400
        ]);

        $formData3 = $formData;
        unset($formData3['data']['trackingNumber']);
        $response = $this->json('POST', 'home/warehouse-entries', $formData3);
        $response->assertStatus(400);
        $response->assertExactJson([
            'message' => '运单号/柜号必填，请核对',
            'code' => 400
        ]);

        $formData4 = $formData;
        unset($formData4['data']['boxes']);
        $response = $this->json('POST', 'home/warehouse-entries', $formData4);
        $response->assertStatus(400);
        $response->assertExactJson([
            'message' => '没有设置箱子',
            'code' => 400
        ]);

        $formData5 = $formData;
        $formData5['data']['entryType'] = 'unknown';
        $response = $this->json('POST', 'home/warehouse-entries', $formData5);
        $response->assertStatus(400);
        $response->assertExactJson([
            'message' => '不支持的发货类型，请核对',
            'code' => 400
        ]);

        $formData6 = $formData;
        $formData6['data']['isOfficialShipper'] = true;
        $formData6['data']['entryType'] = 'partly';
        $response = $this->json('POST', 'home/warehouse-entries', $formData6);
        $response->assertStatus(400);
        $response->assertExactJson([
            'message' => 'Commercial Invoice/Packing List/Customs File required.',
            'code' => 400
        ]);

        $formData7 = $formData;
        $formData7['data']['entryType'] = InboundOrder::TYPE_FULL;

        $response = $this->json('POST', 'home/warehouse-entries', $formData7);
        $response->assertStatus(400);
        $response->assertExactJson([
            'message' => '发货类型为「整柜」时，装载类型必填',
            'code' => 400
        ]);

        $formData8 = $formData;
        $formData8['data']['entryType'] = InboundOrder::TYPE_FULL;
        $formData8['data']['loadType'] = 'haha';

        $response = $this->json('POST', 'home/warehouse-entries', $formData8);
        $response->assertStatus(400);
        $response->assertExactJson([
            'message' => '选定的装载类型是无效的',
            'code' => 400
        ]);
    }

    /**
     * @return void
     */
    public function testUpdateRequestValidate()
    {
        $userId = 80000;
        $warehouseId = 1;
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);
        $entry = factory(InboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => $warehouseId,
            'entryId' => $this->faker->word(),
        ]);
        $warehouseEntryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        $warehouseEntryBoxItem = factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $warehouseEntryBox->id,
        ]);

        $formData = [
            'data' => [
                'isOfficialShipper' => false,
                'entryType' => 'express',
                'trackingNumber' => '1ZCC78500302010099',
                'commercialInvoiceUrl' => null,
                'packingListUrl' => null,
                'customsFileUrl' => null,
                'remark' => '温生海运，编号A-13箱，',
                'warehouseId' => $warehouseId,
                'boxes' => [
                    [
                        'box_id' => $warehouseEntryBox->id,
                        'count' => 1,
                        'items' => [
                            [
                                'id' => $commodity->id,
                                'count' => 50,
                            ],
                        ],
                    ],
                ],
            ]
        ];

        $response = $this->json('PATCH', 'home/warehouse-entries/' . $entry->id + 1, $formData);
        $response->assertStatus(400);
        $response->assertExactJson([
            'message' => '订单不存在，请核对',
            'code' => 400
        ]);

        $entry->state = InboundOrder::STATE_CONFIRMED;
        $entry->save();
        $response = $this->json('PATCH', 'home/warehouse-entries/' . $entry->id, $formData);
        $response->assertStatus(400);
        $response->assertExactJson([
            'message' => '订单非草稿状态，请核对',
            'code' => 400
        ]);
    }

    /**
     * @return void
     */
    public function testUpdateBeforeShippingRequestValidate()
    {
        $userId = 80000;
        $warehouseId = 1;
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);
        $entry = factory(InboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => $warehouseId,
            'entryId' => $this->faker->word(),
        ]);

        $warehouseEntryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $warehouseEntryBox->id,
        ]);

        $formData = [
            'isOfficialShipper' => false,
            'entryType' => 'express',
            'trackingNumber' => '396444130537',
            'commercialInvoiceUrl' => null,
            'packingListUrl' => null,
            'customsFileUrl' => null,
            'remark' => null,
            'boxes' => [
                [
                    'box_id' => $warehouseEntryBox->id,
                    'items' => [
                        [
                            'id' => $commodity->id,
                            'count' => 60,
                        ],
                    ],
                ],
            ],
        ];

        $response = $this->json('PATCH', 'home/warehouse-entries/' . $entry->id + 1 . '/update-before-shipping', $formData);
        $response->assertStatus(400);
        $response->assertExactJson([
            'message' => '订单不存在，请核对',
            'code' => 400
        ]);

        $response = $this->json('PATCH', 'home/warehouse-entries/' . $entry->id . '/update-before-shipping', $formData);
        $response->assertStatus(400);
        $response->assertExactJson([
            'message' => '订单非已确认状态和在途状态，请核对',
            'code' => 400
        ]);

        $entry->state = InboundOrder::STATE_CONFIRMED;
        $entry->save();
        $formData['boxes'] = ['sfsd'];
        $response = $this->json('PATCH', 'home/warehouse-entries/' . $entry->id . '/update-before-shipping', $formData);
        $response->assertStatus(400);
        $response->assertExactJson([
            'message' => '没有设置箱子',
            'code' => 400
        ]);
    }


    /**
     * 导入装箱单，文件是错误的情况
     */
    public function testBatchStoreBoxWhileFileError()
    {
        $response = $this->post(route('home.warehouse-entries.batch-store-boxes'), [
            'file' => '',
        ]);
        $this->assertEquals("文件上传错误", $response->json('message'));
    }

    /**
     * 导入装箱单： sku 不存在的情况 ，应当导入不成功
     */
    public function testBatchStoreBoxWhileSkuNotExist()
    {
        $response = $this->post(route('home.warehouse-entries.batch-store-boxes'), [
            'file' => new UploadedFile(
                base_path('tests/old/files/入库单sku导入模板-sku不存在.xlsx'),
                '入库单sku导入模板-sku不存在.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                null,
                true
            ),
        ]);
        $this->assertEquals(422, $response->getStatusCode());
    }

    /**
     * 导入装箱单：统一箱子 sku 重复
     */
    public function testBatchStoreBoxWhileSkuRepeated()
    {
        factory(Commodity::class)->create([
            'user_id' => 80000,
            'SKU' => 'sku1', // 这个 sku1 于测试文件中重复
        ]);
        $response = $this->post(route('home.warehouse-entries.batch-store-boxes'), [
            'file' => new UploadedFile(
                base_path('tests/old/files/入库单sku导入模板-sku重复.xlsx'),
                '入库单sku导入模板-sku重复.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                null,
                true
            ),
        ]);
        $this->assertEquals(422, $response->getStatusCode());
    }

    /**
     * 同箱子标识的 箱子数量不一致
     */
    public function testBatchStoreBoxWhileBoxCountNotEqual()
    {
        $this->withoutExceptionHandling();
        factory(Commodity::class)->create([
            'user_id' => 80000,
            'SKU' => 'sku1',
        ]);

        factory(Commodity::class)->create([
            'user_id' => 80000,
            'SKU' => 'sku2',
        ]);
        $response = $this->post(route('home.warehouse-entries.batch-store-boxes'), [
            'file' => new UploadedFile(
                base_path('tests/old/files/入库单sku导入模板-箱子数量不一致.xlsx'),
                '入库单sku导入模板-箱子数量不一致.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                null,
                true
            ),
        ]);
        $this->assertEquals(422, $response->getStatusCode());
    }

    /**
     * 导入装箱单成功的情况
     */
    public function testBatchStoreBoxSuccess()
    {
        factory(Commodity::class)->create([
            'user_id' => 80000,
            'SKU' => 'sku1',
        ]);

        factory(Commodity::class)->create([
            'user_id' => 80000,
            'SKU' => 'sku2',
        ]);
        $response = $this->post(route('home.warehouse-entries.batch-store-boxes'), [
            'file' => new UploadedFile(
                base_path('tests/old/files/入库单sku导入模板-成功.xlsx'),
                '入库单sku导入模板-成功.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                null,
                true
            ),
        ]);
        $response->assertOk();
    }
    /**
     * 顺丰账户 - 测试 模糊查询 SKU
     * @group SfExpress
     */
    public function testSfSkuSearch()
    {
        config(['sf_express.test.user_id' => 80000]);
        // 创建个入库单
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
            'SKU' => 'SF-123456',
        ]);
        $entry = factory(InboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
        ]);

        $warehouseEntryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $warehouseEntryBox->id,
        ]);
        $response = $this->json('GET', 'home/warehouse-entries', [
            'language' => 'zh_CN',
            'multiSkuOrBarCode' => 'SF'
        ]);
        $response->assertStatus(200);
        // 拿到 0 下的 items 的 commodity_id 应该等于 $commodity->id
        $content = json_decode($response->getContent(), true);
        $this->assertEquals($commodity->id, $content['data']['data'][0]['items'][0]['commodity_id']);
        // 断言头程号
        $this->assertEquals($entry->entryId, $content['data']['data'][0]['entryId']);
    }
}
// @codingStandardsIgnoreEnd
