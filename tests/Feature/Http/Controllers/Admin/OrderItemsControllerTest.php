<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Commodity;
use App\OrderAddress;
use App\OrderItem;
use App\ReturnOrder;
use App\Warehouse;
use App\WarehousesStorage;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Mockery\MockInterface;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/OrderItemsController.php
 */
class OrderItemsControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;
    use WithFaker;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    /**
     * @return void
     */
    public function testPutAway()
    {
        $warehouseId = 1;
        $warehouseStorage = factory(WarehousesStorage::class)->create([
            'warehouse_id' => $warehouseId,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => null,
        ]);
        $this->mock('dispatch_service', function (MockInterface $mock) use ($warehouseStorage) {
            $mock->shouldReceive('getCommodityStorage')->withAnyArgs()->andReturn([
                ['container_id' => $warehouseStorage->container_id]
            ]);
            $mock->shouldReceive('commodityStorageHold')->withAnyArgs();
        });
        $commodity = factory(Commodity::class)->create();
        $returnOrder = factory(ReturnOrder::class)->create([
            'orderId' => '123456789',
            'created_at' => Carbon::now()->subDays(),
            'warehouse_id' => $warehouseId,
        ]);
        $returnOrder->state = ReturnOrder::STATE_CONFIRMED;
        $returnOrder->save();
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $returnOrder->id,
            'orderable_type' => ReturnOrder::class,
        ]);
        $item = factory(OrderItem::class)->create([
            'orderable_id' => $returnOrder->id,
            'orderable_type' => ReturnOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);
        $returnOrder->items()->save($item);
        $bodyList = array(
            0 =>
                array(
                    'mount_count' => 1,
                    'actual_weight' => 52,
                    'actual_length' => 1.1,
                    'actual_width' => 2.2,
                    'actual_height' => 3.3,
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/order-items/479836954163286016/put-away
             * method = PATCH
             * body = [{"mount_count":1,"actual_weight":52000,"actual_length":174,"actual_width":66,"actual_height":65}]
             */
            $response = $this->adminSignIn()->json('PATCH', 'admin/order-items/' . $item->id . '/put-away', $body);
            $response->assertStatus(200);
            $extendInfo = $returnOrder->fresh()->extend_info;
            $this->assertEquals(4.0, $extendInfo['actualLength']);
            $this->assertEquals(3.0, $extendInfo['actualWidth']);
            $this->assertEquals(2.0, $extendInfo['actualHeight']);
        }
    }
}
