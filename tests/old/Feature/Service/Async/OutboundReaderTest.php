<?php

namespace Tests\Feature\Service\Async;

use App\BackendTask;
use App\Commodity;
use App\Console\Commands\Sys\AsyncTask\BackendTaskImportDel;
use App\Exceptions\LogicException;
use App\Helper;
use App\Models\WarehouseShippingChannel;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\PackingMaterial;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Outbound\OutboundOrdersExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Outbound\OutboundOrderReader;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Redis;
use Tests\old\FeatureTestCase;

// @codingStandardsIgnoreStart
class OutboundReaderTest extends FeatureTestCase
{
    use DatabaseTransactions;

    protected int $userId;

    protected $reader;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $userInfo = User::where(['id' => 80000])->first();
        $this->userId = $userInfo->id;
        $this->reader = new OutboundOrderReader();
        $this->signIn($userInfo);
    }
    /**
     * @return void
     * test 兜底脚本清理脏数据
     * @group v2excel
     */
    public function testItDeletesDirtyDataAndClearsRedis()
    {
        // 创建任务
        $task = factory(BackendTask::class)->create([
            'type' => OutboundOrdersExcelReader::TYPE,
            'status' => BackendTask::STATUS_ENDED,
        ]);

        $order = factory(OutboundOrder::class)->create();
        $commodity = factory(Commodity::class)->create([
            'user_id' => $order->user_id,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);

        // 写入 Redis key
        $redisKey = Helper::REDIS_KEY_PREFIX . "import:outbound:{$task->id}:" . $order->id;
        Redis::set($redisKey, $order->id);
        // 执行命令
        $this->artisan('sys:backend-task-import-del')->run();
        $order->refresh();
        // 断言已被软删
        $this->assertSoftDeleted('outbound_orders', ['id' => $order->id]);
        $this->assertSoftDeleted('order_items', ['orderable_id' => $order->id]);
        $this->assertSoftDeleted('order_addresses', ['orderable_id' => $order->id]);

        // 断言 Redis key 已被删除
        $this->assertNull(Redis::get($redisKey));
    }

    /**
     * 测试导入一件代发成功场景
     * @group v2excel
     */
    public function testSuccess()
    {
        // 创建异步任务
        $createBackendTask = $this->reader->pushProcess(
            OutboundOrdersExcelReader::class,
            '',
            ['2']
        );

        // 获取一个仓库代码
        $warehouse = Warehouse::query()->first();

        // 创建一个产品
        $commodity = factory(Commodity::class)->create(
            [
                'user_id' => $this->userId,
                'weight' => 1,
                'length' => 1,
                'width' => 1,
                'height' => 1
            ]
        );
        // 创建一个渠道
        $shippingChannel = factory(WarehouseShippingChannel::class)->create(
            ['warehouse_id' => $warehouse->id, 'channel_key' => 'ZIPTO_EXP']
        );

        // 准备数据
        $data = [
            [
                'ref_no'              => $this->faker->randomNumber(8),
                'warehouse_id'        => $warehouse->id,
                'SKU'                 => $commodity->SKU,
                'count'               => 1,
                'shop_name'           => null,
                'postal_code'         => $this->faker->randomNumber(5),
                'street1'             => '4101 W 42 PL',
                'street2'             => null,
                'street3'             => null,
                'contact_name'        => 'PAC',
                'country'             => 'US',
                'state'               => 'IL',
                'city'                => 'Chicago',
                'phone'               => $this->faker->phoneNumber,
                'shipping_channel_key' => $shippingChannel->channel_key,
                'package_type'        => 'plastic',
                'is_sigcon'           => false,
                'identifier'          => 2,
                'commodities'         => [
                    [
                        'SKU'   => $commodity->SKU,
                        'count' => 1,
                        'commodity_id' => $commodity->id,
                    ]
                ]
            ],
            [
                'ref_no'              => $this->faker->randomNumber(8),
                'identifier'          => 2,
                'shipping_channel_key' => $shippingChannel->channel_key,
                'warehouse_id'        => $warehouse->id,
                'end'                 => true,
                'commodities'         => [
                    [
                        'SKU'   => $commodity->SKU,
                        'count' => 1,
                        'commodity_id' => $commodity->id,
                    ]
                ]
            ]
        ];
        foreach ($data as $item){
            // 异步导入插入数据库方法
            $result = $this->reader->setRow($item, $this->userId, $createBackendTask['id']);

            // 断言成功
            $this->assertTrue($result);
        }

        // 查询数据库任务是否成功
        $backendTask = BackendTask::query()->find($createBackendTask['id']);
        $this->assertEquals(BackendTask::STATUS_ENDED, $backendTask->status);
        // 查询数据库订单是否成功
        $order = OutboundOrder::query()->latest()->first();
        $this->assertEquals($data[0]['ref_no'], $order->ref_no);
        $this->assertEquals($shippingChannel->channel_key, $order->shipping_channel_key);
        $this->assertEquals($warehouse->id, $order->warehouse_id);
        $this->assertEquals('outbound_order', $order->order_type);
        // whj-notice: 正常更新了 item_count 后再打开
//        $this->assertEquals($data['commodities'][0]['count'], $order->item_count);
        $this->assertEquals($data[0]['package_type'], $order->package_type);
        // 检查shipTo
        $this->assertEquals($data[0]['street1'], $order->shipTo->street1);
        $this->assertEquals($data[0]['street2'], $order->shipTo->street2);
        $this->assertEquals($data[0]['street3'], $order->shipTo->street3);
        $this->assertEquals($data[0]['country'], $order->shipTo->country);
        $this->assertEquals($data[0]['postal_code'], $order->shipTo->postal_code);
        $this->assertEquals($data[0]['state'], $order->shipTo->state);
        $this->assertEquals($data[0]['city'], $order->shipTo->city);
        $this->assertEquals($data[0]['phone'], $order->shipTo->phone);
        $this->assertEquals($data[0]['contact_name'], $order->shipTo->contact_name);
        // 检查orderItem
        $orderItem = $order->items()->first();
        $this->assertEquals($commodity->id, $orderItem->commodity_id);
        $this->assertEquals($data[0]['commodities'][0]['count'], $orderItem->count);
        $this->assertFalse($order->trashed());
    }

    /**
     * 测试导入一件代发失败场景 - 渠道 2 不存在
     * @group v2excel
     */
    public function testFailShippingChannelNotExist()
    {
        // 创建异步任务
        $createBackendTask = $this->reader->pushProcess(
            OutboundOrdersExcelReader::class,
            '',
            ['2']
        );

        // 获取一个仓库代码
        $warehouse = Warehouse::query()->first();

        // 创建一个产品
        $commodity = factory(Commodity::class)->create(
            ['user_id' => $this->userId]
        );

        // 准备数据
        $data = [
            'ref_no'              => $this->faker->randomNumber(8),
            'warehouse_id'        => $warehouse->id,
            'SKU'                 => $commodity->SKU,
            'count'               => 1,
            'shop_name'           => null,
            'postal_code'         => $this->faker->randomNumber(5),
            'street1'             => '4101 W 42 PL',
            'street2'             => null,
            'street3'             => null,
            'contact_name'        => 'PAC',
            'country'             => 'US',
            'state'               => 'IL',
            'city'                => 'Chicago',
            'phone'               => $this->faker->phoneNumber,
            'shipping_channel_key' => 'ZIPTO_HD_LTL1',
            'package_type'        => 'plastic',
            'is_sigcon'           => false,
            'identifier'          => 2,
            'commodities'         => [
                [
                    'SKU'   => $commodity->SKU,
                    'count' => 1,
                    'commodity_id' => $commodity->id,
                ]
            ]
        ];

        // 断言异常
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("该仓库下渠道 ZIPTO_HD_LTL1 不支持");

        // 异步导入插入数据库方法
        $this->reader->setRow($data, $this->userId, $createBackendTask['id']);
    }

    /**
     * 测试导入一件代发失败场景 - "产品与包材的尺寸重量超过渠道限制"
     * @group v2excel
     */
    public function testFailShippingChannelSize()
    {
        // 创建异步任务
        $createBackendTask = $this->reader->pushProcess(
            OutboundOrdersExcelReader::class,
            '',
            ['2']
        );

        // 获取一个仓库代码
        $warehouse = Warehouse::query()->first();

        // 创建一个产品
        $commodity = factory(Commodity::class)->create(
            [
                'user_id' => $this->userId,
                'weight' => 10000,
                'length' => 10000,
                'width' => 10000,
                'height' => 10000
            ]
        );
        // 创建一个渠道
        $shippingChannel = factory(WarehouseShippingChannel::class)->create(
            ['warehouse_id' => $warehouse->id, 'channel_key' => 'ZIPTO_EXP']
        );

        // 准备数据
        $data = [
            'ref_no'              => $this->faker->randomNumber(8),
            'warehouse_id'        => $warehouse->id,
            'SKU'                 => $commodity->SKU,
            'count'               => 1,
            'shop_name'           => null,
            'postal_code'         => $this->faker->randomNumber(5),
            'street1'             => '4101 W 42 PL',
            'street2'             => null,
            'street3'             => null,
            'contact_name'        => 'PAC',
            'country'             => 'US',
            'state'               => 'IL',
            'city'                => 'Chicago',
            'phone'               => $this->faker->phoneNumber,
            'shipping_channel_key' => $shippingChannel->channel_key,
            'package_type'        => 'plastic',
            'is_sigcon'           => false,
            'identifier'          => 2,
            'commodities'         => [
                [
                    'SKU'   => $commodity->SKU,
                    'count' => 1,
                    'commodity_id' => $commodity->id,
                ]
            ]
        ];

        // 创建包材
        factory(PackingMaterial::class)->create(
            [
                'barcode' => 'MAILER_SM'
            ]
        );

        // 断言异常
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("产品与包材的尺寸重量超过渠道限制");
        // 异步导入插入数据库方法

        $this->reader->setRow($data, $this->userId, $createBackendTask['id']);
    }
}
// @codingStandardsIgnoreEnd
