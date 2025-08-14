<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Commodity;
use App\InventoryLog;
use App\Jobs\Inventory\AvaiInventoryIncreaseJob;
use App\Models\WarehouseStorageCommodityBacklog;
use App\Models\WarehouseStorageTask;
use App\Models\WarehouseStorageTransferLogs;
use App\OrderItem;
use App\OutboundOrder;
use App\Services\Business\BusinessEvents\BusinessEventsInventory;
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
use Illuminate\Support\Facades\Queue;
use Tests\FeatureTestCase;

// @codingStandardsIgnoreStart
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
        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP', // 该渠道是走的 osm
            'warehouse_id' => 1,
            'label_image_url' => '',
        ]);
        $order->changeState(OutboundOrder::STATE_WAITING_FOR_SORT);
        $orderItem = factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 10,
        ]);
        // 假设其在流通区有3个，密集区有 100 个，那么应当从密集区转7个到流通区
        $storageRack = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $order->warehouse->id,
            'storage_area' => Warehouse::AREA_RACK,
            'release_at' => null,
            'maxcount' => 100,
            'container_id' => mt_rand(62000, 73000),
        ]);
        $boxRack = factory(WarehouseStorageBox::class)->create([
            'container_id' => $storageRack->id,
        ]);
        $batchRack = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 3,
            'mounted_count' => 3,
            'user_id' => $order->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $storageRack->container_id,
            'warehouse_id' => $order->warehouse->id,
            'storage_area' => Warehouse::AREA_RACK,
            'released_at' => null,
            'box_id' => $boxRack->id,
        ]);
        $storageRack->take_batch_id = $batchRack->take_batch_id;
        $storageRack->take_batch_time = $batchRack->take_batch_time;
        $storageRack->save();

        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $order->warehouse->id,
            'sorting_count' => 0,
        ]);
        $containerStack = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $order->warehouse->id,
            'storage_area' => Warehouse::AREA_STACK,
            'release_at' => null,
            'maxcount' => 100,
            'container_id' => mt_rand(62000, 73000),
        ]);

        $boxStack = factory(WarehouseStorageBox::class)->create([
            'container_id' => $containerStack->id,
        ]);
        $batchStack = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $order->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $containerStack->container_id,
            'warehouse_id' => $order->warehouse->id,
            'storage_area' => Warehouse::AREA_STACK,
            'released_at' => null,
            'box_id' => $boxStack->id,
        ]);
        $containerStack->take_batch_id = $batchStack->id;
        $containerStack->take_batch_time = $batchStack->put_on_at;
        $containerStack->save();

        factory(WarehouseStorageHistory::class)->create([
            'user_id' => $order->user->id,
            'type' => WarehouseStorage::TYPE_BOX,
            'source' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'container_id' => $storageRack->id,
        ]);
        factory(WarehouseStorageHistory::class)->create([
            'user_id' => $order->user->id,
            'type' => WarehouseStorage::TYPE_BOX,
            'source' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'container_id' => $containerStack->id,
        ]);

        return array($order, $orderItem, $storageRack, $containerStack);
    }

    public function testCreateOutboundTransferAndFinish()
    {
        list($order, $orderItem, $containerRack, $containerStack) = $this->prepare();

        // 假设在有下架任务的情况下，发起补货，应当抛出异常，并明确告知具体的下架任务类型
        $backlog = factory(WarehouseStorageCommodityBacklog::class)->create([
            'source_id' => $order->id,
            'source' => WarehouseStorageCommodityBacklog::SOURCE_ORDER,
            'commodity_id' => $orderItem->commodity->id,
            'warehouse_id' => 1,
            'count' => 50,
            'container_id' => $containerRack->container_id,
            'batch_id' => 123,
            'warehouses_storages_id' => $containerRack->id,
            'is_location_last_storage' => false,
            'put_on_at' => now(),
            'serial_number' => 1,
        ]);
        $response = $this->adminSignIn()->post(
            route("admin.storage-task.create-outbound-transfer", [
                'order_id' => $order->id,
                'item_id' => $orderItem->id,
            ])
        );
        $response->assertStatus(422);
        $this->assertStringContainsString("已经被 {$order->orderId} 锁定，请先完成这些订单", $response->json()['message']);
        $backlog->delete(); // 把backlog 删除掉，后面正常测试

        $response = $this->adminSignIn()->post(
            route("admin.storage-task.create-outbound-transfer", [
                'order_id' => $order->id,
                'item_id' => $orderItem->id,
            ])
        );
        $response->assertOk();
        $content = json_decode($response->content(), true);
        // 查看下架方案里面会自动关联 container不
        $data = $content['data']['backlogs'][0];
        $this->assertNotNull($data['container']);
        $this->assertEquals(Warehouse::CONTAINER_AREA_TYPE_DEFAULT, $data['container']['container_type']);
        $taskId = $response->json()['data']['id'];

        $listResponse = $this->listAndShow($taskId);
        $task = $listResponse->json('data.data.0');
        // 断言响应里面有 item_id 字段
        $this->assertEquals($orderItem->id, $task['item_id']);

        // 再次请求，应该要读到之前的计划
        $responseAgain = $this->adminSignIn()->post(
            route("admin.storage-task.create-outbound-transfer", [
                'order_id' => $order->id,
                'item_id' => $orderItem->id,
            ])
        );
        $responseAgain->assertOk();
        $this->assertEquals($taskId, $responseAgain->json()['data']['id']);

        Queue::fake();
        // 继续补货完成的验证
        // 因为需要补满储位，所以流通区将会是100，密集区为3
        $this->finish($taskId, $containerRack, $containerStack, 100, 3);

        // 验证 AvaiInventoryIncreaseJob 延迟3s 就分发了
        Queue::assertPushed(function (AvaiInventoryIncreaseJob $job) {
            // 之所以用 < 判断，是因为在前面调用 finish 方法时就分发了，所以到这里断言时刻，一定小于 now + 3s
            return $job->delay < now()->addSeconds(3);
        });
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
        $backlog = WarehouseStorageCommodityBacklog::first();
        $this->assertEquals($backlog->commodity_id, $containerRack->commodity_id);
        $this->assertEquals($backlog->warehouse_id, $containerRack->warehouse_id);

        if ($rackCount > 0) {
            // 流通区没有释放完毕，那么箱子数据是要有的
            $this->assertCount(1, $containerRack->storageBoxes);
        }

        if ($stackCouont > 0) {
            // 密集区没有释放完毕，那么箱子数据是要有的
            $this->assertCount(1, $containerStack->storageBoxes);
        }

        if ($rackCount == 0) {
            // 流通区扣完了，那么密集区的储位应该要进行释放了，断言一下释放情况
            $containerRack->refresh();
            $this->assertNull($containerRack->commodity_id);
            // 看下箱子释放情况
            $this->assertCount(0, $containerRack->storageBoxes);
        }
        if ($stackCouont == 0) {
            // 密集区扣完了，那么密集区的储位应该要进行释放了，断言一下释放情况
            $containerStack->refresh();
            $this->assertNull($containerStack->commodity_id);
            // 看下箱子释放情况
            $this->assertCount(0, $containerStack->storageBoxes);
        }
    }

    public function testCancel()
    {
        $this->mockMessageServer();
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
        $this->assertEquals($backlog->status, WarehouseStorageCommodityBacklog::STATUS_CANCEL);

        // 测试一个小转大的取消
        $task = factory(WarehouseStorageTask::class)->create([
            'status' => WarehouseStorageTask::STATUS_STARTING,
            'source_type' => WarehouseStorageTask::SOURCE_COMMODITIES_CHANGE_TYPE,
            'source_id' => 1,
            'commodity_id' => $orderItem->commodity,
            'warehouse_id' => 1,
            'count' => 1,
            'user_id' => 80000,
        ]);
        $task->runEvent('cancel');
    }

    public function testCanTransferList()
    {
        list($commodity, $containerRack) = $this->prepareCanSupplyContainer();

        $response = $this->adminSignIn()->get(route("admin.storage-task.can-transfer-list", [
            'barCode' => $commodity->SKU,
            'container_id' => $containerRack->contaier_id,
        ]));
        $response->assertOk()->assertSee($containerRack->id);
        // 断言有：transfer_status 字段
        $oneContainer = $response->json('data.data.0');
        $this->assertArrayHasKey('transfer_status', $oneContainer);
    }


    /**
     * 测试待补货列表，应该要统计出来，等待补货的订单数量，且支持按照这个数量排序
     */
    public function testCanTransferListWithOrderByWaitSupply()
    {
        list($commodity1, $containerRack1) = $this->prepareCanSupplyContainer();
        list($commodity2, $containerRack2) = $this->prepareCanSupplyContainer();
        // 假设 $commodity2 有等待补货的订单
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP', // 该渠道是走的 osm
            'warehouse_id' => 1,
            'label_image_url' => ''
        ]);
        $order->changeState(OutboundOrder::STATE_WAITING_FOR_SORT);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity2->id,
            'count' => 1,
            'lock_status' => OrderItem::SKU_WAIT_SUPPLY,
        ]);

        $response = $this->adminSignIn()->get(route("admin.storage-task.can-transfer-list"));
        $this->assertCount(2, $response->json('data.data'));
        //第一个元素应当为 $containerRack2， 因为其有补货订单， 且能够看到补货订单数量
        $this->assertEquals($containerRack2->id, $response->json('data.data.0.id'));
        $this->assertEquals(1, $response->json('data.data.0.wait_supply_order'));
        $this->assertEquals($containerRack1->id, $response->json('data.data.1.id'));

        // 如果升序，则顺序相反
        $response = $this->adminSignIn()->get(route("admin.storage-task.can-transfer-list", [
            'orderBy' => 'wait_supply_order',
            'orderDir' => 'asc',
        ]));
        //第一个元素应当为 $containerRack2， 因为其有补货订单， 且能够看到补货订单数量
        $this->assertEquals($containerRack1->id, $response->json('data.data.0.id'));
        $this->assertEquals($containerRack2->id, $response->json('data.data.1.id'));
        $this->assertEquals(1, $response->json('data.data.1.wait_supply_order'));
    }

    /**
     * 手动补货 创建 + 完成测试
     */
    public function testcCreateTransferAndFinish()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $containerRack = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 100,
            'release_at' => null,
            'container_id' => mt_rand(61000, 72000),
        ]);
        $containerStack = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'maxcount' => 200,
            'release_at' => null,
            'container_id' => mt_rand(61000, 72000),
        ]);

        $boxRack = factory(WarehouseStorageBox::class)->create([
            'container_id' => $containerRack->id,
        ]);
        $boxStack = factory(WarehouseStorageBox::class)->create([
            'container_id' => $containerStack->id,
        ]);
        factory(WarehouseStorageHistory::class)->create([
            'user_id' => $this->user->id,
            'type' => WarehouseStorage::TYPE_BOX,
            'source' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'container_id' => $containerRack->id,
        ]);
        factory(WarehouseStorageHistory::class)->create([
            'user_id' => $this->user->id,
            'type' => WarehouseStorage::TYPE_BOX,
            'source' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'container_id' => $containerStack->id,
        ]);

        $batch = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 200,
            'mounted_count' => 200,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $containerStack->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_STACK,
            'box_id' => $boxStack->id,
        ]);
        $containerStack->take_batch_id = $batch->id;
        $containerStack->take_batch_time = $batch->put_on_at;
        $containerStack->save();

        // 假设在有下架任务的情况下，发起补货，应当抛出异常，并明确告知具体的下架任务类型
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
        ]);
        $backlog = factory(WarehouseStorageCommodityBacklog::class)->create([
            'source_id' => $order,
            'source' => WarehouseStorageCommodityBacklog::SOURCE_ORDER,
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'count' => 50,
            'container_id' => $containerRack->container_id,
            'batch_id' => 123,
            'warehouses_storages_id' => $containerRack->id,
            'is_location_last_storage' => false,
            'put_on_at' => now(),
            'serial_number' => 1,
        ]);
        $response = $this->adminSignIn()->post(route("admin.storage-task.create-transfer"), [
            'ids' => $containerRack->id,
        ]);
        $response->assertStatus(422);
        $this->assertStringContainsString("已经被 {$order->orderId} 锁定，请先完成这些订单", $response->json()['message']);
        $backlog->delete(); // 把backlog 删除掉，后面正常测试


        $response = $this->adminSignIn()->post(route("admin.storage-task.create-transfer"), [
            'ids' => $containerRack->id,
        ]);

        $response->assertOk();
        $backlogs = $response->json()['data'][0]['backlogs'];
        $this->assertEquals($backlogs[0]['count'], 100);
        $taskId = $response->json()['data'][0]['id'];
        Queue::fake();
        $this->finish($taskId, $containerRack, $containerStack, 100, 100);
        // 验证 AvaiInventoryIncreaseJob 延迟3s 就分发了
        Queue::assertPushed(function (AvaiInventoryIncreaseJob $job) {
            return $job->delay < now()->addSeconds(3);
            // 之所以用 < 判断，是因为在前面调用 finish 方法时就分发了，所以到这里断言时刻，一定小于 now + 3s
        });
    }

    /**
     * 验证 手动补货 创建 + 取消测试
     * @group cancel_task
     * @return void
     */
    public function testCreateTransferAndCancel()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $containerRack = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 100,
            'release_at' => null,
            'container_id' => mt_rand(63000, 74000),
        ]);
        $boxRack = factory(WarehouseStorageBox::class)->create([
            'container_id' => $containerRack->id,
        ]);
        $containerStack = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'maxcount' => 200,
            'release_at' => null,
            'container_id' => mt_rand(63000, 74000),
        ]);
        $boxStack = factory(WarehouseStorageBox::class)->create([
            'container_id' => $containerStack->id,
        ]);

        $batch = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 200,
            'mounted_count' => 200,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $containerStack->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_STACK,
            'box_id' => $boxStack->id,
        ]);
        $containerStack->take_batch_id = $batch->id;
        $containerStack->take_batch_time = $batch->put_on_at;
        $containerStack->save();

        $response = $this->adminSignIn()->post(route("admin.storage-task.create-transfer"), [
            'ids' => $containerRack->id,
        ]);
        $response->assertOk();
        $taskId = $response->json()['data'][0]['id'];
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
        $this->assertEquals($backlog->status, WarehouseStorageCommodityBacklog::STATUS_CANCEL);
    }

    /**
     * 零星下架 创建 和 完成测试
     */
    public function testScatteredCreateAndFinish()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $containerRack = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 100,
            'release_at' => null,
            'container_id' => mt_rand(64000, 75000),
        ]);
        $containerStack = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'maxcount' => 200,
            'release_at' => null,
            'container_id' => mt_rand(64000, 75000),
        ]);

        $boxRack = factory(WarehouseStorageBox::class)->create([
            'container_id' => $containerRack->id,
        ]);
        $boxStack = factory(WarehouseStorageBox::class)->create([
            'container_id' => $containerStack->id,
        ]);
        factory(WarehouseStorageHistory::class)->create([
            'user_id' => $this->user->id,
            'type' => WarehouseStorage::TYPE_BOX,
            'source' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'container_id' => $containerRack->id,
        ]);
        factory(WarehouseStorageHistory::class)->create([
            'user_id' => $this->user->id,
            'type' => WarehouseStorage::TYPE_BOX,
            'source' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'container_id' => $containerStack->id,
        ]);

        $batchRack = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $containerRack->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'put_on_at' => '2023-09-09',
            'box_id' => $boxRack->id,
        ]);

        $batchStack = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 200,
            'mounted_count' => 200,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $containerStack->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_STACK,
            'put_on_at' => '2023-08-08',
            'box_id' => $boxStack->id,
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
        $this->listAndShow($taskId, $commodity);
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

    /**
     * 零星下架 创建 和 取消测试
     * @group cancel_task
     * @return void
     */
    public function testScatteredCreateAndCancel()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $containerRack = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 100,
            'release_at' => null,
            'container_id' => mt_rand(65000, 76000),
        ]);
        $boxRack = factory(WarehouseStorageBox::class)->create([
            'container_id' => $containerRack->id,
        ]);
        $containerStack = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'maxcount' => 200,
            'release_at' => null,
            'container_id' => mt_rand(65000, 76000),
        ]);
        $boxStack = factory(WarehouseStorageBox::class)->create([
            'container_id' => $containerStack->id,
        ]);

        $batchRack = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $containerRack->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'put_on_at' => '2023-09-09',
            'box_id' => $boxRack->id,
        ]);

        $batchStack = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 200,
            'mounted_count' => 200,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $containerStack->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_STACK,
            'put_on_at' => '2023-08-08',
            'box_id' => $boxStack->id,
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
        $this->assertEquals($backlog->status, WarehouseStorageCommodityBacklog::STATUS_CANCEL);
    }

    /**
     * @param $taskId
     * @param $commodity
     * 测试任务列表页和详情页
     */
    public function listAndShow($taskId, $commodity = null)
    {
        $response = $this->adminSignIn()->get(route("admin.storage-task.list", [
            'barCode' => $commodity ? $commodity->barCode : null
        ]));
        $response->assertOk()->assertSee($taskId);
        $task = $response->json('data.data.0');
        // 判断存在 commodity
        $this->assertArrayHasKey('commodity', $task);

        $this->adminSignIn()->get(route("admin.storage-task.show", [
            'id' => $taskId,
        ]))->assertOk()->assertSee($taskId);

        return $response; //把响应返回，可以继续断言
    }

    public function testCommodityTransfer()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $containerRack = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 100,
            'release_at' => null,
            'container_id' => mt_rand(66000, 77000),
        ]);
        $boxRack = factory(WarehouseStorageBox::class)->create([
            'container_id' => $containerRack->id,
        ]);
        factory(WarehouseStorageHistory::class)->create([
            'user_id' => $this->user->id,
            'type' => WarehouseStorage::TYPE_BOX,
            'source' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'container_id' => $containerRack->id,
        ]);
        $containerStack = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'maxcount' => 200,
            'release_at' => null,
            'container_id' => mt_rand(66000, 77000),
        ]);
        $boxStack = factory(WarehouseStorageBox::class)->create([
            'container_id' => $containerStack->id,
        ]);
        factory(WarehouseStorageHistory::class)->create([
            'user_id' => $this->user->id,
            'type' => WarehouseStorage::TYPE_BOX,
            'source' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'container_id' => $containerStack->id,
        ]);

        $batchRack = WarehouseStorageBoxCommodity::withoutEvents(function () use ($commodity, $containerRack, $boxRack) {
            return factory(WarehouseStorageBoxCommodity::class)->create([
                'count' => 100,
                'mounted_count' => 100,
                'user_id' => $this->user->id,
                'commodity_id' => $commodity->id,
                'container_id' => $containerRack->container_id,
                'warehouse_id' => 1,
                'released_at' => null,
                'storage_area' => Warehouse::AREA_RACK,
                'put_on_at' => '2023-09-09',
                'box_id' => $boxRack->id,
            ]);
        });

        $batchStack = WarehouseStorageBoxCommodity::withoutEvents(function () use ($boxStack, $containerStack, $commodity) {
            return factory(WarehouseStorageBoxCommodity::class)->create([
                'count' => 200,
                'mounted_count' => 200,
                'user_id' => $this->user->id,
                'commodity_id' => $commodity->id,
                'container_id' => $containerStack->container_id,
                'warehouse_id' => 1,
                'released_at' => null,
                'storage_area' => Warehouse::AREA_STACK,
                'put_on_at' => '2023-08-08',
                'box_id' => $boxStack->id,
            ]);
        });
        $containerRack->take_batch_id = $batchRack->id;
        $containerRack->take_batch_time = $batchRack->put_on_at;
        $containerRack->save();
        $containerStack->take_batch_id = $batchStack->id;
        $containerStack->take_batch_time = $batchStack->put_on_at;
        $containerStack->save();

        $this->adminSignIn()->get(route("admin.storage-task.commodity-transfer-search", [
            'barCode' => '123456789', // 随机搜索，应该返回找不到商品
        ]))->assertStatus(422);

        $response = $this->adminSignIn()->get(route("admin.storage-task.commodity-transfer-search", [
            'barCode' => $commodity->barCode,
        ]));

        // 应该能把流通区和密集区储位查出来
        $data = $response->json('data');
        $this->assertArrayHasKey('container_rack', $data);
        $this->assertArrayHasKey('container_stack', $data);

        // 假设在有订单锁定的情况下，应当抛出异常，并明确告知具体的订单
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
        ]);
        $backlog = factory(WarehouseStorageCommodityBacklog::class)->create([
            'source_id' => $order->id,
            'source' => WarehouseStorageCommodityBacklog::SOURCE_ORDER,
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'count' => 50,
            'container_id' => $containerRack->container_id,
            'batch_id' => 123,
            'warehouses_storages_id' => $containerRack->id,
            'is_location_last_storage' => false,
            'put_on_at' => now(),
            'serial_number' => 1,
        ]);
        $response = $this->adminSignIn()->post(route("admin.storage-task.commodity-transfer-create", [
            'commodity_id' => $commodity->id,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => $containerRack->container_id,
            'source_type' => WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER,
            'count' => 0,
        ]));
        $response->assertStatus(422);
        $this->assertStringContainsString("已经被 {$order->orderId} 锁定，请先完成这些订单", $response->json()['message']);
        // 删除库存锁定，以便继续测试
        $backlog->delete();
        $order->delete();

        list($taskId, $targetContainer) = $this->transferRack($commodity, $containerRack, WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER, 0);
        // 断言应该算出 getFromContainerAttribute
        $task = WarehouseStorageTask::find($taskId);
        $this->assertEquals($task->from_container->id, $containerRack->id);

        // 如果已经存在任务，再次搜索，应该直接读到这个任务
        $this->adminSignIn()->get(route("admin.storage-task.commodity-transfer-search", [
            'barCode' => $commodity->barCode,
        ]))->assertOk()->assertSee($taskId);

        // 保存在 log->meta 中的 from_container_id ，应当是流通区储位
        $this->assertEquals(WarehouseStorageTask::find($taskId)->log->meta['from_container_id'], $containerRack->id);
        // 假设这时候，发起一个密集区转移，
        $taskIdStack = $this->transferStack($commodity, $containerStack, WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER, 0);
        // 首先，断言拿到的是同一个任务
        $this->assertEquals($taskId, $taskIdStack);
        // 但是此时在 log->meta 中的 from_container_id ，应当是密集区储位了
        $this->assertEquals(WarehouseStorageTask::find($taskId)->log->meta['from_container_id'], $containerStack->id);

        // 再次流通区转移
        list($taskId, $targetContainer) = $this->transferRack($commodity, $containerRack, WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER, 0);
        $this->finishTransferRack($taskId, $containerRack, $targetContainer);

        $taskId = $this->transferStack($commodity, $containerStack, WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER, 0);
        $this->finishTransferStack($taskId, $containerStack, $commodity);
    }

    /**
     * 创建商品转移时的校验
     */
    public function testCreateCommodityTransferValid()
    {
        // 校验：当来源储位，并不占据商品时，应当报错
        $response = $this->adminSignIn()->post(route("admin.storage-task.commodity-transfer-create", [
            'commodity_id' => $commodity = factory(Commodity::class)->create([
                'user_id' => $this->user->id,
            ])->id,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => factory(WarehouseStorage::class)->create([
                'commodity_id' => null,
                'warehouse_id' => 1,
                'storage_area' => Warehouse::AREA_RACK,
                'maxcount' => 0,
                'release_at' => null,
                'container_id' => mt_rand(67000, 78000),
            ])->container_id,
            'source_type' => WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER,
            'count' => 1,
        ]));
        $response->assertStatus(422);
        $content = $response->json('message');
        $this->assertStringContainsString('请刷新页面获得最新数据', $content);
    }

    /**
     * 试图转移 转运储位，应当报错
     */
    public function testCommodityTransferTransportContainer()
    {
        $response = $this->adminSignIn()->post(route("admin.storage-task.commodity-transfer-create", [
            'commodity_id' => $commodity = factory(Commodity::class)->create([
                'user_id' => $this->user->id,
            ])->id,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => factory(WarehouseStorage::class)->create([
                'commodity_id' => $commodity,
                'warehouse_id' => 1,
                'storage_area' => Warehouse::AREA_RACK,
                'maxcount' => 0,
                'release_at' => null,
                'container_id' => mt_rand(67000, 78000),
                'is_transport' => true, // 转运储位
            ])->container_id,
            'source_type' => WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER,
            'count' => 1,
        ]));
        $response->assertStatus(422);
        $content = $response->json('message');
        $this->assertStringContainsString('不能从转运储位转移库存', $content);
    }


    /**
     * 试图转移到 转运储位，应当报错
     */
    public function testCommodityTransferToTransportContainer()
    {
        // 转运储位
        $container = factory(WarehouseStorage::class)->create([
            'commodity_id' => null,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 0,
            'release_at' => null,
            'container_id' => mt_rand(67000, 78000),
            'is_transport' => true,
        ]);
        $response = $this->adminSignIn()->post(route("admin.storage-task.commodity-transfer-finish", [
            'id' => 1,
            'container_id' => $container->container_id,
            'storage_area' => $container->storage_area,
            'warehouse_id' => $container->warehouse_id,
        ]));
        $response->assertStatus(422);
        $content = $response->json('message');
        $this->assertStringContainsString('不能转移到转运储位', $content);
    }

    /**
     * 验证转移和取消任务
     * @group cancel_task
     * @return void
     */
    public function testCommodityTransferCancel()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $containerRack = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 100,
            'release_at' => null,
            'container_id' => mt_rand(68000, 79000),
        ]);
        $boxRack = factory(WarehouseStorageBox::class)->create([
            'container_id' => $containerRack->id,
        ]);
        $containerStack = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'maxcount' => 200,
            'release_at' => null,
            'container_id' => mt_rand(68000, 79000),
        ]);
        $boxStack = factory(WarehouseStorageBox::class)->create([
            'container_id' => $containerStack->id,
        ]);

        $batchRack = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $containerRack->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'put_on_at' => '2023-09-09',
            'box_id' => $boxRack->id,
        ]);

        $batchStack = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 200,
            'mounted_count' => 200,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $containerStack->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_STACK,
            'put_on_at' => '2023-08-08',
            'box_id' => $boxStack->id,
        ]);
        $containerRack->take_batch_id = $batchRack->id;
        $containerRack->take_batch_time = $batchRack->put_on_at;
        $containerRack->save();
        $containerStack->take_batch_id = $batchStack->id;
        $containerStack->take_batch_time = $batchStack->put_on_at;
        $containerStack->save();
        list($taskId, $targetContainer) = $this->transferRack($commodity, $containerRack, WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER, 0);
        $response = $this->adminSignIn()->post(
            route("admin.storage-task.cancel", [
                'id' => $taskId,
            ])
        );
        $response->assertOk();
        $task = WarehouseStorageTask::first();
        // 这个计划是已取消的状态
        $this->assertEquals($task->status, WarehouseStorageTask::STATUS_CANCELED);
    }

    /**
     * 发起转移，同区转移和跨区转移都适用
     */
    public function transferRack($commodity, $containerRack, $sourceType, $count)
    {
        // 创建一个目标储位
        $targetContainer = factory(WarehouseStorage::class)->create([
            'commodity_id' => null,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 0,
            'release_at' => null,
            'container_id' => mt_rand(71000, 81000),
        ]);
        if ($sourceType == WarehouseStorageTask::SOURCE_COMMODITY_CROSS_AREA_TRANSFER) {
            // 测试必填数量，不填会报错
            $response = $this->adminSignIn()->post(route("admin.storage-task.commodity-transfer-create", [
                'commodity_id' => $commodity->id,
                'storage_area' => Warehouse::AREA_RACK,
                'container_id' => $containerRack->container_id,
                'source_type' => $sourceType,
            ]));
            $response->assertStatus(422);
        }

        // 释放锁, 避免报错：正在锁库存
        $lock = \Cache::lock($commodity->id . '-TRANSFER', 10);
        $lock->forceRelease();

        // 把流通区储位转移
        $response = $this->adminSignIn()->post(route("admin.storage-task.commodity-transfer-create", [
            'commodity_id' => $commodity->id,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => $containerRack->container_id,
            'source_type' => $sourceType,
            'count' => $count,
        ]));
        if (!$response->isOk()) {
            dd($response->json());
        }
        $response->assertOk();
        $taskId = $response->json('data.id');
        return [$taskId, $targetContainer];
    }

    public function finishTransferRack($taskId, $fromContainer, $targetContainer)
    {
        // 测试一个转移到不存在的储位
        $notExistContainerId = $this->faker->unique()->randomNumber(8);
        $response = $this->adminSignIn()->post(route("admin.storage-task.commodity-transfer-finish", [
            'id' => $taskId,
            'storage_area' => $targetContainer->storage_area,
            'warehouse_id' => 1,
            'container_id' => $notExistContainerId,
        ]));
        $response->assertStatus(422);
        $this->assertEquals($response->json('message'), "{$targetContainer->storage_area}的储位{$notExistContainerId}不存在");

        Queue::fake();
        $response = $this->adminSignIn()->post(route("admin.storage-task.commodity-transfer-finish", [
            'id' => $taskId,
            'storage_area' => $targetContainer->storage_area,
            'warehouse_id' => 1,
            'container_id' => $targetContainer->container_id
        ]));
        $response->assertOk();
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

        // 断言5： 应当有分发了 AvaiInventoryIncreaseJob
        Queue::assertPushedOn(BusinessEventsInventory::getQueue($this->user->id), AvaiInventoryIncreaseJob::class);
    }

    /**
     * @param $commodity
     * @param $containerStack
     * @param $sourceType
     * @param $count
     * 密集区储位转移
     */
    private function transferStack($commodity, $containerStack, $sourceType, $count)
    {
        $response = $this->adminSignIn()->post(route("admin.storage-task.commodity-transfer-create", [
            'commodity_id' => $commodity->id,
            'storage_area' => Warehouse::AREA_STACK,
            'container_id' => $containerStack->container_id,
            'source_type' => $sourceType,
            'count' => $count,
        ]));
        $response->assertOk();
        $taskId = $response->json('data.id');
        return $taskId;
    }

    private function finishTransferStack($taskId, $fromContainer, $commodity)
    {
        // 创建一个目标储位
        $targetContainer = factory(WarehouseStorage::class)->create([
            'commodity_id' => null,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'maxcount' => 500,
            'release_at' => null,
            'container_id' => mt_rand(72000, 82000),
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
        $this->assertEquals(422, $response->status());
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


    /**
     * 测试：商品跨区域转移
     */
    public function testCommodityCrossAreaTransfer()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $commonContainerData = [
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'maxcount' => 500,
            'container_id' => mt_rand(73000, 83000),
        ];
        $commonBatchData = [
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'released_at' => null,
        ];
        $containerRack = factory(WarehouseStorage::class)->create(array_merge($commonContainerData, [
            'storage_area' => Warehouse::AREA_RACK,
        ]));
        $boxRack = factory(WarehouseStorageBox::class)->create([
            'container_id' => $containerRack->id,
        ]);
        factory(WarehouseStorageHistory::class)->create([
            'user_id' => $this->user->id,
            'type' => WarehouseStorage::TYPE_BOX,
            'source' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'container_id' => $containerRack->id,
        ]);
        $containerStack = factory(WarehouseStorage::class)->create(array_merge($commonContainerData, [
            'storage_area' => Warehouse::AREA_STACK,
        ]));
        $boxStack = factory(WarehouseStorageBox::class)->create([
            'container_id' => $containerStack->id,
        ]);
        factory(WarehouseStorageHistory::class)->create([
            'user_id' => $this->user->id,
            'type' => WarehouseStorage::TYPE_BOX,
            'source' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'container_id' => $containerStack->id,
        ]);
        $batchRack1 = factory(WarehouseStorageBoxCommodity::class)->create(array_merge($commonBatchData, [
            'count' => 100,
            'mounted_count' => 100,
            'container_id' => $containerRack->container_id,
            'storage_area' => Warehouse::AREA_RACK,
            'put_on_at' => '2023-09-09',
            'box_id' => $boxRack->id,
        ]));
        $batchRack2 = factory(WarehouseStorageBoxCommodity::class)->create(array_merge($commonBatchData, [
            'count' => 100,
            'mounted_count' => 100,
            'container_id' => $containerRack->container_id,
            'storage_area' => Warehouse::AREA_RACK,
            'put_on_at' => '2023-10-10',
            'box_id' => $boxRack->id,
        ]));
        $batchStack = factory(WarehouseStorageBoxCommodity::class)->create(array_merge($commonBatchData, [
            'count' => 200,
            'mounted_count' => 200,
            'container_id' => $containerStack->container_id,
            'storage_area' => Warehouse::AREA_STACK,
            'put_on_at' => '2023-08-08',
            'box_id' => $boxStack->id,
        ]));
        $containerRack->take_batch_id = $batchRack1->id;
        $containerRack->take_batch_time = $batchRack1->put_on_at;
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

        $this->adminSignIn()->get(route("admin.storage-task.commodity-transfer-search", [
            'barCode' => $commodity->barCode,
        ]));

        list($taskId,) = $this->transferRack($commodity, $containerRack, WarehouseStorageTask::SOURCE_COMMODITY_CROSS_AREA_TRANSFER, 150);

        // 保存在 log->meta 中的 from_container_id ，应当是流通区储位
        $this->assertEquals(WarehouseStorageTask::find($taskId)->log->meta['from_container_id'], $containerRack->id);

        $task = WarehouseStorageTask::find($taskId);
        $backlogs = $task->backLogs();
        // 断言应该是后进先出，也就是 10-10 的批次先出100, 09-09 的批次出 50
        foreach ($backlogs as $backlog) {
            if ($backlog->batch_id == $batchRack1->id) {
                $this->assertEquals($backlog->count, 50);
            } else {
                $this->assertEquals($backlog->count, 100);
            }
        }
        // 假设这时候，发起一个密集区转移，此时应当会报错，需要先完成之前的跨区转移
        $response = $this->adminSignIn()->post(route("admin.storage-task.commodity-transfer-create", [
            'commodity_id' => $commodity->id,
            'storage_area' => Warehouse::AREA_STACK,
            'container_id' => $containerStack->container_id,
            'source_type' => WarehouseStorageTask::SOURCE_COMMODITY_CROSS_AREA_TRANSFER,
            'count' => 100,
        ]));
        $response->assertStatus(422);

        $this->finishTransferBetweenRackAndStack($taskId, $containerRack, WarehouseStorage::where([
            'commodity_id' => null,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK
        ])->first(), 50, 150, null);

        // 再来一次，把剩下的50个库存都转了，且修改发货区域为密集区
        list($taskId,) = $this->transferRack($commodity, $containerRack, WarehouseStorageTask::SOURCE_COMMODITY_CROSS_AREA_TRANSFER, 50);
        $this->finishTransferBetweenRackAndStack($taskId, $containerRack, WarehouseStorage::where([
            'commodity_id' => null,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK
        ])->first(), 0, 50, Warehouse::AREA_STACK);
        // 断言发货区域已经变成了密集区
        $this->assertEquals(Commodity::getOutboundAreaStatic($commodity->id, 1), Warehouse::AREA_STACK);


        // 再来一次，把密集区转移回流通区
        $taskId = $this->transferStack($commodity, $containerStack, WarehouseStorageTask::SOURCE_COMMODITY_CROSS_AREA_TRANSFER, 10);
        $this->finishTransferBetweenRackAndStack($taskId, $containerStack, WarehouseStorage::where([
            'commodity_id' => null,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
        ])->first(), 190, 10, Warehouse::AREA_RACK);

        // 断言发货区域已经变成了流通区
        $this->assertEquals(Commodity::getOutboundAreaStatic($commodity->id, 1), Warehouse::AREA_RACK);
    }

    public function finishTransferBetweenRackAndStack($taskId, $fromContainer, $targetContainer, $fromCount, $targetCount, $orderArea = null)
    {
        $response = $this->adminSignIn()->post(route("admin.storage-task.commodity-transfer-finish", [
            'id' => $taskId,
            'storage_area' => $targetContainer->storage_area,
            'warehouse_id' => 1,
            'container_id' => $targetContainer->container_id,
            'order_area' => $orderArea
        ]));
        $response->assertOk();
        $commodityId = $fromContainer->commodity_id;
        $fromContainer->refresh();
        $targetContainer->refresh();
        // 断言： 1. 断言原储位和目标储位的库存数量
        $this->assertEquals($fromContainer->total_mounted_count, $fromCount);
        $this->assertEquals($targetContainer->total_mounted_count, $targetCount);
        $this->assertEquals($targetContainer->commodity_id, $commodityId);

        // 断言： 3. 任务状态为已完成
        $task = WarehouseStorageTask::find($taskId);
        $this->assertEquals($task->status, WarehouseStorageTask::STATUS_FINISHED);

        // 断言4：有写入条转移记录
        $transferLogs = WarehouseStorageTransferLogs::where([
            'source_id' => $taskId,
        ])->get();
        foreach ($transferLogs as $transferLog) {
            $this->assertEquals($transferLog->from_warehouses_storages_id, $fromContainer->id);
            $this->assertEquals($transferLog->to_warehouses_storages_id, $targetContainer->id);
        }
    }

    /**
     * @return array
     */
    public function prepareCanSupplyContainer(): array
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $containerRack = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 100,
            'release_at' => null,
            'container_id' => mt_rand(73000, 83000),
        ]);
        $containerStack = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'maxcount' => 100,
            'release_at' => null,
            'container_id' => mt_rand(73000, 83000),
        ]);
        $boxStack = factory(WarehouseStorageBox::class)->create([
            'container_id' => $containerStack->id,
        ]);
        $batchStack = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $containerStack->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_STACK,
            'box_id' => $boxStack->id,
        ]);
        $containerStack->take_batch_id = $batchStack->id;
        $containerStack->take_batch_time = $batchStack->put_on_at;
        $containerStack->save();
        return array($commodity, $containerRack);
    }
}
// @codingStandardsIgnoreEnd