<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Commodity;
use App\InventoryLog;
use App\Models\WarehouseStorageCommodityBacklog;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\Warehouse;
use App\WarehouseInventoryLog;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use App\WarehouseStorageHistory;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\Assert;
use Tests\FeatureTestCase;

// @codingStandardsIgnoreStart
/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/ScanOrderController.php
 */
class ScanOrderControllerChargeTest extends FeatureTestCase
{
    use DatabaseTransactions;

    private int $userId = 80000;
    private int $warehouseId = 1;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $this->mockMessageServer();
    }

    /**
     * @param array $chargeDetails
     * @param string $chargeName
     * @return bool
     */
    private function checkChargeExist(array $chargeDetails, string $chargeName)
    {
        foreach ($chargeDetails as $chargeVal) {
            if (isset($chargeVal['name']) && $chargeVal['name'] == $chargeName) {
                return true;
            }
        }
        return false;
    }

    /**
     * 构造数据
     * @param int $mountedCount 库存数
     * @param int $deduce 出库数
     * @param int $commodityId 小包产品ID
     * @return array
     */
    private function factoryCharge(int $deduce, int $mountedCount = 0, int $commodityId = 0)
    {
        $userId = $this->userId;
        $warehouseId = $this->warehouseId;
        if ($commodityId <= 0) {
            $commodity = factory(Commodity::class)->create([
                'user_id' => $userId,
                'weight' => '200',
                'width' => '10',
                'height' => '20',
                'length' => '30',
            ]);
            $this->commodityWarehouseCreateOrUpdate([
                'commodity_id' => $commodity->id,
                'warehouse_id' => $warehouseId,
                'storage_area' => Warehouse::AREA_RACK,
            ]);
            $commodityId = $commodity->id;
        }
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => $warehouseId,
            'stock_sufficiency' => true,
            'label_image_url' => null,
        ]);
        $item = factory(OrderItem::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodityId,
            'count' => $deduce,
        ]);
        $order->items()->save($item);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $order->state = OutboundOrder::STATE_UNCHARGED;
        $order->save();

        if ($mountedCount > 0) {
            $container = factory(WarehouseStorage::class)->create([
                'commodity_id' => $commodityId,
                'warehouse_id' => $warehouseId,
                'storage_area' => Warehouse::AREA_RACK,
                'type' => null,
            ]);
            // 构建箱子数据
            $box = factory(WarehouseStorageBox::class)->create([
                'container_id' => $container->id,
            ]);
            factory(WarehouseStorageHistory::class)->create([
                'user_id' => $userId,
                'type' => WarehouseStorage::TYPE_BOX,
                'source' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
                'container_id' => $container->id,
            ]);
            $batch = factory(WarehouseStorageBoxCommodity::class)->create([
                'count' => 1,
                'container_id' => $container->container_id,
                'commodity_id' => $commodityId,
                'warehouse_id' => $warehouseId,
                'mounted_count' => $mountedCount,
                'storage_area' => Warehouse::AREA_RACK,
                'box_id' => $box->id,
            ]);
            $container->take_batch_id = $batch->id;
            $container->take_batch_time = $batch->put_on_at;
            $container->save();
            $commodity->addWarehouseMountedCount($mountedCount, $warehouseId);
        }
        return [$commodityId, $order];
    }

    /**
     * @group warehouses_storage_3.0
     * @return void
     */
    public function testCharge()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        // 发货地址
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $order->state = OutboundOrder::STATE_UNCHARGED;
        $order->save();
        $body = [];
        $response = $this->adminSignIn()->json('PATCH', 'admin/scan-order/' . $order->id . '/charge', $body);
        $response->assertStatus(200);

        // $chargeDetails = $order->chargeDetails()->getResults()->toArray();
        // Assert::assertNotEmpty($chargeDetails);
        // Assert::assertEquals(true, $this->checkChargeExist($chargeDetails, '处理费'));
    }

    /**
     *
     * @group warehouses_storage_3.0_123
     * @return void
     */
    public function testInventory()
    {
        $mountedCount = 10;
        $deduce = 1;
        list($commodityId, $order) = $this->factoryCharge($deduce, $mountedCount);
        $order->tryLockItems();

        $body = [];
        $response = $this->adminSignIn()->json('PATCH', 'admin/scan-order/' . $order->id . '/charge', $body);
        $response->assertStatus(200);

        //验证库存是否正常扣减-1
        $newMountedCount = WarehouseStorageBoxCommodity::where(['commodity_id' => $commodityId])->sum('mounted_count');
        $mountedCount -= $deduce;
        Assert::assertEquals($newMountedCount, $mountedCount);

        //验证出入库日志总数
        $log = WarehouseInventoryLog::where([
            'commodity_id' => $commodityId,
            'warehouse_id' => $this->warehouseId
        ])->orderByDesc("id")->get();
        Assert::assertEquals(1, $log->count());
        Assert::assertEquals($mountedCount, $log[0]["total_quantity"]);

        //验证还是有占用到储位
        $containers = WarehouseStorage::where([
            'commodity_id' => $commodityId,
            'warehouse_id' => $this->warehouseId
        ])->whereNotNull('container_id')->get();
        Assert::assertEquals($containers->count(), 1);

        // 查看下储位箱子释放情况
        $container = WarehouseStorage::query()
            ->where([
                'commodity_id' => $commodityId,
                'warehouse_id' => $this->warehouseId
            ])->whereNotNull('container_id')
            ->first();

        // 箱子物品有10个，此处只出库1个，所以箱子应该未释放
        $this->assertCount(1, $container->storageBoxes);

        //验证出库单完成
        $order = OutboundOrder::find($order->id);
        Assert::assertEquals(OutboundOrder::STATE_FINISHED, $order->state);

        //所有库存全部出完
        $deduce = 9;
        list(, $order) = $this->factoryCharge($deduce, 0, $commodityId);
        // 查看下储位箱子释放情况
        $container = WarehouseStorage::query()
            ->where([
                'commodity_id' => $commodityId,
                'warehouse_id' => $this->warehouseId
            ])->whereNotNull('container_id')
            ->orderBy('id', 'desc')
            ->first();
        $body = [];
        $response = $this->adminSignIn()->json('PATCH', 'admin/scan-order/' . $order->id . '/charge', $body);
        $response->assertStatus(422); //此时没有模拟下架方案，应当无法出库
        $order->tryLockItems();

        // 删除锁
        Cache::lock($order->orderId . "_charging")->forceRelease();

        $response = $this->adminSignIn()->json('PATCH', 'admin/scan-order/' . $order->id . '/charge', $body);
        $response->assertStatus(200);

        //验证储位是否有释放
        $containerCount = WarehouseStorage::where([
            'commodity_id' => $commodityId,
            'warehouse_id' => $this->warehouseId
        ])->whereNull('container_id')->count();
        Assert::assertEquals($containerCount, 0);

        // 箱子被释放了
        $this->assertCount(0, $container->storageBoxes);
    }
}
// @codingStandardsIgnoreEnd
