<?php

namespace Tests\Commands\Manuals;

use App\Commodity;
use App\InventoryLog;
use App\Models\WarehouseStorageCommodityBacklog;
use App\Models\WarehouseStorageTask;
use App\OutboundOrder;
use App\Services\Business\Inventory\WarehouseManager;
use App\Services\Global\SysLock\SimpleRoughLock;
use App\User;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use App\WarehouseStorageHistory;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

class MoveUserCommodityToStackCommandTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $user = User::query()->first();
        $this->user = $user;
    }

    public function tearDown(): void
    {
        // 防止测试用例留下的锁影响后续命令测试
        SimpleRoughLock::delete(SimpleRoughLock::TYPE_SMALL_ORDER_CHANGE_STATE);
        parent::tearDown();
    }

    /**
     * 测试当用户有商品在转移中，应当能检测出来，退出状态码为1
     */
    public function testCheckWithTransfer()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $warehouseId = 1;
        factory(WarehouseStorageTask::class)->create([
            'status' => WarehouseStorageTask::STATUS_DRAFT,
            'source_type' => WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER,
            'source_id' => $commodity->id,
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'count' => 100,
            'user_id' => 80000,
        ]);
        $command = 'move:user-commodity-to-stack --user_id=' . $this->user->id . ' --warehouse_id=' . $warehouseId . ' --from_stack_container_id=1 --to_stack_container_id=100 --move=true';
        $this->artisan($command)->assertFailed()->assertExitCode(1);
    }


    /**
     * @return void
     */
    public function testHandle()
    {
        $commodities = factory(Commodity::class, 10)->create([
            'user_id' => $this->user->id,
        ]);
        $oldDatas = [];
        $warehouseId = 1;
        foreach ($commodities as $key => $commodity) {
            // 测试5个流通区、5个密集区，都应当转移到专属密集区储位
            if ($key < 5) {
                $container = $this->prepareData($commodity, Warehouse::AREA_RACK);
            } else {
                $container = $this->prepareData($commodity, Warehouse::AREA_STACK);
            }
            $oldDatas[$commodity->id] = [
                'container' => $container,
                'mounted_count' => $container->getTotalMountedCountAttribute(),
            ];
        }
        $command = 'move:user-commodity-to-stack --user_id=' . $this->user->id . ' --warehouse_id=' . $warehouseId . ' --from_stack_container_id=51 --to_stack_container_id=100 --move=true';
        $this->artisan($command)->assertSuccessful();
        // 遍历 olddata ，检测是否都转移到了密集区
        foreach ($oldDatas as $commodityId => $oldData) {
            // 断言原储位已经释放了
            $oldContainer = $oldData['container'];
            $oldContainer->refresh();
            $this->assertEquals($oldContainer->maxcount, 0);
            $this->assertEquals($oldContainer->commodity_id, null);
            $this->assertEquals($oldContainer->take_batch_id, null);
            $this->assertEquals($oldContainer->take_batch_time, null);
            $this->assertEquals($oldContainer->getTotalMountedCountAttribute(), 0);

            // 断言密集区储位的库存等于原流通区的库存，即库存转移到了密集区了
            $stackContainer = WarehouseStorage::query()->where([
                'storage_area' => Warehouse::AREA_STACK,
                'warehouse_id' => $warehouseId,
                'commodity_id' => $commodityId,
            ])
                ->whereRaw("CAST(container_id AS BIGINT) >= 51")
                ->whereRaw("CAST(container_id AS BIGINT) <= 100")
                ->first();

            $this->assertEquals($oldData['mounted_count'], $stackContainer->getTotalMountedCountAttribute());

            // 断言发货区域改为了密集区
            $outboundArea = Commodity::getOutboundAreaStatic($commodityId, $warehouseId);
            $this->assertEquals($outboundArea, Warehouse::AREA_STACK);

            $log = WarehouseStorageCommodityBacklog::where([
                'commodity_id' => $commodityId,
            ])->first();
            $this->assertEquals($log->warehouses_storages_id, $stackContainer->id);
        }
        $this->assertFileExists('move-user-commodity-to-stack-list.csv');
        $logContent = file_get_contents('move-user-commodity-to-stack-list.csv');

        $stackContainer = WarehouseStorage::query()->where([
            'storage_area' => Warehouse::AREA_STACK,
            'warehouse_id' => $warehouseId,
        ])
            ->whereIn('commodity_id', array_keys($oldDatas))
            ->whereRaw("CAST(container_id AS BIGINT) >= 51")
            ->whereRaw("CAST(container_id AS BIGINT) <= 100")
            ->orderByRaw("CAST(container_id AS BIGINT) DESC")
            ->first();
        $this->assertStringContainsString($stackContainer->container_id, $logContent);
    }


    /**
     * @param $commodity
     * @param $order
     */
    public function prepareData($commodity, $storageArea = Warehouse::AREA_RACK)
    {
        $container = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => $storageArea,
            'container_id' => $commodity->id,
        ]);
        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container->id,
        ]);
        factory(WarehouseStorageHistory::class)->create([
            'user_id' => $commodity->user_id,
            'type' => WarehouseStorage::TYPE_BOX,
            'source' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'container_id' => $container->id,
        ]);
        $batch = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 100,
            'mounted_count' => $this->faker->numberBetween(1, 100),
            'user_id' => $commodity->user_id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => $container->storage_area,
            'box_id' => $box->id,
        ]);
        $container->take_batch_id = $batch->id;
        $container->take_batch_time = $batch->put_on_at;
        $container->save();
        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        factory(WarehouseStorageCommodityBacklog::class)->create([
            'source_id' => 1,
            'source' => WarehouseStorageCommodityBacklog::SOURCE_ORDER,
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'count' => 200,
            'container_id' => $container->container_id,
            'batch_id' => $batch->id,
            'warehouses_storages_id' => $container->id,
            'is_location_last_storage' => false,
            'put_on_at' => now(),
            'serial_number' => 1,
        ]);
        return $container;
    }

    /**
     * @return void
     * @throws \Exception
     * 测试在有锁定的情况下，应当无法：确认订单、出库扣费、作废(删除)、撤回草稿
     * @group testLock
     */
    public function testLock()
    {
        SimpleRoughLock::forceLock(
            SimpleRoughLock::TYPE_SMALL_ORDER_CHANGE_STATE,
            1000
        );
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP', // 该渠道是走的 osm
            'warehouse_id' => 1,
            'label_image_url' => ''
        ]);
        // 确认订单， 应当抛出异常
        $this->expectExceptionMessage("系统正在对该功能进行锁定中，请稍后再试");
        $order->runEvent('confirming');

        // 撤回草稿，应当抛出异常
        $this->expectExceptionMessage("系统正在对该功能进行锁定中，请稍后再试");
        $order->runEvent('cancel');

        // 删除订单
        $this->expectExceptionMessage("系统正在对该功能进行锁定中，请稍后再试");
        $order->delete();

        //在有锁的情况下，进入出库函数，应当抛出异常
        $this->expectExceptionMessage("系统正在对该功能进行锁定中，请稍后再试");
        $warehouseManager = new WarehouseManager();
        $warehouseManager->outbound(1, 1, 1, 'hello', 2, 'world');
    }
}
