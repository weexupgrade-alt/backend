<?php

namespace Http\Controllers\Admin\OrderItemContoller;

use App\Commodity;
use App\OrderAddress;
use App\OrderItem;
use App\ReturnOrder;
use App\Warehouse;
use App\WarehousesStorage;
use Database\Seeders\TestingSeeder;
use Http\Controllers\Admin\WarehouseEntriesControllerTest\DoPutAwayStorageTest;
use Illuminate\Foundation\Testing\DatabaseTransactions;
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
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
        $this->artisan('migrate');

        // 整理头层数据
    }

    /**
     * @test
     * @group test-return-order-put-away-shelves-test
     * @return void
     */
    public function testPutAwayShelvesTest()
    {
        $testClass = new DoPutAwayStorageTest();
        $stockTakeId = $testClass->arrangeStockTakeData();

        $returnOrder = factory(ReturnOrder::class)->create([
            'warehouse_id' => 1,
            'shipping_channel_key' => 'UPS_GRD',
        ]);
        $orderItem = factory(OrderItem::class)->create([
            'orderable_id' => $returnOrder->id,
            'orderable_type' => ReturnOrder::class
        ]);
        $orderAddress = factory(OrderAddress::class)->create([
            'orderable_type' => ReturnOrder::class,
            'orderable_id' => $returnOrder->id,
            'postal_code' => '60632',
            'country' => 'US',
            'state' => 'IL',
            'street1' => 'zxczxc',
        ]);
        $commodity1 = factory(Commodity::class)->create();
        // 查找一个流通区储位
        $storage = WarehousesStorage::query()
            ->where('storage_area', Warehouse::AREA_RACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();

        $url = route('admin.order-items.put-away-shelves', [
            'id' => $orderItem->id,
        ]);

        $requestData = [
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => $storage->storage_area,
                    'container_id' => $storage->container_id,
                    'count' => 10,
                    'maxcount' => '20',
                ]
            ],
        ];
        $response = $this->adminSignIn()->patch($url, $requestData);
    }
}