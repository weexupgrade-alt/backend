<?php

namespace Tests\Feature\Service\Async;

use App\BackendTask;
use App\Commodity;
use App\Models\WarehouseShippingChannel;
use App\OutboundOrder;
use App\PackingMaterial;
use App\Services\AsyncTask\ExcelReader\Manager\Client\Outbound\OutboundOrdersExcelReader;
use App\Services\AsyncTask\ExcelReader\Service\Client\Outbound\OutboundOrderReader;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;
use App\Exceptions\LogicException;
use App\PackingMaterial;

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
            'ref_no'              => $this->faker->randomNumber(8),
            'warehouse_id'        => $warehouse->code,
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
            'is_sigcon'           => '否',
            'identifier'          => 2,
            'is_package'          => true,
            'commodities'         => [
                [
                    'SKU'   => $commodity->SKU,
                    'count' => 1
                ]
            ]
        ];

        // 异步导入插入数据库方法
        $result = $this->reader->setRow($data, $this->userId, $createBackendTask['id']);

        // 断言成功
        $this->assertTrue($result);

        // 查询数据库任务是否成功
        $backendTask = BackendTask::query()->find($createBackendTask['id']);
        $this->assertEquals(BackendTask::STATUS_ENDED, $backendTask->status);
        // 查询数据库订单是否成功
        $order = OutboundOrder::query()->latest()->first();
        $this->assertEquals($data['ref_no'], $order->ref_no);
        $this->assertEquals($shippingChannel->channel_key, $order->shipping_channel_key);
        $this->assertEquals($warehouse->id, $order->warehouse_id);
        $this->assertEquals('outbound_order', $order->order_type);
        $this->assertEquals($data['commodities'][0]['count'], $order->item_count);
        $this->assertEquals($data['package_type'], $order->package_type);
        // 检查shipTo
        $this->assertEquals($data['street1'], $order->shipTo->street1);
        $this->assertEquals($data['street2'], $order->shipTo->street2);
        $this->assertEquals($data['street3'], $order->shipTo->street3);
        $this->assertEquals($data['country'], $order->shipTo->country);
        $this->assertEquals($data['postal_code'], $order->shipTo->postal_code);
        $this->assertEquals($data['state'], $order->shipTo->state);
        $this->assertEquals($data['city'], $order->shipTo->city);
        $this->assertEquals($data['phone'], $order->shipTo->phone);
        $this->assertEquals($data['contact_name'], $order->shipTo->contact_name);
        // 检查orderItem
        $orderItem = $order->items()->first();
        $this->assertEquals($commodity->id, $orderItem->commodity_id);
        $this->assertEquals($data['commodities'][0]['count'], $orderItem->count);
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
            'warehouse_id'        => $warehouse->code,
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
            'shipping_channel_key' => 'ZIPTO_EXP',
            'package_type'        => 'plastic',
            'is_sigcon'           => '否',
            'identifier'          => 2,
            'is_package'          => true,
            'commodities'         => [
                [
                    'SKU'   => $commodity->SKU,
                    'count' => 1
                ]
            ]
        ];

        // 断言异常
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("渠道 2 不存在");

        // 异步导入插入数据库方法
        $this->reader->setRow($data, $this->userId, $createBackendTask['id']);
    }


    /**
     * 测试导入一件代发失败场景 - "仓库代码为「" . $row['warehouse_id'] . "」的仓库不存在, 请检查后重新上传"
     * @group v2excel
     */
    public function testFailWarehouseNotExist()
    {
        // 创建异步任务
        $createBackendTask = $this->reader->pushProcess(
            OutboundOrdersExcelReader::class,
            '',
            ['2']
        );

        // 创建一个产品
        $commodity = factory(Commodity::class)->create(
            ['user_id' => $this->userId]
        );

        // 准备数据
        $data = [
            'ref_no'              => $this->faker->randomNumber(8),
            'warehouse_id'        => '123456',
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
            'shipping_channel_key' => 'ZIPTO_EXP',
            'package_type'        => 'plastic',
            'is_sigcon'           => '否',
            'identifier'          => 2,
            'is_package'          => true,
            'commodities'         => [
                [
                    'SKU'   => $commodity->SKU,
                    'count' => 1
                ]
            ]
        ];

        // 断言异常
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("仓库代码为「" . $data['warehouse_id'] . "」的仓库不存在, 请检查后重新上传");

        // 异步导入插入数据库方法
        $this->reader->setRow($data, $this->userId, $createBackendTask['id']);
    }

    /**
     * 测试导入一件代发失败场景 - "SKU为「" . $row['SKU'] . "」的产品不存在, 请检查后重新上传"
     * @group v2excel
     */
    public function testFailCommodityNotExist()
    {
        // 创建异步任务
        $createBackendTask = $this->reader->pushProcess(
            OutboundOrdersExcelReader::class,
            '',
            ['2']
        );

        // 获取一个仓库代码
        $warehouse = Warehouse::query()->first();

        // 创建一个渠道
        $shippingChannel = factory(WarehouseShippingChannel::class)->create(
            ['warehouse_id' => $warehouse->id, 'channel_key' => 'ZIPTO_EXP']
        );

        // 准备数据
        $data = [
            'ref_no'              => $this->faker->randomNumber(8),
            'warehouse_id'        => $warehouse->code,
            'SKU'                 => '123456',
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
            'is_sigcon'           => '否',
            'identifier'          => 2,
            'is_package'          => true,
            'commodities'         => [
                [
                    'SKU'   => '123456',
                    'count' => 1
                ]
            ]
        ];

        // 断言异常
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("SKU为「" . $data['SKU'] . "」的产品不存在, 请检查后重新上传");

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
        // 创建包材
        factory(PackingMaterial::class)->create(
            [
                'barcode' => 'PAK_MD'
            ]
        );

        // 准备数据
        $data = [
            'ref_no'              => $this->faker->randomNumber(8),
            'warehouse_id'        => $warehouse->code,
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
            'is_sigcon'           => '否',
            'identifier'          => 2,
            'is_package'          => true,
            'commodities'         => [
                [
                    'SKU'   => $commodity->SKU,
                    'count' => 1
                ]
            ]
        ];

        // 创建包材
        factory(PackingMaterial::class)->create(
            [
                'barcode' => 'PAK_MD'
            ]
        );

        // 断言异常
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("产品与包材的尺寸重量超过渠道限制");
        // 异步导入插入数据库方法

        $this->reader->setRow($data, $this->userId, $createBackendTask['id']);
    }
}
