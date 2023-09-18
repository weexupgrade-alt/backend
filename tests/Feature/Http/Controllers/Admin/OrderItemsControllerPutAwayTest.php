<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Commodity;
use App\OrderAddress;
use App\OrderItem;
use App\ReturnOrder;
use App\WarehouseInventoryLog;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Testing\Assert;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/OrderItemsController.php
 */
class OrderItemsControllerPutAwayTest extends FeatureTestCase
{
    use DatabaseTransactions;
    use WithFaker;

    private int $userId = 80000;
    private int $warehouseId = 1;

    private string $uri = 'admin/order-items/%s/put-away';


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $this->mockMessageServer();
    }

    /**
     * putAway 提交的JSON格式
     * @param int $mountCount
     * @param float $actualWeight
     * @param float $actualLength
     * @param float $actualWidth
     * @param float $actualHeight
     * @return array
     */
    private function formatGetPutAwayBody(int $mountCount, float $actualWeight, float $actualLength, float $actualWidth, float $actualHeight)
    {
        return [
            'mount_count' => $mountCount,
            'actual_weight' => $actualWeight,
            'actual_length' => $actualLength,
            'actual_width' => $actualWidth,
            'actual_height' => $actualHeight,
        ];
    }

    /**
     * 构造数据
     * @return array
     */
    private function factoryPutAway()
    {
        $userId = $this->userId;
        $warehouseId = $this->warehouseId;
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);
        $warehouseStorage = factory(WarehousesStorage::class, 10)->create([
            'warehouse_id' => $warehouseId,
            'commodity_id' => null,
        ]);
        $this->mockDispatch($warehouseStorage->toArray(), []);

        $returnOrder = factory(ReturnOrder::class)->create([
            'orderId' => '123456789',
            'created_at' => Carbon::now()->subDays(),
            'warehouse_id' => $warehouseId,
            'shipping_channel_key' => 'UPS_GRD',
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
        return [$item, $returnOrder, $commodity];
    }

    /**
     * 验证退件计费
     * @group warehouses_storage_3.0
     * @return void
     */
    public function testPutAwayCharge()
    {
        list($item, $returnOrder,) = $this->factoryPutAway();
        $body = $this->formatGetPutAwayBody(1, 52, 1.1, 2.2, 3.3);
        $response = $this->adminSignIn()->json('PATCH', sprintf($this->uri, $item->id), $body);
        $response->assertStatus(200);

        $chargeDetails = $returnOrder->chargeDetails()->getResults()->toArray();
        Assert::assertNotEmpty($chargeDetails);
        $chargeDetails = array_reverse($chargeDetails);
        Assert::assertArraySubset([['name' => "运费"]], $chargeDetails);
    }

    /**
     * 验证退件库存增加/出入库日志/正常占用储位验证
     * @group warehouses_storage_3.0
     * @return void
     */
    public function testPutAwayInventory()
    {
        list($item, , $commodity) = $this->factoryPutAway();
        $mountedCount = 1;
        $body = $this->formatGetPutAwayBody($mountedCount, 52, 1.1, 2.2, 3.3);
        $response = $this->adminSignIn()->json('PATCH', sprintf($this->uri, $item->id), $body);
        $response->assertStatus(200);

        //验证库存是否正常增加
        $newMountedCount = WarehousesStorageCommodity::where(['commodity_id' => $commodity->id])->sum('mounted_count');
        Assert::assertEquals($newMountedCount, $mountedCount);

        //验证出入库日志上架总数
        $log = WarehouseInventoryLog::where([
            'commodity_id' => $commodity->id,
            'user_id' => $this->userId,
            'warehouse_id' => $this->warehouseId
        ])->orderByDesc("id")->get();
        Assert::assertEquals(1, $log->count());
        Assert::assertEquals($mountedCount, $log[0]["total_quantity"]);

        //验证有占用到储位
        $containers = WarehousesStorage::where([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $this->warehouseId
        ])->whereNotNull('container_id')->get();
        Assert::assertEquals($containers->count(), 1);
    }
}
