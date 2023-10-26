<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Commodity;
use App\CommodityWarehouse;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Models\WarehouseStorageTask;
use App\Models\WarehouseStorageTransferLogs;
use App\OrderItem;
use App\OutboundOrder;
use App\Services\Lock\SimpleRoughLock;
use App\User;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

class WarehouseStorageTaskControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $user = User::query()->first();
        $this->user = $user;
        $this->mockMessageServer();
    }

    /**
     * @return array
     */
    public function prepare(): array
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        factory(WarehouseCommoditiesArea::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP', // 该渠道是走的 osm
            'warehouse_id' => 1,
            'label_image_url' => ''
        ]);
        $order->changeState(OutboundOrder::STATE_WAITING_FOR_SORT);
        $orderItem = factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 10,
        ]);
        // 假设其在流通区有3个，密集区有 100 个，那么应当从密集区转7个到流通区
        $storageRack = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $order->warehouse->id,
            'storage_area' => Warehouse::AREA_RACK,
            'release_at' => null,
            'maxcount' => 100,
        ]);
        $batchRack = factory(WarehousesStorageCommodity::class)->create([
            'count' => 3,
            'mounted_count' => 3,
            'user_id' => $order->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $storageRack->container_id,
            'warehouse_id' => $order->warehouse->id,
            'storage_area' => Warehouse::AREA_RACK,
            'released_at' => null
        ]);
        $storageRack->take_batch_id = $batchRack->take_batch_id;
        $storageRack->take_batch_time = $batchRack->take_batch_time;
        $storageRack->save();

        factory(CommodityWarehouse::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $order->warehouse->id,
            'sorting_count' => 0,
        ]);
        $containerStack = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $order->warehouse->id,
            'storage_area' => Warehouse::AREA_STACK,
            'release_at' => null,
            'maxcount' => 100,
        ]);
        $batchStack = factory(WarehousesStorageCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $order->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $containerStack->container_id,
            'warehouse_id' => $order->warehouse->id,
            'storage_area' => Warehouse::AREA_STACK,
            'released_at' => null
        ]);
        $containerStack->take_batch_id = $batchStack->id;
        $containerStack->take_batch_time = $batchStack->put_on_at;
        $containerStack->save();
        return array($order, $orderItem, $storageRack, $containerStack);
    }

    public function testCreateOutboundTransferAndFinish()
    {
        list($order, $orderItem, $storageRack, $containerStack) = $this->prepare();

        $response = $this->adminSignIn()->post(
            route("admin.storage-task.create-outbound-transfer", [
                'order_id' => $order->id,
                'item_id' => $orderItem->id,
            ])
        );
        $response->assertOk();
        $taskId = $response->json()['data']['id'];

        // 再次请求，应该要读到之前的计划
        $responseAgain = $this->adminSignIn()->post(
            route("admin.storage-task.create-outbound-transfer", [
                'order_id' => $order->id,
                'item_id' => $orderItem->id,
            ])
        );
        $responseAgain->assertOk();
        $this->assertEquals($taskId, $responseAgain->json()['data']['id']);
        // 继续补货完成的验证
        // 因为需要补满储位，所以流通区将会是100，密集区为3
        $this->finish($taskId, $storageRack, $containerStack, 100, 3);
    }

    public function finish($transferId, $containerRack, $containerStack, $rackCount, $stackCouont)
    {
        $response = $this->adminSignIn()->post(route("admin.storage-task.finish"), [
            'ids' => $transferId,
        ]);

        $response->assertOk();

        // 断言储位的库存
        $this->assertEquals($containerStack->refresh()->total_mounted_count, $stackCouont);
        $this->assertEquals($containerRack->refresh()->total_mounted_count, $rackCount);

        // 断言存在一条对应的补货任务
        $task = WarehouseStorageTask::first();
        $this->assertEquals($task->status, WarehouseStorageTask::STATUS_FINISHED);
        $this->assertEquals($task->commodity_id, $containerRack->commodity_id);
        $this->assertEquals($task->warehouse_id, $containerRack->warehouse_id);

        // 断言存在一条对应的 backlog
        $backlog = WarehousesStorageCommoditiesBacklog::first();
        $this->assertEquals($backlog->commodity_id, $containerRack->commodity_id);
        $this->assertEquals($backlog->warehouse_id, $containerRack->warehouse_id);
    }

    public function testCancel()
    {
        list($order, $orderItem, $storageRack, $containerStack) = $this->prepare();
        $response = $this->adminSignIn()->post(
            route("admin.storage-task.create-outbound-transfer"),
            [
                'order_id' => $order->id,
                'item_id' => $orderItem->id,
            ]
        );
        $response->assertOk();
        $taskId = $response->json()['data']['id'];
        $response = $this->adminSignIn()->post(
            route("admin.storage-task.cancel", [
                'id' => $taskId,
            ])
        );
        $response->assertOk();
        $task = WarehouseStorageTask::first();
        // 这个计划是已取消的状态
        $this->assertEquals($task->status, WarehouseStorageTask::STATUS_CANCELED);
        $backlog = $task->backLogs()->first();
        $this->assertEquals($backlog->status, WarehousesStorageCommoditiesBacklog::STATUS_CANCEL);

        /**
         * @wuhuaji_notice 这里应当想办法验证下，储位的 take_batch_id / take_batch_time 是否被正确重置
         */
    }

    public function testCanTransferList()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $container = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 100,
            'release_at' => null,
        ]);
        $containerStack = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'maxcount' => 100,
            'release_at' => null,
        ]);
        $batch = factory(WarehousesStorageCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $containerStack->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_STACK,
        ]);
        $containerStack->take_batch_id = $batch->id;
        $containerStack->take_batch_time = $batch->put_on_at;
        $containerStack->save();

        $response = $this->adminSignIn()->get(route("admin.storage-task.can-transfer-list", [
            'barCode' => $commodity->SKU,
            'container_id' => $container->contaier_id,
        ]));
        $response->assertOk()->assertSee($container->id);
        // 断言有：transfer_status 字段
        $oneContainer = $response->json('data.data.0');
        $this->assertArrayHasKey('transfer_status', $oneContainer);
    }

    /**
     * 手动补货 创建 + 完成测试
     */
    public function testcCreateTransferAndFinish()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $containerRack = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 100,
            'release_at' => null,
        ]);
        $containerStack = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'maxcount' => 200,
            'release_at' => null,
        ]);

        $batch = factory(WarehousesStorageCommodity::class)->create([
            'count' => 200,
            'mounted_count' => 200,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $containerStack->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_STACK,
        ]);
        $containerStack->take_batch_id = $batch->id;
        $containerStack->take_batch_time = $batch->put_on_at;
        $containerStack->save();

        $response = $this->adminSignIn()->post(route("admin.storage-task.create-transfer"), [
            'ids' => $containerRack->id,
        ]);

        $response->assertOk();
        $backlogs = $response->json()['data'][0]['backlogs'];
        $this->assertEquals($backlogs[0]['count'], 100);
        $taskId = $response->json()['data'][0]['id'];
        $this->finish($taskId, $containerRack, $containerStack, 100, 100);
    }

    /**
     * 零星下架 创建 和 完成测试
     */
    public function testScatteredCreateAndFinish()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $containerRack = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 100,
            'release_at' => null,
        ]);
        $containerStack = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'maxcount' => 200,
            'release_at' => null,
        ]);

        $batchRack = factory(WarehousesStorageCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $containerRack->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'put_on_at' => '2023-09-09',
        ]);

        $batchStack = factory(WarehousesStorageCommodity::class)->create([
            'count' => 200,
            'mounted_count' => 200,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $containerStack->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_STACK,
            'put_on_at' => '2023-08-08',
        ]);
        $containerRack->take_batch_id = $batchRack->id;
        $containerRack->take_batch_time = $batchRack->put_on_at;
        $containerRack->save();
        $containerStack->take_batch_id = $batchStack->id;
        $containerStack->take_batch_time = $batchStack->put_on_at;
        $containerStack->save();
        $response = $this->adminSignIn()->post(route("admin.storage-task.create-scatterd-deduce", [
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'count' => 250,
        ]));
        $response->assertOk();
        $backlogs = $response->json()['data']['backlogs'];

        $taskId = $response->json()['data']['id'];
        // 测试任务列表页
        $this->list($taskId);
        // 断言 $backlog 有2条，一条是从密集区扣除的，一条是从流通区扣除的
        $this->assertEquals(count($backlogs), 2);
        foreach ($backlogs as $backlog) {
            if ($backlog['storage_area'] == Warehouse::AREA_RACK) {
                $this->assertEquals($backlog['count'], 50); // 流通区扣 50
            } else {
                $this->assertEquals($backlog['count'], 200); // 密集区扣200
            }
        }
        $this->finish($taskId, $containerRack, $containerStack, 50, 0);
    }

    public function list($taskId)
    {
        $response = $this->adminSignIn()->get(route("admin.storage-task.list"));
        $response->assertOk()->assertSee($taskId);
        $task = $response->json('data.data.0');
        // 判断存在 commodity
        $this->assertArrayHasKey('commodity', $task);
    }


    public function testCommodityTransfer()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $containerRack = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 100,
            'release_at' => null,
        ]);
        $containerStack = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'maxcount' => 200,
            'release_at' => null,
        ]);

        $batchRack = factory(WarehousesStorageCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $containerRack->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'put_on_at' => '2023-09-09',
        ]);

        $batchStack = factory(WarehousesStorageCommodity::class)->create([
            'count' => 200,
            'mounted_count' => 200,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $containerStack->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_STACK,
            'put_on_at' => '2023-08-08',
        ]);
        $containerRack->take_batch_id = $batchRack->id;
        $containerRack->take_batch_time = $batchRack->put_on_at;
        $containerRack->save();
        $containerStack->take_batch_id = $batchStack->id;
        $containerStack->take_batch_time = $batchStack->put_on_at;
        $containerStack->save();

        $response = $this->adminSignIn()->get(route("admin.storage-task.commodity-transfer-search", [
            'barCode' => $commodity->barCode,
        ]));

        // 应该能把流通区和密集区储位查出来
        $data = $response->json('data');
        $this->assertArrayHasKey('container_rack', $data);
        $this->assertArrayHasKey('container_stack', $data);

        list($taskId, $targetContainer) = $this->transferRack($commodity, $containerRack);

        // 保存在 log->meta 中的 from_container_id ，应当是流通区储位
        $this->assertEquals(WarehouseStorageTask::find($taskId)->log->meta['from_container_id'], $containerRack->id);
        // 假设这时候，发起一个密集区转移，
        $taskIdStack = $this->transferStack($commodity, $containerStack);
        // 首先，断言拿到的是同一个任务
        $this->assertEquals($taskId, $taskIdStack);
        // 但是此时在 log->meta 中的 from_container_id ，应当是密集区储位了
        $this->assertEquals(WarehouseStorageTask::find($taskId)->log->meta['from_container_id'], $containerStack->id);

        // 再次流通区转移
        list($taskId, $targetContainer) = $this->transferRack($commodity, $containerRack);
        $this->finishTransferRack($taskId, $containerRack, $targetContainer);


        $taskId = $this->transferStack($commodity, $containerStack);
        $this->finishTransferStack($taskId, $containerStack, $commodity);
    }

    public function transferRack($commodity, $containerRack)
    {
        // 创建一个目标储位
        $targetContainer = factory(WarehousesStorage::class)->create([
            'commodity_id' => null,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 500,
            'release_at' => null,
        ]);
        // 把流通区储位转移
        $response = $this->adminSignIn()->post(route("admin.storage-task.commodity-transfer-create", [
            'commodity_id' => $commodity->id,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => $containerRack->container_id,
        ]));
        $response->assertOk();
        $taskId = $response->json('data.id');
        return [$taskId, $targetContainer];
    }

    public function finishTransferRack($taskId, $fromContainer, $targetContainer)
    {
        $this->adminSignIn()->post(route("admin.storage-task.commodity-transfer-finish", [
            'id' => $taskId,
            'storage_area' => Warehouse::AREA_RACK,
            'warehouse_id' => 1,
            'container_id' => $targetContainer->container_id
        ]))->assertOk();
        $commodityId = $fromContainer->commodity_id;
        $fromContainer->refresh();
        $targetContainer->refresh();
        // 断言： 1. 原储位库存为0
        $this->assertEquals($fromContainer->total_mounted_count, 0);
        // 断言： 2. 目标储位库存为 100，且被当前商品占据
        $this->assertEquals($targetContainer->total_mounted_count, 100);
        $this->assertEquals($targetContainer->commodity_id, $commodityId);
        $this->assertEquals($fromContainer->commodity_id, null);

        // 断言： 3. 任务状态为已完成
        $task = WarehouseStorageTask::find($taskId);
        $this->assertEquals($task->status, WarehouseStorageTask::STATUS_FINISHED);

        // 断言4：有一条转移记录
        $transferLog = WarehouseStorageTransferLogs::where([
            'source_id' => $taskId,
        ])->first();
        $this->assertEquals($transferLog->from_warehouses_storages_id, $fromContainer->id);
        $this->assertEquals($transferLog->to_warehouses_storages_id, $targetContainer->id);
        $this->assertEquals($transferLog->count, 100);
    }

    private function transferStack($commodity, $containerStack)
    {
        // 把流通区储位转移
        $response = $this->adminSignIn()->post(route("admin.storage-task.commodity-transfer-create", [
            'commodity_id' => $commodity->id,
            'storage_area' => Warehouse::AREA_STACK,
            'container_id' => $containerStack->container_id,
        ]));
        $response->assertOk();
        $taskId = $response->json('data.id');
        return $taskId;
    }

    private function finishTransferStack($taskId, $fromContainer, $commodity)
    {
        // 创建一个目标储位
        $targetContainer = factory(WarehousesStorage::class)->create([
            'commodity_id' => null,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'maxcount' => 500,
            'release_at' => null,
        ]);

        SimpleRoughLock::forceLock(
            SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING,
            10
        );
        // 如果系统当前为扣费时段，那么应当无法完成转移
        $response = $this->adminSignIn()->post(route("admin.storage-task.commodity-transfer-finish", [
            'id' => $taskId,
            'storage_area' => Warehouse::AREA_STACK,
            'warehouse_id' => 1,
            'container_id' => $targetContainer->container_id
        ]));
        $this->assertEquals(500, $response->status());
        SimpleRoughLock::delete(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING);

        $this->adminSignIn()->post(route("admin.storage-task.commodity-transfer-finish", [
            'id' => $taskId,
            'storage_area' => Warehouse::AREA_STACK,
            'warehouse_id' => 1,
            'container_id' => $targetContainer->container_id
        ]))->assertOk();
        $fromContainer->refresh();
        $targetContainer->refresh();
        // 断言： 1. 原储位库存为0
        $this->assertEquals($fromContainer->total_mounted_count, 0);
        // 断言： 2. 目标储位库存为 200，且被当前商品占据
        $this->assertEquals($targetContainer->total_mounted_count, 200);
        $this->assertEquals($targetContainer->commodity_id, $commodity->id);
        // 断言： 3. 任务状态为已完成
        $task = WarehouseStorageTask::find($taskId);
        $this->assertEquals($task->status, WarehouseStorageTask::STATUS_FINISHED);

        // 断言4：有一条转移记录
        $transferLog = WarehouseStorageTransferLogs::where([
            'source_id' => $taskId,
        ])->first();
        $this->assertEquals($transferLog->from_warehouses_storages_id, $fromContainer->id);
        $this->assertEquals($transferLog->to_warehouses_storages_id, $targetContainer->id);
        $this->assertEquals($transferLog->count, 200);
    }
}
