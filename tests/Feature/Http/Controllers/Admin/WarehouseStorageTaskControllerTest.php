<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Commodity;
use App\CommodityWarehouse;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Models\WarehouseStorageTask;
use App\OrderItem;
use App\OutboundOrder;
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
        $this->withoutExceptionHandling();
    }

    /**
     * @return array
     */
    public function prepare(): array
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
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
        ]);
        factory(WarehousesStorageCommodity::class)->create([
            'count' => 3,
            'mounted_count' => 3,
            'user_id' => $order->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $storageRack->container_id,
            'warehouse_id' => $order->warehouse->id,
            'storage_area' => Warehouse::AREA_RACK,
            'released_at' => null
        ]);
        factory(CommodityWarehouse::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $order->warehouse->id,
            'sorting_count' => 0
        ]);
        $containerStack = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $order->warehouse->id,
            'storage_area' => Warehouse::AREA_STACK,
            'release_at' => null,
        ]);
        $batch = factory(WarehousesStorageCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $order->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $containerStack->container_id,
            'warehouse_id' => $order->warehouse->id,
            'storage_area' => Warehouse::AREA_STACK,
            'released_at' => null
        ]);
        $containerStack->take_batch_id = $batch->id;
        $containerStack->take_batch_time = $batch->put_on_at;
        $containerStack->save();
        return array($order, $orderItem, $storageRack, $containerStack);
    }

    public function testCreateAndFinish()
    {
        list($order, $orderItem, $storageRack, $containerStack) = $this->prepare();

        $response = $this->adminSignIn()->post(
            route("admin.storage-task.create-outbound-transfer"),[
                'order_id' => $order->id,
                'item_id' => $orderItem->id,
            ]
        );
        $response->assertOk();
        $taskId = $response->json()['data']['id'];

        // 再次请求，应该要读到之前的计划
        $responseAgain = $this->adminSignIn()->post(
            route("admin.storage-task.create-outbound-transfer"),[
                'order_id' => $order->id,
                'item_id' => $orderItem->id,
            ]
        );
        $responseAgain->assertOk();
        $this->assertEquals($taskId, $responseAgain->json()['data']['id']);

        // 继续补货完成的验证
        $this->finish($taskId, $storageRack, $containerStack);
    }

    public function finish($transferId, $containerRack, $containerStack)
    {
        $response = $this->adminSignIn()->post(
            route("admin.storage-task.finish", [
                'id' => $transferId
            ])
        );
        $response->assertOk();
        // 流通区库存增加 7个 ，密集区库存减少了7个
        $this->assertEquals($containerStack->refresh()->total_mounted_count, 93);
        $this->assertEquals($containerRack->refresh()->total_mounted_count, 10);
        // 断言存在一条对应的补货任务
        $task = WarehouseStorageTask::first();
        $this->assertEquals($task->status, WarehouseStorageTask::STATUS_FINISHED);
        $this->assertEquals($task->commodity_id, $containerStack->commodity_id);
        $this->assertEquals($task->warehouse_id, $containerStack->warehouse_id);
        $this->assertEquals($task->count, 7);

        // 断言存在一条对应的 backlog
        $backlog = WarehousesStorageCommoditiesBacklog::first();
        $this->assertEquals($backlog->commodity_id, $containerStack->commodity_id);
        $this->assertEquals($backlog->warehouse_id, $containerStack->warehouse_id);
        $this->assertEquals($backlog->count, 7);
    }


    public function testCancel()
    {
        list($order, $orderItem, $storageRack, $containerStack) = $this->prepare();
        $response = $this->adminSignIn()->post(
            route("admin.storage-task.create-outbound-transfer"),[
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
}
