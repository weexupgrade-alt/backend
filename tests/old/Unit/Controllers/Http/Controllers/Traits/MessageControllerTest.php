<?php

namespace Http\Controllers\Traits;

use App\Commodity;
use App\InboundOrder;
use App\Message;
use App\MessageHelper;
use App\User;
use App\WarehouseStorage;
use Illuminate\Support\Facades\DB;
use Tests\old\Unit\UnitTestCase;

// @codingStandardsIgnoreStart
class MessageControllerTest extends UnitTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs()->andReturn([
                'balance' => 100,
                'credit' => 100,
            ]);
            $mock->shouldReceive('getUsers')->withAnyArgs();
            $mock->shouldReceive('pay')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => '运费',
                ],
                [
                    'key' => 'CHARGE_NAME_SIGCON',
                    'chinese_name' => '签收费',
                ],
                [
                    'key' => 'CHARGE_NAME_HANDLE',
                    'chinese_name' => '处理费',
                ],
                [
                    'key' => 'CHARGE_NAME_PACKING',
                    'chinese_name' => '包材费',
                ],
                [
                    'key' => 'CHARGE_NAME_SERVICE',
                    'chinese_name' => '服务费',
                ],
                [
                    'key' => 'CHARGE_NAME_FUEL',
                    'chinese_name' => '燃油费',
                ],
                [
                    'key' => 'CHARGE_NAME_ADDRESS_REMOTE',
                    'chinese_name' => '偏远地址附加费',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_LONG',
                    'chinese_name' => '超长附加费',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_WEIGHT',
                    'chinese_name' => '超重附加费',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_LARGE',
                    'chinese_name' => '超大件附加费',
                ],
                [
                    'key' => 'CHARGE_NAME_BUSY_SEASON',
                    'chinese_name' => '旺季附加费',
                ],
                [
                    'key' => 'CHARGE_NAME_CALSUR',
                    'chinese_name' => '加州地区附加费',
                ],
                [
                    'key' => 'CHARGE_NAME_INBOUND_FIRST',
                    'chinese_name' => 'CHARGE_NAME_INBOUND_FIRST',
                ],
                [
                    'key' => 'CHARGE_NAME_CHECK',
                    'chinese_name' => 'CHARGE_NAME_CHECK',
                ]
            ]);
        });
    }

    public function testBaseUserIndex()
    {
        $user = User::query()->find(80000);
        $url = 'home.messages.index';

        $response = $this->signIn($user)->get(route($url));
        $response->assertOk();

        // 插入一些数据看下
        MessageHelper::createLowerThanStorageMessage(
            80000,
            'sku',
            2,
            1
        );
        $response = $this->signIn($user)->get(route($url));
        $content = $response->json();
        // 看下内容
        $data = $content['data']['data'][0];
        $this->assertEquals('您的sku的库存已经低于预设的2，请安排补货。', $data['content']);

        $response = $this->signIn($user)->get(route($url, [
            'queryDateRange' => 'asdqwe - zxc'
        ]));
        $response->assertStatus(400);
        $response->assertJson([
            'message' => '日期格式错误',
        ]);
        $response = $this->signIn($user)->get(route($url, [
            'queryDateRange' => '2025-07-25 - 2025-07-26'
        ]));
        $response->assertOk();
    }

    // 来尝试 筛选一下仓库
    public function testFilterWarehouse()
    {
        $user = User::query()->find(80000);
        $url = 'home.messages.index';


        MessageHelper::createEntryReceivedMessages(
            80000,
            123,
            1
        );
        MessageHelper::createEntryReceivedMessages(
            80000,
            123,
            2
        );

        $response = $this->signIn($user)->get(route($url));
        $response->assertOk();
        $content = $response->json();
        // 正常查询应该能查询出来二个
        $this->assertCount(2, $content['data']['data']);
        // 筛选查询 只能查出来一个
        $response = $this->signIn($user)->get(route($url, [
            'warehouseId' => 1
        ]));
        $response->assertOk();
        $content = $response->json();
        // 看下内容
        $this->assertCount(1, $content['data']['data']);
    }

    // 筛选状态试试
    public function testFilterStatus()
    {
        $user = User::query()->find(80000);
        $url = 'home.messages.index';


        MessageHelper::createEntryReceivedMessages(
            80000,
            123,
            1
        );
        MessageHelper::createEntryReceivedMessages(
            80000,
            123,
            1
        );

        $response = $this->signIn($user)->get(route($url));
        $response->assertOk();
        $content = $response->json();
        // 正常查询应该能查询出来二个
        $this->assertCount(2, $content['data']['data']);
        // 修改其中一个状态
        $message = Message::query()->first();
        $message->status = Message::STATUS_READ;
        $message->save();

        // 筛选查询 只能查出来一个
        $response = $this->signIn($user)->get(route($url, [
            'status' => Message::STATUS_UNREAD
        ]));
        $response->assertOk();
        $content = $response->json();
        // 看下内容
        $this->assertCount(1, $content['data']['data']);
        $response = $this->signIn($user)->get(route($url, [
            'status' => Message::STATUS_READ
        ]));
        $response->assertOk();
        $content = $response->json();
        // 看下内容
        $this->assertCount(1, $content['data']['data']);
    }

    // 筛选一下不同空间
    public function testFilterNamespace()
    {
        $url = 'admin.messages.index';
        // 整理数据
        $app = app();
        $app->detectEnvironment(function () {
            return 'testModel';
        });
        $entry = new InboundOrder();
        $entry->user_id = 80000;
        $entry->entryId = 'abc001';
        MessageHelper::notifyReturnEntryCreated(
            $entry,
        );

        $entry = new InboundOrder();
        $entry->user_id = 80000;
        $entry->entryId = 'abc002';
        MessageHelper::notifyEntryCreated(
            $entry,
        );

        $response = $this->adminSignIn()->get(route($url));
        $content = $response->json();
        $response->assertOk();
        $this->assertCount(2, $content['data']['data']);

        // 开始进行筛选
        $response = $this->adminSignIn()->get(route($url, [
            'namespace' => 'main'
        ]));
        $response->assertOk();
        $content = $response->json();
        $this->assertCount(0, $content['data']['data']);

        $response = $this->adminSignIn()->get(route($url, [
            'namespace' => 'inbound'
        ]));
        $response->assertOk();
        $content = $response->json();
        $this->assertCount(2, $content['data']['data']);
    }

    // 筛选一下 内容中的用户id
    public function testFilterUserId()
    {
        $url = 'admin.messages.index';
        // 整理数据
        $app = app();
        $app->detectEnvironment(function () {
            return 'testModel';
        });
        $entry = new InboundOrder();
        $entry->user_id = 80000;
        $entry->entryId = 'abc001';
        MessageHelper::notifyReturnEntryCreated(
            $entry,
        );

        $entry = new InboundOrder();
        $entry->user_id = 80001;
        $entry->entryId = 'abc002';
        MessageHelper::notifyEntryCreated(
            $entry,
        );

        $response = $this->adminSignIn()->get(route($url));
        $content = $response->json();
        $response->assertOk();
        $this->assertCount(2, $content['data']['data']);

        $response = $this->adminSignIn()->get(route($url, [
            'filter_userid' => '80000'
        ]));
        $response->assertOk();
        $content = $response->json();
        $this->assertCount(1, $content['data']['data']);

        $response = $this->adminSignIn()->get(route($url, [
            'filter_userid' => '80001'
        ]));
        $response->assertOk();
        $content = $response->json();
        $this->assertCount(1, $content['data']['data']);

        $response = $this->adminSignIn()->get(route($url, [
            'filter_userid' => '80002'
        ]));
        $response->assertOk();
        $content = $response->json();
        $this->assertCount(0, $content['data']['data']);
    }

    /**
     * @test
     * @group zpc-test-123123
     * @return void
     */
    public function testFilterSkuOrBarcode()
    {
        $url = 'admin.messages.index';

        // 搞三个数据
        for ($i = 0; $i <= 2; $i++) {
            $bulkCommodity = factory(Commodity::class)->create([
                'user_id' => 80000,
            ]);
            $commodity = factory(Commodity::class)->create([
                'user_id' => 80000,
            ]);
            $storage = factory(WarehouseStorage::class)->create();
            $sourceStorage = factory(WarehouseStorage::class)->create();
            // 由于大转小， 小转大已经不在使用，只存在于历史数据当中，那么我们手动构造一些数据
            $message = new Message();
            $message->template = 'bulk_to_common';
            $message->content = [
                'user_id' => 80000,
                'origin_sku' => $bulkCommodity->SKU,
                'origin_barcode' => $bulkCommodity->barCode,
                'barcode' => $commodity->barCode,
                'count' => 2,
                'position' => $storage->container_id,
                'source_position' => $sourceStorage->container_id,
            ];
            $message->SKU = $bulkCommodity->SKU;
            $message->original_barcode = $bulkCommodity->barCode;
            $message->barcode = $commodity->barCode;
            $message->recipient_id = 1;
            $message->recipient_type = 'admin';
            $message->warehouse_id = 1;
            $message->namespace = 'bulk_to_common';
            $message->save();
        }

        $response = $this->adminSignIn()->get(route($url));
        $response->assertOk();
        $content = $response->json();
        $this->assertCount(3, $content['data']['data']);

        // 查询一个 barCode
        $message = Message::query()->first()->toArray();
        $response = $this->adminSignIn()->get(route($url, [
            'multiSkuOrBarCode' => $message['content']['barcode']
        ]));
        $content = $response->json();
        $this->assertCount(1, $content['data']['data']);

        // 查询两个
        $barcode = [];
        Message::query()->limit(2)->get()->each(function ($item) use (&$barcode) {
            $barcode[] = $item['content']['barcode'];
        });
        $response = $this->adminSignIn()->get(route($url, [
            'multiSkuOrBarCode' => implode(',', $barcode)
        ]));
        $content = $response->json();
        $this->assertCount(2, $content['data']['data']);
    }

    public function testFilterPosition()
    {
        $url = 'admin.messages.index';

        // 搞三个数据
        for ($i = 0; $i <= 2; $i++) {
            $bulkCommodity = factory(Commodity::class)->create([
                'user_id' => 80000,
            ]);
            $commodity = factory(Commodity::class)->create([
                'user_id' => 80000,
            ]);
            $storage = factory(WarehouseStorage::class)->create();
            $sourceStorage = factory(WarehouseStorage::class)->create();
            // 由于大转小， 小转大已经不在使用，只存在于历史数据当中，那么我们手动构造一些数据
            $message = new Message();
            $message->template = 'bulk_to_common';
            $message->content = [
                'user_id' => 80000,
                'origin_sku' => $bulkCommodity->SKU,
                'origin_barcode' => $bulkCommodity->barCode,
                'barcode' => $commodity->barCode,
                'count' => 2,
                'position' => $storage->container_id,
                'source_position' => $sourceStorage->container_id,
            ];
            $message->recipient_id = 1;
            $message->recipient_type = 'admin';
            $message->warehouse_id = 1;
            $message->namespace = 'bulk_to_common';
            $message->save();
        }

        $response = $this->adminSignIn()->get(route($url));
        $response->assertOk();
        $content = $response->json();
        $this->assertCount(3, $content['data']['data']);

        // 查询一个 barCode
        $message = Message::query()->first()->toArray();
        $response = $this->adminSignIn()->get(route($url, [
            'filter_position' => $message['content']['position']
        ]));
        $content = $response->json();
        $this->assertCount(1, $content['data']['data']);
    }

    /**
     * 测试一下单个已读
     * @return void
     */
    public function testShow()
    {
        $showUrl = 'home.messages.show';
        $indexUrl = 'home.messages.index';
        $user = User::query()->find(80000);

        MessageHelper::createLowerThanStorageMessage(
            80000,
            'sku',
            2,
            1
        );
        MessageHelper::createLowerThanStorageMessage(
            80000,
            'sku',
            2,
            1
        );
        $respone = $this->signIn($user)->get(route($indexUrl));
        $respone->assertOk();
        // 正常查询 查询出来两条数据
        $this->assertCount(2, $respone->json()['data']['data']);

        // 读一条数据
        $respone = $this->signIn($user)->get(route($showUrl, [
            'message' => Message::query()->first()->id
        ]));
        $respone->assertOk();

        // 筛选一下是否已读
        $respone = $this->signIn($user)->get(route($indexUrl, [
            'status' => Message::STATUS_READ
        ]));
        $respone->assertOk();
        // 正常查询 查询出来两条数据
        $this->assertCount(1, $respone->json()['data']['data']);
    }

    /**
     * 测试一下全部已读
     * @return void
     */
    public function testAllBatchRead()
    {
        $readAllUrl = 'home.messages.read-all-batch';
        $indexUrl = 'home.messages.index';
        $user = User::query()->find(80000);

        MessageHelper::createLowerThanStorageMessage(
            80000,
            'sku',
            2,
            1
        );
        MessageHelper::createLowerThanStorageMessage(
            80000,
            'sku',
            2,
            1
        );
        $respone = $this->signIn($user)->get(route($indexUrl));
        $respone->assertOk();
        // 正常查询 查询出来两条数据
        $this->assertCount(2, $respone->json()['data']['data']);

        // 读一条数据
        $respone = $this->signIn($user)->post(route($readAllUrl));
        $respone->assertOk();

        // 筛选一下是否已读
        $respone = $this->signIn($user)->get(route($indexUrl, [
            'status' => Message::STATUS_UNREAD
        ]));
        $respone->assertOk();
        // 正常查询 查询出来两条数据
        $this->assertCount(0, $respone->json()['data']['data']);
    }

    /**
     * 看下home 首页获取未读数量是否正常
     * @return void
     */
    public function testHomeBar()
    {
        $showUrl = 'home.messages.show';
        $bar = 'home.bar';
        $user = User::query()->find(80000);

        MessageHelper::createLowerThanStorageMessage(
            80000,
            'sku',
            2,
            1
        );
        MessageHelper::createLowerThanStorageMessage(
            80000,
            'sku',
            2,
            1
        );
        $respone = $this->signIn($user)->get(route($bar));
        $respone->assertOk();
        $content = $respone->json();
        // 正常查询 查询出来两条数据
        $this->assertEquals(2, $content['data']['unreadMessageCount']);

        // 读一条数据
        $respone = $this->signIn($user)->get(route($showUrl, [
            'message' => Message::query()->first()->id
        ]));
        $respone->assertOk();

        $respone = $this->signIn($user)->get(route($bar));
        $respone->assertOk();
        $content = $respone->json();
        // 正常查询
        $this->assertEquals(1, $content['data']['unreadMessageCount']);
    }

    /**
     * 看下 admin 首页获取未读数量是否正常
     * @return void
     */
    public function testAdminBar()
    {
        $showUrl = 'admin.messages.show';
        $bar = 'admin.dashboard';
        // 整理数据
        $app = app();
        $app->detectEnvironment(function () {
            return 'testModel';
        });
        $entry = new InboundOrder();
        $entry->user_id = 80000;
        $entry->entryId = 'abc001';
        MessageHelper::notifyReturnEntryCreated(
            $entry,
        );

        $entry = new InboundOrder();
        $entry->user_id = 80001;
        $entry->entryId = 'abc002';
        MessageHelper::notifyEntryCreated(
            $entry,
        );


        $respone = $this->adminSignIn()->get(route($bar));
        $respone->assertOk();
        $content = $respone->json();
        // 正常查询 查询出来两条数据
        $this->assertEquals(2, $content['data']['unreadMessageCount']);

        // 读一条数据
        $respone = $this->adminSignIn()->get(route($showUrl, [
            'message' => Message::query()->first()->id
        ]));
        $respone->assertOk();

        $respone = $this->adminSignIn()->get(route($bar));
        $respone->assertOk();
        $content = $respone->json();
        // 正常查询
        $this->assertEquals(1, $content['data']['unreadMessageCount']);
    }
}
// @codingStandardsIgnoreEnd
