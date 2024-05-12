<?php

namespace Http\Controllers\Admin\OrderItemContoller;

use App\Commodity;
use App\Models\WarehouseStoragePutawayHoldLog;
use App\OrderAddress;
use App\OrderItem;
use App\ReturnOrder;
use App\Warehouse;
use App\WarehouseEntriesStocktake;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Http\Controllers\Admin\WarehouseEntriesControllerTest\DoPutAwayStorageTest;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Testing\Assert;
use Tests\TestCase;
use Tests\Traits\SignIn;

class PutAwayShelvesTest extends TestCase
{
    // 重置数据
    use DatabaseTransactions;

    // 方便登陆
    use SignIn;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('pay')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs([
                'balance' => 10,
                'credit' => 10,
                'wallets' => [],
            ]);
            $mock->shouldReceive('getUsers')->withAnyArgs()->andReturn([
                'balance' => 10,
                'credit' => 10,
                'wallets' => [],
            ]);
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
                    'key' => 'CHARGE_NAME_OVER_LONG',
                    'chinese_name' => 'CHARGE_NAME_OVER_LONG',
                    'name' => 'CHARGE_NAME_OVER_LONG',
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
                ]
            ]);
        });
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
        $this->artisan('migrate');
    }

    /**
     * @test
     * @group test-return-order-put-away-shelves-test
     * @return void
     */
    public function testPutAwayShelvesTest()
    {
        $commodity1 = factory(Commodity::class)->create();
        /** @var ReturnOrder $returnOrder */
        $returnOrder = factory(ReturnOrder::class)->create([
            'warehouse_id' => 1,
            'orderId' => '123456789',
            'shipping_channel_key' => 'UPS_GRD',
            'created_at' => Carbon::now()->subDays(),
        ]);
        $orderItem = factory(OrderItem::class)->create([
            'orderable_id' => $returnOrder->id,
            'orderable_type' => ReturnOrder::class,
            'commodity_id' => $commodity1->id,
            'count' => 10,
        ]);
        $orderAddress = factory(OrderAddress::class)->create([
            'orderable_type' => ReturnOrder::class,
            'orderable_id' => $returnOrder->id,
        ]);
        $returnOrder->items()->save($orderItem);
        // 确认订单
        $returnOrder->state = ReturnOrder::STATE_CONFIRMED;
        $returnOrder->save();
//        $returnOrder->runEvent('confirm');

        // 走清点流程
        $requestData = [
            'source_id' => $orderItem->id,
            'source_type' => WarehouseEntriesStocktake::SOURCE_TYPE_RETURN_ORDER,
            'container_standard' => '规格数据',
            'has_live_unloading_charge' => false,
            'commodities' => [
                [
                    'id' => $commodity1->id,
                    'count' => 10,
                    'unqualified_count' => 2,
                ]
            ],
        ];
        $url = route('admin.warehouse-storage.stock-take');
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        // 判断没有长宽高属性
        $this->assertEquals('清点时，长宽高、重量属性必须填写', $content['message']);
        // 填写正常的长宽高属性
        $requestData['commodities'] = [
            [
                'id' => $commodity1->id,
                'count' => 10,
                'unqualified_count' => 2,
                    'length' => 1,
                    'width' => 2,
                    'height' => 3,
                    'weight' => 10,
            ]
        ];
        $url = route('admin.warehouse-storage.stock-take');
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();

        $returnOrder->refresh();
        $extendInfo = $returnOrder->extend_info;
        $this->assertEquals(3, $extendInfo['actualLength']);
        $this->assertEquals(2, $extendInfo['actualWidth']);
        $this->assertEquals(1, $extendInfo['actualHeight']);
        $this->assertEquals(10, $extendInfo['actualWeight']);

        $stockTakeId = WarehouseEntriesStocktake::query()->orderBy('id', 'desc')->first()->id;
        // 查找一个流通区储位
        $storage = WarehousesStorage::query()
            ->where('storage_area', Warehouse::AREA_RACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();

        $url = route('admin.order-items.put-away-shelves', [
            'id' => $orderItem->id,
        ]);
        // 记录退件上架前的库存数量
        $beforeMountedCount = WarehousesStorageCommodity::query()
            ->where('commodity_id', $commodity1->id)
            ->sum('mounted_count');

        $requestData = [
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => $storage->storage_area,
                    'container_id' => $storage->container_id,
                    'count' => 10,
                    'maxcount' => 10,
                ]
            ],
        ];
        $response = $this->adminSignIn()->patch($url, $requestData);
        $response->assertOk();
        // 记录上架后库存数量
        $afterMountedCount = WarehousesStorageCommodity::query()
            ->where('commodity_id', $commodity1->id)
            ->sum('mounted_count');
        $this->assertEquals($afterMountedCount, $beforeMountedCount + 10);

        // 验证是否占用到储位了，
        $storage = WarehousesStorage::query()->where('id', $storage->id)->first();
        $this->assertEquals($commodity1->id, $storage->commodity_id);

        // 验证记录了上架时间
        $this->assertNotNull($returnOrder->refresh()->put_on_at);

        // 测试费用
        $chargeDetails = $returnOrder->chargeDetails()->getResults()->toArray();
        Assert::assertNotEmpty($chargeDetails);
        $chargeDetails = array_reverse($chargeDetails);
        Assert::assertArraySubset([['name' => "CHARGE_NAME_SHIPPING"]], $chargeDetails);
    }
    /**
     * 测试退件上架异常释放排他锁
     * @group test-return-order-put-away-shelves-test
     * @return void
     */
    public function testPutAwayShelvesException()
    {
        $commodity1 = factory(Commodity::class)->create();
        $returnOrder = factory(ReturnOrder::class)->create([
            'warehouse_id' => 1,
            'orderId' => '123456789',
            'shipping_channel_key' => 'UPS_GRD',
            'created_at' => Carbon::now()->subDays(),
        ]);
        $orderItem = factory(OrderItem::class)->create([
            'orderable_id' => $returnOrder->id,
            'orderable_type' => ReturnOrder::class,
            'commodity_id' => $commodity1->id,
            'count' => 10,
        ]);
        $stockTake = factory(WarehouseEntriesStocktake::class)->create();
        // 已被占用的储位
        $storage = factory(WarehousesStorage::class)->create([
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => 123,
        ]);

        $url = route('admin.order-items.put-away-shelves', [
            'id' => $orderItem->id,
        ]);

        $requestData = [
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => $storage->storage_area,
                    'container_id' => $storage->container_id,
                    'count' => 10,
                    'maxcount' => 10,
                ]
            ],
        ];
        // 上架异常
        $this->adminSignIn()->patch($url, $requestData)->assertStatus(422);
        // 没有未释放的排他锁
        $this->assertEquals(0, WarehouseStoragePutawayHoldLog::whereNull('released_at')->count());
    }
}
