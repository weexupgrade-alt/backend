<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\BackendTask;
use App\Commodity;
use App\Jobs\Kafka\AdminBatchOutboundOrderPrintLabels;
use App\Models\HybridPickingOrderJob;
use App\Models\HybridPickingOrderJobTask;
use App\Models\RobotOrderJob;
use App\Models\RobotOrderJobTask;
use App\Models\WarehouseStorageCommodityBacklog;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\OutboundOrderPickingBatch;
use App\Services\Business\BackendTask\BTaskAdminBatchOutboundOrderPrintLabels;
use App\User;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Cache;
use App\Jobs\Kafka\OutboundOrderLabelWatermark;
use Mockery\MockInterface;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/BatchOutboundOrdersController.php
 */
// @codingStandardsIgnoreStart
class BatchOutboundOrdersControllerTest extends FeatureTestCase
{

    public function setUp(): void
    {
        parent::setUp();
        $user = User::query()->first();
        $user->balance = 100;
        $user->save();
        $this->user = $user;
        $this->mockUserPanel($user->getAttributes());
    }

    /**
     * @return void
     */
    public function testPrintLabels()
    {
        Queue::fake();
        putenv("KAFKA_ENABLE=true");

        $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([]);
        $outboundOrder = factory(OutboundOrder::class)->create([
            'batch_id' => $batchOutboundOrder->id,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $outboundOrder->id,
        ]);
        $orderItem = factory(OrderItem::class)->create([
            'orderable_id' => $outboundOrder->id,
        ]);
        $outboundOrder->label_image_url = 'http://baidu.com/label-of-pdfs';
        $outboundOrder->save();

        $this->mock('zfiles_service', function (MockInterface $mock) {
            $mock->shouldReceive('batchPrintLabels')->withAnyArgs()->andReturn('http://baidu.com/label-of-pdfs');
        });

        $bodyList = array(
            0 =>
                array(
                    'ids' =>
                        array(
                            0 => $batchOutboundOrder->id,
                        ),
                    'language' => 'zh_CN',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/batch-outbound-orders/print-labels
             * method = GET
             * body = [{"ids":["487618848040816640"],"token":"eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOi8vMTcyLjMxLjM2LjE5L2FkbWluL2xvZ2luIiwiaWF0IjoxNjgxNTY0MDgwLCJleHAiOjE2ODE2NTA0ODAsIm5iZiI6MTY4MTU2NDA4MCwianRpIjoid2tybEMwbTZqQmJrWTlWRyIsInN1YiI6IjQ0OTkyMTk5NTM0NjQxNTYxNiIsInBydiI6ImQ0NWY0ZGI2ODhjYjdlY2U5NzI2NWZhZGEwY2NhYmE5YTVjMWI3ZGYifQ.e3dakHR7XXhB3RmAv67BzD9nASi9U6pOx2q4vG-9gcM","language":"zh_CN"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/batch-outbound-orders/print-labels', $body);
            $response->assertStatus(200);

            $body['ids'] = [
                $batchOutboundOrder->id,
                $batchOutboundOrder->id + 1,
            ];
            $response = $this->adminSignIn()->json('GET', 'admin/batch-outbound-orders/print-labels', $body);
            $response->assertStatus(400)
                ->assertJson([
                    'message' => '分拣批次不存在',
                    'code' => 400,
                ]);
        }
    }

    /**
     * @group testPrintLabelsSortIndex
     * @return void
     */
    public function testPrintLabelsSortIndex()
    {
        Queue::fake();
        putenv("KAFKA_ENABLE=true");
        $this->mock('zfiles_service', function (MockInterface $mock) {
            $mock->shouldReceive('batchPrintLabels')->withAnyArgs()->andReturn('http://baidu.com/label-of-pdfs');
        });
        $createBatch = function ($containerId = 0) {
            $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([]);
            $outboundOrder = factory(OutboundOrder::class)->create([
                'batch_id' => $batchOutboundOrder->id,
                'stock_sufficiency' => true,
            ]);
            factory(OrderAddress::class)->create([
                'orderable_id' => $outboundOrder->id,
                'orderable_type' => OutboundOrder::class,
            ]);
            $outboundOrder->label_image_url = 'http://baidu.com/label-of-pdfs';
            $outboundOrder->save();
            $commodity = factory(Commodity::class)->create([
                'user_id' => $this->user->id,
            ]);
            $orderItem = factory(OrderItem::class)->create([
                'orderable_id' => $outboundOrder->id,
                'commodity_id' => $commodity->id,
                'count' => 20,
            ]);
            $this->commodityWarehouseCreateOrUpdate([
                'commodity_id' => $commodity->id,
                'warehouse_id' => $outboundOrder->warehouse->id,
                'storage_area' => Warehouse::AREA_STACK,
            ]);
            $container = factory(WarehouseStorage::class)->create([
                'commodity_id' => $commodity->id,
                'warehouse_id' => $outboundOrder->warehouse->id,
                'release_at' => null,
                'storage_area' => Warehouse::AREA_STACK,
                'type' => null,
            ]);
            if ($containerId > 0) {
                $container->container_id = $containerId;
                $container->save();
            }
            $this->withoutEvents();
            // 如果触发事件，会触发补货，然后会报异常没有可用储位，因为此时 $container 还没设置最老批次
            $batch = WarehouseStorageBoxCommodity::withoutEvents(function () use ($container, $commodity, $outboundOrder) {
                return factory(WarehouseStorageBoxCommodity::class)->create([
                    'count' => 100,
                    'mounted_count' => 100,
                    'user_id' => $outboundOrder->user->id,
                    'commodity_id' => $commodity->id,
                    'container_id' => $container->container_id,
                    'warehouse_id' => $outboundOrder->warehouse->id,
                    'released_at' => null,
                    'storage_area' => Warehouse::AREA_STACK,
                ]);
            });

            $container->take_batch_id = $batch->id;
            $container->take_batch_time = $batch->put_on_at;
            $container->save();

            // 下架方案
            WarehouseStorageCommodityBacklog::generate(
                $commodity->id,
                $outboundOrder->warehouse->id,
                $orderItem->count,
                $outboundOrder->id,
                WarehouseStorageCommodityBacklog::SOURCE_ORDER
            );
            return [$container, $batchOutboundOrder];
        };
        list($container1, $batchOutboundOrder1) = $createBatch(0);
        list($container2, $batchOutboundOrder2) = $createBatch($container1->container_id + 1);
        $ids = [
            $batchOutboundOrder2->id,
            $batchOutboundOrder1->id,
        ];
        $body = array(
            'ids' => $ids,
            'language' => 'zh_CN',
        );
        $response = $this->adminSignIn()->json('GET', 'admin/batch-outbound-orders/print-labels', $body);
        $response->assertStatus(200);
        $taskHash = hash('sha256', BTaskAdminBatchOutboundOrderPrintLabels::TYPE . join('|', $ids));
        $task = BackendTask::query()->whereJsonContains('params', ['taskHash' => $taskHash])->first();
        $orders = OutboundOrder::query()->whereIn('batch_id', $ids)->get();
        $orders = $orders->sortBy(function ($item) {
            return $item->sortIndex;
        }, SORT_NATURAL);
        $orderIds = $orders->map(function ($order) {
            return $order->orderId;
        })->flatten()->all();
        //断言消息和使用sortIndex 排序结果相同
        Queue::assertPushed(function (AdminBatchOutboundOrderPrintLabels $job) use ($orderIds) {
            return $job->data['orderIds'] == $orderIds;
        });
    }

    public function testFinish()
    {
        $bodyList = array(
            0 =>
                array(),
        );
        $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([
            'state' => OutboundOrderPickingBatch::STATE_SORTING,
        ]);
        foreach ($bodyList as $body) {
            /**
             * url = /admin/batch-outbound-orders/483572253909454848/finish
             * method = PATCH
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('PATCH', 'admin/batch-outbound-orders/' . $batchOutboundOrder->id . '/finish', $body);
            $response->assertStatus(200);

            // 拣货批次不存在
            $response = $this->adminSignIn()->json('PATCH', 'admin/batch-outbound-orders/' . $batchOutboundOrder->id + 1 . '/finish', $body);
            $response->assertStatus(400)
                ->assertJson([
                    'message' => '拣货批次不存在',
                    'code' => 400,
                ]);
        }
    }

    /**
     * 机器人拣货且有未完成的拣货作业
     * @test
     * @group feature/http
     */
    public function testFinishSortWithRobotNotComplete()
    {
        $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([
            'state' => OutboundOrderPickingBatch::STATE_SORTING,
            'sort_with' => OutboundOrderPickingBatch::SORT_WITH_ROBOT,
            'robot_completed' => false,
        ]);

        // 构造进行中的拣货作业
        \factory(RobotOrderJob::class)->create([
            'batch_id' => $batchOutboundOrder->id,
            'state' => RobotOrderJob::STATE_PROCESSING,
        ]);

        /**
         * url = /admin/batch-outbound-orders/483572253909454848/finish
         * method = PATCH
         * body = [[]]
         */
        $response = $this->adminSignIn()->json('PATCH', 'admin/batch-outbound-orders/' . $batchOutboundOrder->id . '/finish');
        $response->assertStatus(400);
        $response->assertExactJson([
            'message' => '拣货类型为机器人且有未完成的作业，不能完成批次',
            'code' => 400,
        ]);
    }

    /**
     * 完成批次 - 机器人拣货且有失败、取消、被拒绝的作业
     * @test
     * @group feature/http
     */
    public function testFinishSortWithFailedRobotOrderJob()
    {
        $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([
            'state' => OutboundOrderPickingBatch::STATE_SORTING,
            'sort_with' => OutboundOrderPickingBatch::SORT_WITH_ROBOT,
            'robot_completed' => false,
        ]);

        // 构造失败的拣货作业
        $this->mockRobotOrderJob($batchOutboundOrder->id, RobotOrderJob::STATE_CANCELED);
        $this->mockRobotOrderJob($batchOutboundOrder->id, RobotOrderJob::STATE_FAILED);
        $this->mockRobotOrderJob($batchOutboundOrder->id, RobotOrderJob::STATE_REJECT);
        $this->mockRobotOrderJob($batchOutboundOrder->id, RobotOrderJob::STATE_COMPLETED);

        /**
         * url = /admin/batch-outbound-orders/483572253909454848/finish
         * method = PATCH
         * body = [[]]
         */
        $response = $this->adminSignIn()->json('PATCH', 'admin/batch-outbound-orders/' . $batchOutboundOrder->id . '/finish');
        $response->assertStatus(200);
    }

    public function testCancel()
    {
        $bodyList = array(
            0 =>
                array(),
        );
        $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([
            'state' => OutboundOrderPickingBatch::STATE_SORTING,
            'robot_job_created' => false
        ]);
        $outboundOrder = factory(OutboundOrder::class)->create([
            'batch_id' => $batchOutboundOrder->id,
        ]);
        $outboundOrder->state = OutboundOrder::STATE_SORTING;
        $outboundOrder->save();

        foreach ($bodyList as $body) {
            /**
             * url = /admin/batch-outbound-orders/484358855107678208/cancel
             * method = PATCH
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('PATCH', 'admin/batch-outbound-orders/' . $batchOutboundOrder->id . '/cancel', $body);
            $response->assertStatus(200);
            $batchOutboundOrder->refresh();
            $this->assertNotNull($batchOutboundOrder->deleted_at);

            // 拣货批次不存在
            $response = $this->adminSignIn()->json('PATCH', 'admin/batch-outbound-orders/' . $batchOutboundOrder->id . '/cancel', $body);
            $response->assertStatus(400)
                ->assertJson([
                    'message' => '拣货批次不存在',
                    'code' => 400,
                ]);

            // 批次不是分拣中状态
            $batchOutboundOrder->deleted_at = null;
            $batchOutboundOrder->state = OutboundOrderPickingBatch::STATE_SORTED;
            $batchOutboundOrder->save();
            $response = $this->adminSignIn()->json('PATCH', 'admin/batch-outbound-orders/' . $batchOutboundOrder->id . '/cancel', $body);
            $response->assertStatus(400)
                ->assertJson([
                    'message' => '拣货批次不是「分拣中状态」不支持取消',
                    'code' => 400,
                ]);
        }
    }

    public function testPrintPickList()
    {
        $bodyList = array(
            0 =>
                array(
                    'language' => 'zh_CN',
                ),
        );
        $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([]);
        $outboundOrder = factory(OutboundOrder::class)->create([
            'batch_id' => $batchOutboundOrder->id,
        ]);
        $orderItem = factory(OrderItem::class)->create([
            'orderable_id' => $outboundOrder->id,
        ]);
        foreach ($bodyList as $body) {
            /**
             * url = /admin/batch-outbound-orders/485112878605668352/print-pick-list
             * method = GET
             * body = [{"token":"eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOi8vMTcyLjMxLjM2LjE5L2FkbWluL2xvZ2luIiwiaWF0IjoxNjgwODgxMjA1LCJleHAiOjE2ODA5Njc2MDUsIm5iZiI6MTY4MDg4MTIwNSwianRpIjoiTllYUFhFUkVDNE0xN1N6OSIsInN1YiI6IjQ1IiwicHJ2IjoiZDQ1ZjRkYjY4OGNiN2VjZTk3MjY1ZmFkYTBjY2FiYTlhNWMxYjdkZiJ9.lxlcgNQexGhU8hXumquGKkgJM_irf4Sxp9su2FCeijA","language":"zh_CN"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/batch-outbound-orders/' . $batchOutboundOrder->id . '/print-pick-list', $body);
            $response->assertStatus(200);
        }
    }

    public function testIndex()
    {
        $bodyList = array(
            0 =>
                array(
                    'state' => 'sorting',
                    'perPage' => '50',
                    'page' => '1',
                ),
            1 =>
                array(
                    'queryState' => 'sorted',
                    'state' => 'sorted',
                    'perPage' => '50',
                    'page' => '1',
                ),
            2 =>
                array(
                    'sortWith' => 'robot',
                    'sortArea' => 'rack',
                    'robotCompleted' => 0,
                    'robotJobCreated' => 0,
                    'perPage' => '50',
                    'page' => '1',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/batch-outbound-orders
             * method = GET
             * body = [{"state":"sorting","perPage":"50","page":"1"},{"queryState":"sorted","state":"sorted","perPage":"50","page":"1"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/batch-outbound-orders', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * 测试小包待分拣列表页
     */
    public function testOutboundOrderWaitSort()
    {
        $this->withoutExceptionHandling();
        list($commodity, $order) = $this->createOrder();
        $response = $this->adminSignIn()->json('GET', '/admin/batch-outbound-orders/wait_sort', [
            'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER
        ]);
        $response->assertOk();
        $response->assertSee($order->id);
        $this->assertArrayHasKey('status', $response->json('data.data.0.items.0'));
        $this->assertArrayHasKey('area', $response->json('data.data.0.items.0'));
    }

    /**
     * 测试小包待分拣列表页，能够拿取到订单对应下架方案对应的储位信息
     */
    public function testOutboundOrderWaitSort2()
    {
        $this->withoutExceptionHandling();
        list($commodity, $order) = $this->createOrder();
        $response = $this->adminSignIn()->json('GET', '/admin/batch-outbound-orders/wait_sort', [
            'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER
        ]);
        $response->assertOk();
        $content = $response->json();
        $this->assertEquals(2, $content['data']['data'][0]['backlogs'][0]['container']['layer']);
    }

    public function testBulkOutboundOrderWaitSort3()
    {
        $this->withoutExceptionHandling();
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
            'shipping_channel_key' => 'ZIPTO_EXP',
            'warehouse_id' => 1,
            'label_image_url' => '',
            'is_package' => true,
            'stock_sufficiency' => true,
        ]);
        $order->changeState(OutboundOrder::STATE_WAITING_FOR_SORT);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 2,
        ]);
        // 创建订单得下架方案，订单走到分拣这一步，那么必定是有下架方案的
        // 一个下架方案涉及的数据都创建出来
        $container = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'layer' => 2,
            'storage_area' => Warehouse::AREA_RACK,
        ]);

        $backlog = factory(WarehouseStorageCommodityBacklog::class)->create([
            'source_id' => $order['id'],
            'source' => WarehouseStorageCommodityBacklog::SOURCE_ORDER,
            'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
            'container_id' => $container->container_id,
            'commodity_id' => $commodity->id,
            'warehouses_storages_id' => $container->id,
            'count' => 2,
            'storage_area' => $container->storage_area,
        ]);

        $response = $this->adminSignIn()->json('GET', '/admin/batch-outbound-orders/wait_sort', [
            'orderType' => $order->order_type
        ]);
        $response->assertOk();
        $content = $response->json();
        $this->assertEquals(2, $content['data']['data'][0]['backlogs'][0]['container']['layer']);
    }

    public function testBulkOutboundOrderWaitSort4()
    {
        $this->withoutExceptionHandling();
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
            'shipping_channel_key' => 'ZIPTO_EXP',
            'warehouse_id' => 1,
            'label_image_url' => '',
            'is_package' => true,
            'stock_sufficiency' => true,
        ]);
        $order->changeState(OutboundOrder::STATE_WAITING_FOR_SORT);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 2,
        ]);
        // 创建订单得下架方案，订单走到分拣这一步，那么必定是有下架方案的
        // 一个下架方案涉及的数据都创建出来
        $container = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'layer' => 2,
            'storage_area' => Warehouse::AREA_RACK,
        ]);

        $backlog = factory(WarehouseStorageCommodityBacklog::class)->create([
            'source_id' => $order['id'],
            'source' => WarehouseStorageCommodityBacklog::SOURCE_ORDER,
            'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
            'container_id' => $container->container_id,
            'commodity_id' => $commodity->id,
            'warehouses_storages_id' => $container->id,
            'count' => 2,
            'storage_area' => $container->storage_area,
        ]);


        $commodity2 = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $commodity2->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $order2 = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP',
            'warehouse_id' => 1,
            'label_image_url' => '',
            'is_package' => true,
            'stock_sufficiency' => true,
        ]);
        $order2->changeState(OutboundOrder::STATE_WAITING_FOR_SORT);
        factory(OrderItem::class)->create([
            'orderable_id' => $order2['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 2,
        ]);
        // 创建订单得下架方案，订单走到分拣这一步，那么必定是有下架方案的
        // 一个下架方案涉及的数据都创建出来
        $container2 = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'layer' => 1,
            'storage_area' => Warehouse::AREA_RACK,
        ]);

        $backlog = factory(WarehouseStorageCommodityBacklog::class)->create([
            'source_id' => $order2['id'],
            'source' => WarehouseStorageCommodityBacklog::SOURCE_ORDER,
            'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
            'container_id' => $container2->container_id,
            'commodity_id' => $commodity->id,
            'warehouses_storages_id' => $container2->id,
            'count' => 2,
            'storage_area' => $container2->storage_area,
        ]);

        $response = $this->adminSignIn()->json('GET', '/admin/batch-outbound-orders/wait_sort', [
            'orderType' => $order->order_type,
            'layer' => 2,
        ]);
        $response->assertOk();
        $content = $response->json();
        $this->assertCount(1, $content['data']['data']);
        $this->assertEquals(2, $content['data']['data'][0]['backlogs'][0]['container']['layer']);
        //断言 $content['data']['data'][0]['backlogs'][0]里没有transfer_container_id
        $this->assertArrayNotHasKey('transfer_container_id', $content['data']['data'][0]['backlogs'][0]);
        //断言 $content['data']['data'][0]['backlogs'][0]['container']里没有total_mounted_count和can_count
        $this->assertArrayNotHasKey('total_mounted_count', $content['data']['data'][0]['backlogs'][0]['container']);
        $this->assertArrayNotHasKey('can_count', $content['data']['data'][0]['backlogs'][0]['container']);
        //断言 $content['data']['data'][0]['items][0] 里没有transfer_status
        $this->assertArrayNotHasKey('transfer_status', $content['data']['data'][0]['items'][0]);

        $response = $this->adminSignIn()->json('GET', '/admin/batch-outbound-orders/wait_sort', [
            'orderType' => $order->order_type,
            'layer' => 1,
        ]);
        $response->assertOk();
        $content = $response->json();
        $this->assertCount(1, $content['data']['data']);
        $this->assertEquals(1, $content['data']['data'][0]['backlogs'][0]['container']['layer']);
    }

    public function testStoreSeeLayer1()
    {
        $this->withoutExceptionHandling();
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
            'shipping_channel_key' => 'ZIPTO_EXP',
            'warehouse_id' => 1,
            'label_image_url' => '',
            'is_package' => true,
            'stock_sufficiency' => true,
        ]);
        $order->changeState(OutboundOrder::STATE_WAITING_FOR_SORT);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 2,
            'lock_status' => OrderItem::SKU_SUFFINCIENCY,
        ]);
        // 创建订单得下架方案，订单走到分拣这一步，那么必定是有下架方案的
        // 一个下架方案涉及的数据都创建出来
        $container = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'layer' => 2,
            'storage_area' => Warehouse::AREA_RACK,
        ]);

        $backlog = factory(WarehouseStorageCommodityBacklog::class)->create([
            'source_id' => $order['id'],
            'source' => WarehouseStorageCommodityBacklog::SOURCE_ORDER,
            'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
            'container_id' => $container->container_id,
            'commodity_id' => $commodity->id,
            'warehouses_storages_id' => $container->id,
            'count' => 2,
            'storage_area' => $container->storage_area,
        ]);

        // 再来一个订单
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $order2 = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP',
            'warehouse_id' => 1,
            'label_image_url' => '',
            'is_package' => true,
            'stock_sufficiency' => true,
        ]);
        $order2->changeState(OutboundOrder::STATE_WAITING_FOR_SORT);
        factory(OrderItem::class)->create([
            'orderable_id' => $order2['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 2,
            'lock_status' => OrderItem::SKU_SUFFINCIENCY,
        ]);
        // 创建订单得下架方案，订单走到分拣这一步，那么必定是有下架方案的
        // 一个下架方案涉及的数据都创建出来
        $container = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'layer' => 3,
            'storage_area' => Warehouse::AREA_RACK,
        ]);

        $backlog = factory(WarehouseStorageCommodityBacklog::class)->create([
            'source_id' => $order2['id'],
            'source' => WarehouseStorageCommodityBacklog::SOURCE_ORDER,
            'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
            'container_id' => $container->container_id,
            'commodity_id' => $commodity->id,
            'warehouses_storages_id' => $container->id,
            'count' => 2,
            'storage_area' => $container->storage_area,
        ]);

        $response = $this->adminSignIn()->json('POST', 'admin/batch-outbound-orders', [
            'ids' => [
                $order->id,
                $order2->id
            ],
            'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER
        ]);
        $response->assertStatus(200);
        $content = $response->json();
        $this->assertTrue([2, 3] === $content['data']['batch']['layer']);
        $arr1 = Arr::sort($content['data']['batch']['layer']);
        $arr2 = Arr::sort([2, 3]);
        if ($arr1 !== $arr2) {
            $this->fail(
                '数据有误，两者数据比对不一致：' . json_encode($arr1) . ',' . json_encode($arr2)
            );
        }

        // 整理下数据，走个初始化脚本试下
        $pickBatch = OutboundOrderPickingBatch::query()->latest('id')->first();
        $pickBatch->layer = [];
        $pickBatch->save();

        $pickBatch->refresh();
        $this->assertTrue([] === $pickBatch->layer);

        Artisan::call('ones:release:outbound-order-pickng-batch:init-picking-batch-layer --warehouseId=1 --save=1');

        $pickBatch->refresh();
        $this->assertTrue([2, 3] === $content['data']['batch']['layer']);
    }

    public function testStore()
    {
        $ids = [];
        for ($a = 0; $a <= 5; $a++) {
            $outboundOrder = factory(OutboundOrder::class)->create([
                'user_id' => 80000,
                'warehouse_id' => 1,
            ]);
            $outboundOrder->state = OutboundOrder::STATE_WAITING_FOR_SORT;
            $outboundOrder->stock_sufficiency = true;
            $outboundOrder->save();
            $ids[] = $outboundOrder->id;
        }
        $bodyList = array(
            0 =>
                array(
                    'ids' => $ids,
                    'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER,
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/batch-outbound-orders
             * method = POST
             * body = [{"ids":["483487387163430912","482792662320156672","482794169350361088","482792093845164032","482791575127199744","482791156028149760","482792299718381568","482791830560313344","483487566058885120","483487808040865792","483488307267899392","483486772794363904"]}]
             */
            $response = $this->adminSignIn()->json('POST', 'admin/batch-outbound-orders', $body);
            $response->assertStatus(200);

            // sortWith 类型不正确
            $body['sortWith'] = 'xfdsfd';
            $response = $this->adminSignIn()->json('POST', 'admin/batch-outbound-orders', $body);
            $response->assertStatus(400)
                ->assertJson([
                    'message' => '选定的 分拣方式 是无效的',
                    'code' => 400,
                ]);

            // ids为空
            $body['ids'] = [];
            $response = $this->adminSignIn()->json('POST', 'admin/batch-outbound-orders', $body);
            $response->assertStatus(400)
                ->assertJson([
                    'message' => '批次订单 字段必须填写',
                    'code' => 400,
                ]);
        }
    }

    public function testShow()
    {
        $bodyList = array(
            0 =>
                array(),
        );
        $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([]);
        $outboundOrder = factory(OutboundOrder::class)->create();
        $outboundOrder->batch_id = $batchOutboundOrder->id;
        $outboundOrder->save();
        $orderItem = factory(OrderItem::class)->create([
            'orderable_id' => $outboundOrder->id,
        ]);
        foreach ($bodyList as $body) {
            /**
             * url = /admin/batch-outbound-orders/483661526054604800
             * method = GET
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/batch-outbound-orders/' . $batchOutboundOrder->id, $body);
            $response->assertStatus(200);
        }

        // 批次不存在
        $response = $this->adminSignIn()->json('GET', 'admin/batch-outbound-orders/' . 2423423);
        $response->assertStatus(422);
    }

    public function testBulkWaitSort()
    {
        $response = $this->adminSignIn()->json(
            'GET',
            'admin/batch-outbound-orders/wait_sort',
            [
                'orderType' => 'customer_label'
            ]
        );

        $response->assertStatus(200);
    }

    /**
     * 测试大宗待分拣页面筛选项
     */
    public function testBulkWaitSortWithFilter()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);
        $bulkOrder->changeState(OutboundOrder::STATE_WAITING_FOR_SORT);
        $bulkOrder->items()->create([
            'commodity_id' => $commodity->id,
            'count' => 2,
        ]);
        // 测试按照barcode筛选
        $this->adminSignIn()->get(route('admin.batch-outbound-orders.wait-sort', [
            'orderType' => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'barCode' => $commodity->barCode
        ]))->assertOk()->assertSee($bulkOrder->id);

        // 测试按照sku筛选
        $this->adminSignIn()->get(route('admin.batch-outbound-orders.wait-sort', [
            'orderType' => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'barCode' => $commodity->SKU
        ]))->assertOk()->assertSee($bulkOrder->id);

        // 筛选一个不存在的barcode 或者 sku
        $this->adminSignIn()->get(route('admin.batch-outbound-orders.wait-sort', [
            'orderType' => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'barCode' => now()->timestamp
        ]))->assertOk()->assertDontSee($bulkOrder->id);
    }


    /**
     * 测试小包待分拣页面筛选项
     */
    public function testOutboundOrderWaitSortWithFilter()
    {
        list($commodity, $order) = $this->createOrder();
        // 测试按照barcode筛选
        $this->adminSignIn()->json('GET', '/admin/batch-outbound-orders/wait_sort', [
            'barCode' => $commodity->barCode
        ])->assertOk()->assertSee($order->id);

        // 测试按照sku筛选
        $this->adminSignIn()->json('GET', '/admin/batch-outbound-orders/wait_sort', [
            'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'barCode' => $commodity->SKU
        ])->assertOk()->assertSee($order->id);

        $order->sort_area = OutboundOrder::SORT_AREA_RACK;
        $order->save();
        $this->adminSignIn()->json('GET', '/admin/batch-outbound-orders/wait_sort', [
            'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'sortArea' => $order->sort_area
        ])->assertOk()->assertSee($order->id);

        // 筛选一个不存在的barcode 或者 sku
        $this->adminSignIn()->json('GET', '/admin/batch-outbound-orders/wait_sort', [
            'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'barCode' => now()->timestamp
        ])->assertOk()->assertDontSee($order->id);

        // 按照 orderId 筛选
        $this->adminSignIn()->json('GET', '/admin/batch-outbound-orders/wait_sort', [
            'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'queryOrderId' => $order->order_id
        ])->assertOk()->assertSee($order->id);
        $this->adminSignIn()->json('GET', '/admin/batch-outbound-orders/wait_sort', [
            'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'queryOrderId' => now()->timestamp
        ])->assertOk()->assertDontSee($order->id);

        // 按照 客户id 筛选
        $this->adminSignIn()->json('GET', '/admin/batch-outbound-orders/wait_sort', [
            'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'queryUserId' => $order->user_id
        ])->assertOk()->assertSee($order->id);
        $this->adminSignIn()->json('GET', '/admin/batch-outbound-orders/wait_sort', [
            'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'queryUserId' => 88888
        ])->assertOk()->assertDontSee($order->id);

        // 按照 物流渠道 筛选
        $this->adminSignIn()->json('GET', '/admin/batch-outbound-orders/wait_sort', [
            'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'queryShippingChannel' => $order->shipping_channel_key
        ])->assertOk()->assertSee($order->id);
        $this->adminSignIn()->json('GET', '/admin/batch-outbound-orders/wait_sort', [
            'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'queryShippingChannel' => now()->timestamp
        ])->assertOk()->assertDontSee($order->id);

        // 按照是否多单筛选
        // whj-notice: 正常更新了 item_count 之后再打开，先注释
        //        $this->adminSignIn()->json('GET', '/admin/batch-outbound-orders/wait_sort', [
        //            'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER,
        //            'queryIsMultiOrder' => 'true'
        //        ])->assertOk()->assertSee($order->id);
        //        $this->adminSignIn()->json('GET', '/admin/batch-outbound-orders/wait_sort', [
        //            'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER,
        //            'queryIsMultiOrder' => 'false'
        //        ])->assertOk()->assertDontSee($order->id);

        // 按照是否有包材筛选
        $this->adminSignIn()->json('GET', '/admin/batch-outbound-orders/wait_sort', [
            'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'queryHasPackage' => 'true'
        ])->assertOk()->assertSee($order->id);
        $this->adminSignIn()->json('GET', '/admin/batch-outbound-orders/wait_sort', [
            'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'queryHasPackage' => 'false'
        ])->assertOk()->assertDontSee($order->id);

        // 按照是否机器人拣货失败过滤
        $order->pick_failed_at = now();
        $order->save();
        $this->adminSignIn()->json('GET', '/admin/batch-outbound-orders/wait_sort', [
            'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'excludePickFailed' => 'true'
        ])->assertOk()->assertDontSee($order->id);

        // 按照是否混合拣货失败过滤
        $order->pick_failed_at = now();
        $order->save();

        $this->adminSignIn()->json('GET', '/admin/batch-outbound-orders/wait_sort', [
            'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'excludePickFailed' => 'true'
        ])->assertOk()->assertDontSee($order->id);
    }


    /**
     * 测试创建小包分拣批次
     */
    public function testCreateOutboundBatch()
    {
        list($commodity, $order) = $this->createOrder();
        $this->withoutExceptionHandling();
        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $order->warehouse->id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $container = $order->backlogs[0]->container;
        $this->withoutEvents();
        // 如果触发事件，会触发补货，然后会报异常没有可用储位，因为此时 $container 还没设置最老批次
        $batch = WarehouseStorageBoxCommodity::withoutEvents(function () use ($container, $commodity, $order) {
            return factory(WarehouseStorageBoxCommodity::class)->create([
                'count' => 100,
                'mounted_count' => 100,
                'user_id' => $order->user->id,
                'commodity_id' => $commodity->id,
                'container_id' => $container->container_id,
                'warehouse_id' => $order->warehouse->id,
                'released_at' => null,
                'storage_area' => Warehouse::AREA_RACK,
            ]);
        });

        $container->take_batch_id = $batch->id;
        $container->take_batch_time = $batch->put_on_at;
        $container->save();
        $order->tryLockItems();

        $this->adminSignIn()->post('/admin/batch-outbound-orders', [
            'ids' => [$order->id],
            'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER,
        ])->assertOk();

        // 断言 backlog 记录
        $backlog = $order->backlogs[0];
        $backlog->refresh();
        $backlog->batch_id = $batch->id;
        $backlog->save();

        $this->assertEquals($backlog->count, 2);
        $this->assertEquals($backlog->source_id, $order->id);
        $this->assertEquals($backlog->batch_id, $batch->id);
        $this->assertEquals($backlog->warehouses_storages_id, $container->id);

        $orderBatch = OutboundOrderPickingBatch::first();
        $this->cancelOutboundBatch($orderBatch, $backlog);
    }

    /**
     * @param $orderBatch
     */
    public function cancelOutboundBatch($orderBatch)
    {
        $this->adminSignIn()->patch('/admin/batch-outbound-orders/' . $orderBatch->id . '/cancel')->assertOk();
        // update: 取消批次不再解除下架方案锁定，所以下面的代码失效了
        //  $backlog->refresh();
        //  $this->assertEquals($backlog->status, WarehousesStorageCommoditiesBacklog::STATUS_CANCEL);
    }

    /**
     * @return array
     */
    private function createOrder(): array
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
            'shipping_channel_key' => 'ZIPTO_EXP',
            'warehouse_id' => 1,
            'label_image_url' => '',
            'stock_sufficiency' => true,
            'package_type' => OutboundOrder::PACKAGE_TYPE_BUBBLE,
        ]);
        $order->changeState(OutboundOrder::STATE_WAITING_FOR_SORT);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'lock_status' => OrderItem::SKU_SUFFINCIENCY,
            'count' => 2,
        ]);
        // 创建订单得下架方案，订单走到分拣这一步，那么必定是有下架方案的
        // 一个下架方案涉及的数据都创建出来
        $container = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'layer' => 2,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $commodity->id,
        ]);

        $backlog = factory(WarehouseStorageCommodityBacklog::class)->create([
            'source_id' => $order['id'],
            'source' => WarehouseStorageCommodityBacklog::SOURCE_ORDER,
            'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
            'container_id' => $container->container_id,
            'commodity_id' => $commodity->id,
            'warehouses_storages_id' => $container->id,
            'count' => 2,
            'storage_area' => $container->storage_area,
        ]);
        return array($commodity, $order);
    }

    public function mockRobotOrderJob(int $batchOutboundOrderId, string $jobState)
    {
        // 构造失败的拣货作业
        $order = \factory(OutboundOrder::class)->create([
            'batch_id' => $batchOutboundOrderId,
        ]);
        $order->state = OutboundOrder::STATE_SORTING;
        $order->save();

        $orderJob = \factory(RobotOrderJob::class)->create([
            'batch_id' => $batchOutboundOrderId,
            'state' => $jobState,
        ]);
        \factory(RobotOrderJobTask::class)->create([
            'job_id' => $orderJob->id,
            'orderable_id' => $order->id
        ]);
    }

    /**
     * 已创建机器人拣货作业的批次的取消 - fail
     * @test
     * @group feature/http
     */
    public function testCancelBatchOutboundOrderRobotJobCreatedFail()
    {
        $batchOutboundOrder = \factory(OutboundOrderPickingBatch::class)->create([
            'robot_job_created' => true
        ]);

        \factory(RobotOrderJob::class)->create([
            'batch_id' => $batchOutboundOrder->id,
            'state' => RobotOrderJob::STATE_PROCESSING
        ]);

        $response = $this->adminSignIn()->patch('/admin/batch-outbound-orders/' . $batchOutboundOrder->id . '/cancel');
        $response->assertStatus(400);
        $response->assertExactJson([
            'message' => '该批次已创建机器人拣货作业，且作业未全部取消，不支持撤销',
            'code' => 400,
        ]);
    }

    /**
     * 已创建机器人拣货作业且作业全部删除的批次的取消 - Success
     * @test
     * @group feature/http
     */
    public function testCancelBatchOutboundOrderRobotJobCreatedAndDeletedSuccess()
    {
        $batchOutboundOrder = \factory(OutboundOrderPickingBatch::class)->create([
            'robot_job_created' => true
        ]);

        \factory(RobotOrderJob::class)->create([
            'batch_id' => $batchOutboundOrder->id,
            'state' => RobotOrderJob::STATE_DELETED
        ]);

        $response = $this->adminSignIn()->patch('/admin/batch-outbound-orders/' . $batchOutboundOrder->id . '/cancel');
        $response->assertStatus(200);
    }

    /**
     * 已创建混合拣货作业的批次的取消 - fail
     * @test
     * @group feature/http
     */
    public function testCancelBatchOutboundOrderHybridJobCreatedFail()
    {
        $batchOutboundOrder = \factory(OutboundOrderPickingBatch::class)->create([
            'hybrid_job_created' => true
        ]);

        \factory(HybridPickingOrderJob::class)->create([
            'batch_id' => $batchOutboundOrder->id,
            'state' => HybridPickingOrderJob::STATE_WAITING_FOR_PICKING
        ]);

        $response = $this->adminSignIn()->patch('/admin/batch-outbound-orders/' . $batchOutboundOrder->id . '/cancel');
        $response->assertStatus(400);
        $response->assertExactJson([
            'message' => '该批次已创建混合拣货作业，且作业未全部取消，不支持撤销',
            'code' => 400,
        ]);
    }

    /**
     * 已创建混合拣货作业且作业全部删除的批次的取消 - Success
     * @test
     * @group feature/http
     */
    public function testCancelBatchOutboundOrderHybridJobCreatedAndDeletedSuccess()
    {
        $batchOutboundOrder = \factory(OutboundOrderPickingBatch::class)->create([
            'robot_job_created' => true
        ]);

        $outboundOrder = factory(OutboundOrder::class)->create([
            'batch_id' => $batchOutboundOrder->id
        ]);
        $outboundOrder->state = OutboundOrder::STATE_SORTING;
        $outboundOrder->save();

        \factory(HybridPickingOrderJob::class)->create([
            'batch_id' => $batchOutboundOrder->id,
            'state' => HybridPickingOrderJob::STATE_DELETED
        ]);

        $response = $this->adminSignIn()->patch('/admin/batch-outbound-orders/' . $batchOutboundOrder->id . '/cancel');
        $response->assertStatus(200);

        $outboundOrder->refresh();
        $this->assertNull($outboundOrder->batch_id);

        $batchOutboundOrder->refresh();
        $this->assertNotNull($batchOutboundOrder->deleted_at);
    }

    /**
     * 混合拣货且有未完成的拣货作业
     * @test
     * @group feature/http
     */
    public function testFinishSortWithHybridNotComplete()
    {
        $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([
            'state' => OutboundOrderPickingBatch::STATE_SORTING,
            'sort_with' => OutboundOrderPickingBatch::SORT_WITH_HYBRID,
            'hybrid_completed' => false,
        ]);

        // 构造进行中的拣货作业
        \factory(HybridPickingOrderJob::class)->create([
            'batch_id' => $batchOutboundOrder->id,
            'state' => HybridPickingOrderJob::STATE_PICKING,
        ]);

        $response = $this->adminSignIn()->json('PATCH', 'admin/batch-outbound-orders/' . $batchOutboundOrder->id . '/finish');
        $response->assertStatus(400);
        $response->assertExactJson([
            'message' => '拣货类型为混合拣货且有未完成的作业，不能完成批次',
            'code' => 400,
        ]);

        $batchOutboundOrder->refresh();
        $this->assertEquals($batchOutboundOrder->state, OutboundOrderPickingBatch::STATE_SORTING);
    }

    /**
     * 完成批次 - 混合拣货且有失败、取消、被拒绝的作业
     * @test
     * @group feature/http
     */
    public function testFinishSortWithFailedHybridOrderJob()
    {
        $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([
            'state' => OutboundOrderPickingBatch::STATE_SORTING,
            'sort_with' => OutboundOrderPickingBatch::SORT_WITH_HYBRID,
            'hybrid_completed' => false,
        ]);

        // 构造失败的拣货作业
        $this->mockHybridPickingOrderJob($batchOutboundOrder->id, HybridPickingOrderJob::STATE_CANCELED);
        $this->mockHybridPickingOrderJob($batchOutboundOrder->id, HybridPickingOrderJob::STATE_WAITING_FOR_MANUAL);
        $this->mockHybridPickingOrderJob($batchOutboundOrder->id, HybridPickingOrderJob::STATE_COMPLETED);

        /**
         * url = /admin/batch-outbound-orders/483572253909454848/finish
         * method = PATCH
         * body = [[]]
         */
        $response = $this->adminSignIn()->json('PATCH', 'admin/batch-outbound-orders/' . $batchOutboundOrder->id . '/finish');
        $response->assertStatus(200);

        $batchOutboundOrder->refresh();
        $this->assertEquals($batchOutboundOrder->state, OutboundOrderPickingBatch::STATE_SORTED);
    }

    public function mockHybridPickingOrderJob(int $batchOutboundOrderId, string $jobState)
    {
        // 构造失败的拣货作业
        $order = \factory(OutboundOrder::class)->create([
            'batch_id' => $batchOutboundOrderId,
        ]);
        $order->state = OutboundOrder::STATE_SORTING;
        $order->save();

        $orderJob = \factory(HybridPickingOrderJob::class)->create([
            'batch_id' => $batchOutboundOrderId,
            'state' => $jobState,
        ]);
        \factory(HybridPickingOrderJobTask::class)->create([
            'job_id' => $orderJob->id,
            'orderable_id' => $order->id
        ]);
    }

    /**
     * @test
     * @group feature/unit-demo
     * 测试没有批次ID传入的情况
     */
    public function testPrintLabelsNoId()
    {
        putenv("KAFKA_ENABLE=true");

        $this->adminSignIn()->get(
            route("admin.batch-outbound-orders.print-labels", ['ids' => []])
        )->assertStatus(400)
            ->assertExactJson([
                'message' => 'ids 字段必须填写',
                'code' => 400
            ]);
    }

    /**
     * @test
     * @group feature/unit-demo
     * 测试批次ID不存在的情况
     */
    public function testPrintLabelsNoOrder()
    {
        putenv("KAFKA_ENABLE=true");
        $response = $this->adminSignIn()->get(
            route("admin.batch-outbound-orders.print-labels", [
                'ids' => [123],
            ])
        );
        $response->assertStatus(400);
        $response->assertJson([
            'message' => '分拣批次不存在',
        ]);
    }

    /**
     * @test
     * @group feature/unit-demo
     * 测试批次ID不存在的情况
     */
    public function testPrintLabelsNoImageUrlsFound()
    {
        putenv("KAFKA_ENABLE=true");

        $this->mockUserPanel([]);

        $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([]);
        $outboundOrder = factory(OutboundOrder::class)->create([
            'batch_id' => $batchOutboundOrder->id
        ]);
        $orderItem = factory(OrderItem::class)->create([
            'orderable_id' => $outboundOrder->id,
        ]);

        $this->adminSignIn()->get(
            route("admin.batch-outbound-orders.print-labels", ['ids' => [$batchOutboundOrder->id]])
        )->assertStatus(422)->assertSeeText('no image urls found');
    }


    public function testBulkPrintLabels()
    {
        Queue::fake();
        putenv("KAFKA_ENABLE=true");

        $this->mockUserPanel([]);

        $BulkBatchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([
            'bulk_print_state' => OutboundOrderPickingBatch::BULK_PRINT_SUCCESS,
        ]);

        $bulk = factory(Commodity::class)->create();
        $outboundOrder = factory(OutboundOrder::class)->create([
            'batch_id' => $BulkBatchOutboundOrder->id,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $outboundOrder->id,
        ]);
        $outboundOrder->items()->save(new OrderItem([
            'commodity_id' => $bulk->id,
            'count' => 2,
            'lock_status' => OrderItem::SKU_INSUFFINCIENCY,
        ]));
        $outboundOrder->label_image_url = 'http://baidu.com/label-of-pdfs';
        $outboundOrder->save();

        $response = $this->adminSignIn()->get(
            route("admin.batch-outbound-orders.print-labels", ['ids' => [$BulkBatchOutboundOrder->id]])
        );
        $response->assertStatus(200);

        Queue::assertPushedOn('file-service', AdminBatchOutboundOrderPrintLabels::class);

        $taskHash = hash('sha256', BTaskAdminBatchOutboundOrderPrintLabels::TYPE . join('|', [$BulkBatchOutboundOrder->id]));
        //检查是否存在同批次的后台任务
        $backendTaskQuery = BackendTask::query();
        $backendTaskQuery->whereJsonContains('params', ['taskHash' => $taskHash]);

        $taskCount = $backendTaskQuery->count();
        $task = $backendTaskQuery->first();

        $this->assertEquals(1, $taskCount);
        $this->assertNotNull($task->started_at);

        //测试强制重试
        $task->status = BackendTask::STATUS_ENDED;
        $task->save();

        $this->adminSignIn()->get(
            route("admin.batch-outbound-orders.print-labels", ['ids' => [$BulkBatchOutboundOrder->id], 'retry' => $task->id])
        )->assertStatus(200);

        $backendTaskQuery = BackendTask::query();
        $oldTask = $backendTaskQuery->find($task->id);

        $this->assertNull($oldTask);
    }

    public function testBulkPrintLabelsExists()
    {
        Queue::fake();
        putenv("KAFKA_ENABLE=true");

        $this->mockUserPanel([]);

        $BulkBatchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([
            'bulk_print_state' => OutboundOrderPickingBatch::BULK_PRINT_SUCCESS,
        ]);

        $bulk = factory(Commodity::class)->create();
        $outboundOrder = factory(OutboundOrder::class)->create([
            'batch_id' => $BulkBatchOutboundOrder->id,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $outboundOrder->id,
        ]);
        $outboundOrder->items()->save(new OrderItem([
            'commodity_id' => $bulk->id,
            'count' => 2,
            'lock_status' => OrderItem::SKU_INSUFFINCIENCY,
        ]));
        $outboundOrder->label_image_url = 'http://baidu.com/label-of-pdfs';
        $outboundOrder->save();

        $response = $this->adminSignIn()->get(
            route("admin.batch-outbound-orders.print-labels", ['ids' => [$BulkBatchOutboundOrder->id]])
        );
        $response->assertStatus(200);

        Queue::assertPushedOn('file-service', AdminBatchOutboundOrderPrintLabels::class);

        $taskHash = hash('sha256', BTaskAdminBatchOutboundOrderPrintLabels::TYPE . join('|', [$BulkBatchOutboundOrder->id]));
        //检查是否存在同批次的后台任务
        $backendTaskQuery = BackendTask::query();
        $backendTaskQuery->whereJsonContains('params', ['taskHash' => $taskHash]);
        $taskCount = $backendTaskQuery->count();
        $task = $backendTaskQuery->first();

        $this->assertEquals(1, $taskCount);
        $this->assertNotNull($task->started_at);
        $task->status = BackendTask::STATUS_ENDED;
        $task->save();
        $response = $this->adminSignIn()->get(
            route("admin.batch-outbound-orders.print-labels", ['ids' => [$BulkBatchOutboundOrder->id]])
        );
        $response->assertStatus(200);

        $oldTask = $backendTaskQuery->find($backendTaskQuery->first()->id);
        $this->assertEquals(1, $backendTaskQuery->count());
        $this->assertNotNull($oldTask);
        $response->assertJson([
            'data' => [
                'task' => [
                    'params' => [
                        'taskHash' => $taskHash,
                    ],
                ],
            ],
        ]);
    }


    /**
     * @test
     * @group feature/unit-demo
     * 平台自提 和 代发，可以同时打印
     */
    public function testCanPrintBulkOrderAndOrder()
    {
        $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([
        ]);
        $commodity = factory(Commodity::class)->create();

        $outboundOrder = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'batch_id' => $batchOutboundOrder->id,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $outboundOrder->id,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $outboundOrder->id,
            'commodity_id' => $commodity->id
        ]);
        $BulkBatchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create();
        $outboundOrder->label_image_url = 'http://baidu.com/label-of-pdfs';
        $outboundOrder->save();

        // 创建大宗订单
        $bulkOrder = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'batch_id' => $BulkBatchOutboundOrder->id,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $bulkOrder->id,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $bulkOrder->id,
            'commodity_id' => $commodity->id
        ]);
        $bulkOrder->label_image_url = 'http://baidu.com/label-of-pdfs';
        $bulkOrder->save();
        $response = $this->adminSignIn()->get(
            route(
                "admin.batch-outbound-orders.print-labels",
                ['ids' => [$batchOutboundOrder->id, $BulkBatchOutboundOrder->id]],
            )
        );
        $response->assertStatus(200);
    }

    /**
     * @test
     * @group feature/unit-demo
     * 重复打印标签如果不重试，应该返回已有任务
     */
    public function testTaskExists()
    {
        Queue::fake();
        putenv("KAFKA_ENABLE=true");

        $this->mockUserPanel([]);

        $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create();
        $outboundOrder = factory(OutboundOrder::class)->create([
            'batch_id' => $batchOutboundOrder->id,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $outboundOrder->id,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $outboundOrder->id,
        ]);
        $outboundOrder->label_image_url = 'http://baidu.com/label-of-pdfs';
        $outboundOrder->save();

        $this->adminSignIn()->get(
            route(
                "admin.batch-outbound-orders.print-labels",
                ['ids' => [$batchOutboundOrder->id]],
            )
        )->assertStatus(200);

        Queue::assertPushedOn(
            'file-service',
            AdminBatchOutboundOrderPrintLabels::class,
        );

        $taskHash = hash(
            'sha256',
            BTaskAdminBatchOutboundOrderPrintLabels::TYPE
            . $batchOutboundOrder->id,
        );
        $backendTaskQuery = BackendTask::whereJsonContains(
            'params',
            ['taskHash' => $taskHash],
        );

        $this->assertEquals(1, $backendTaskQuery->count());
        $this->assertNotNull($backendTaskQuery->first()->started_at);

        $backendTaskQuery->update(['status' => BackendTask::STATUS_ENDED]);

        $response = $this->adminSignIn()->get(
            route(
                "admin.batch-outbound-orders.print-labels",
                ['ids' => [$batchOutboundOrder->id]],
            ),
        )->assertStatus(200);

        $oldTask = $backendTaskQuery->find($backendTaskQuery->first()->id);
        $this->assertEquals(1, $backendTaskQuery->count());
        $this->assertNotNull($oldTask);
        $response->assertJson([
            'data' => [
                'task' => [
                    'params' => [
                        'taskHash' => $taskHash,
                    ],
                ],
            ],
        ]);
    }

    /**
     * @test
     * @group feature/unit-demo
     * 测试批次ID不存在的情况
     */
    public function testPrintLabelsQueue()
    {
        Queue::fake();
        putenv("KAFKA_ENABLE=true");

        $this->mockUserPanel([]);

        $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([]);

        $outboundOrder = factory(OutboundOrder::class)->create([
            'batch_id' => $batchOutboundOrder->id,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $outboundOrder->id,
        ]);
        $orderItem = factory(OrderItem::class)->create([
            'orderable_id' => $outboundOrder->id,
        ]);
        $outboundOrder->label_image_url = 'http://baidu.com/label-of-pdfs';
        $outboundOrder->save();

        $this->adminSignIn()->get(
            route("admin.batch-outbound-orders.print-labels", ['ids' => [$batchOutboundOrder->id]])
        )->assertStatus(200);

        Queue::assertPushedOn('file-service', AdminBatchOutboundOrderPrintLabels::class);

        $taskHash = hash('sha256', BTaskAdminBatchOutboundOrderPrintLabels::TYPE . join('|', [$batchOutboundOrder->id]));
        //检查是否存在同批次的后台任务
        $baskendTaskQuery = BackendTask::query();
        $baskendTaskQuery->whereJsonContains('params', ['taskHash' => $taskHash]);

        $taskCount = $baskendTaskQuery->count();
        $task = $baskendTaskQuery->first();

        $this->assertEquals(1, $taskCount);
        $this->assertNotNull($task->started_at);

        //测试强制重试
        $task->status = BackendTask::STATUS_ENDED;
        $task->save();

        $this->adminSignIn()->get(
            route("admin.batch-outbound-orders.print-labels", ['ids' => [$batchOutboundOrder->id], 'retry' => $task->id])
        )->assertStatus(200);

        $baskendTaskQuery = BackendTask::query();
        $oldTask = $baskendTaskQuery->find($task->id);

        $this->assertNull($oldTask);
    }

    public function testConcurrency()
    {
        Queue::fake();
        putenv("KAFKA_ENABLE=true");

        $this->mockUserPanel([]);
        $concurrency = BTaskAdminBatchOutboundOrderPrintLabels::$concurrency;
        for ($i = 0; $i <= $concurrency; $i++) {
            $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([]);
            $outboundOrder = factory(OutboundOrder::class)->create([
                'batch_id' => $batchOutboundOrder->id,
            ]);
            factory(OrderAddress::class)->create([
                'orderable_id' => $outboundOrder->id,
            ]);
            factory(OrderItem::class)->create([
                'orderable_id' => $outboundOrder->id,
            ]);
            $outboundOrder->label_image_url = 'http://baidu.com/label-of-pdfs';
            $outboundOrder->save();
            $response = $this->adminSignIn()->get(
                route("admin.batch-outbound-orders.print-labels", ['ids' => [$batchOutboundOrder->id]])
            );
        }
        $response->assertStatus(200)
            ->assertJson([
                'data' => [
                    'error' => '已有' . $concurrency . '个同类型任务在进行中，已达上限，请稍后再试'
                ]
            ]);
    }

    /**
     * 测试 PAC_SS 订单不能和其它渠道的订单一起创建批次
     */
    public function testPacSsUnique()
    {
        $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([]);

        $userId = 80000;

        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId,
        ]);
        $order1 = factory(OutboundOrder::class)->create([
            'user_id' => $userId,
            'batch_id' => $batchOutboundOrder->id,
            'shipping_channel_key' => 'PAC_SS',
            'warehouse_id' => 1,
        ]);
        $order1->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $order1->stock_sufficiency = true;
        $order1->save();

        factory(OrderItem::class)->create([
            'orderable_id' => $order1->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 2,
            'lock_status' => OrderItem::SKU_SUFFINCIENCY,
        ]);

        $order2 = factory(OutboundOrder::class)->create([
            'user_id' => $userId,
            'batch_id' => $batchOutboundOrder->id,
            'shipping_channel_key' => 'FedEx_GRD_LARGE',
            'warehouse_id' => 1,
        ]);

        $order2->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $order2->stock_sufficiency = true;
        $order2->save();

        factory(OrderItem::class)->create([
            'orderable_id' => $order2->id,
            'orderable_type' => OutboundOrder::class,
            // 'commodity_id' => $commodity['id'],
            'count' => 2,
            'lock_status' => OrderItem::SKU_SUFFINCIENCY,
        ]);

        $this->adminSignIn()->post(
            route(
                "admin.batch-outbound-orders.store",
                [
                    'ids' => [$order1->id, $order2->id],
                    'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER
                ]
            )
        )->assertStatus(422)->assertSeeText('PAC_SS \u6e20\u9053\u4e0d\u80fd\u548c\u5176\u5b83\u6e20\u9053\u8ba2\u5355\u4e00\u8d77\u5206\u62e3');
        // PAC_SS 渠道不能和其它渠道订单一起分拣
    }

    /**
     * 测试多个PAC_SS订单可以一起创建批次
     */
    public function testPacSsMultiple()
    {
        $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([]);

        $userId = 80000;

        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId,
        ]);
        $order1 = factory(OutboundOrder::class)->create([
            'user_id' => $userId,
            'batch_id' => $batchOutboundOrder->id,
            'shipping_channel_key' => 'PAC_SS',
            'warehouse_id' => 1,
        ]);
        $order1->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $order1->stock_sufficiency = true;
        $order1->save();

        factory(OrderItem::class)->create([
            'orderable_id' => $order1->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 2,
            'lock_status' => OrderItem::SKU_SUFFINCIENCY,
        ]);

        $order2 = factory(OutboundOrder::class)->create([
            'user_id' => $userId,
            'batch_id' => $batchOutboundOrder->id,
            'shipping_channel_key' => 'PAC_SS',
            'warehouse_id' => 1,
        ]);

        $order2->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $order2->stock_sufficiency = true;
        $order2->save();

        factory(OrderItem::class)->create([
            'orderable_id' => $order2->id,
            'orderable_type' => OutboundOrder::class,
            // 'commodity_id' => $commodity['id'],
            'count' => 2,
            'lock_status' => OrderItem::SKU_SUFFINCIENCY,
        ]);

        $this->adminSignIn()->post(
            route(
                "admin.batch-outbound-orders.store",
                [
                    'ids' => [$order1->id, $order2->id],
                    'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER
                ]
            )
        )->assertStatus(200);
    }


    /**
     * 测试 ZIPTO_HD_LTL 渠道的订单不能和其它渠道的订单一起创建批次
     */
    public function testZiptoHdLtlUnique()
    {

        $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([]);

        $userId = 80000;

        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId,
        ]);
        $order1 = factory(OutboundOrder::class)->create([
            'user_id' => $userId,
            'batch_id' => $batchOutboundOrder->id,
            'shipping_channel_key' => 'ZIPTO_HD_LTL',
            'warehouse_id' => 1,
        ]);
        $order1->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $order1->stock_sufficiency = true;
        $order1->save();

        factory(OrderItem::class)->create([
            'orderable_id' => $order1->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 2,
            'lock_status' => OrderItem::SKU_SUFFINCIENCY,
        ]);

        $order2 = factory(OutboundOrder::class)->create([
            'user_id' => $userId,
            'batch_id' => $batchOutboundOrder->id,
            'shipping_channel_key' => 'FedEx_GRD_LARGE',
            'warehouse_id' => 1,
        ]);

        $order2->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $order2->stock_sufficiency = true;
        $order2->save();

        factory(OrderItem::class)->create([
            'orderable_id' => $order2->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 2,
            'lock_status' => OrderItem::SKU_SUFFINCIENCY,
        ]);

        $this->adminSignIn()->post(
            route("admin.batch-outbound-orders.store", [
                'ids' => [$order1->id, $order2->id],
                'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER
            ])
        )->assertStatus(422)->assertSeeText('ZIPTO_HD_LTL \u6e20\u9053\u4e0d\u80fd\u548c\u5176\u5b83\u6e20\u9053\u8ba2\u5355\u4e00\u8d77\u5206\u62e3');
        // ZIPTO_HD_LTL 渠道不能和其它渠道订单一起分拣
    }

    /**
     * 测试多个ZIPTO_HD_LTL订单一起创建批次
     */
    public function testZiptoHdLtlMultiple()
    {


        $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([]);

        $userId = 80000;

        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId,
        ]);
        $order1 = factory(OutboundOrder::class)->create([
            'user_id' => $userId,
            'batch_id' => $batchOutboundOrder->id,
            'shipping_channel_key' => 'ZIPTO_HD_LTL',
            'warehouse_id' => 1,
        ]);
        $order1->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $order1->stock_sufficiency = true;
        $order1->save();

        factory(OrderItem::class)->create([
            'orderable_id' => $order1->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 2,
            'lock_status' => OrderItem::SKU_SUFFINCIENCY,
        ]);

        $order2 = factory(OutboundOrder::class)->create([
            'user_id' => $userId,
            'batch_id' => $batchOutboundOrder->id,
            'shipping_channel_key' => 'ZIPTO_HD_LTL',
            'warehouse_id' => 1,
        ]);

        $order2->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $order2->stock_sufficiency = true;
        $order2->save();

        factory(OrderItem::class)->create([
            'orderable_id' => $order2->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 2,
            'lock_status' => OrderItem::SKU_SUFFINCIENCY,
        ]);

        $this->adminSignIn()->post(
            route("admin.batch-outbound-orders.store", [
                'ids' => [$order1->id, $order2->id],
                'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER
            ])
        )->assertStatus(200);
    }


    /**
     * 测试其它渠道可以混合创建分拣批次
     */
    public function testMixOtherChannels()
    {
        $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([]);

        $userId = 80000;

        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId,
        ]);
        $order1 = factory(OutboundOrder::class)->create([
            'user_id' => $userId,
            'batch_id' => $batchOutboundOrder->id,
            'shipping_channel_key' => 'FedEx_GRD_LARGE',
            'warehouse_id' => 1,
        ]);
        $order1->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $order1->stock_sufficiency = true;
        $order1->save();

        factory(OrderItem::class)->create([
            'orderable_id' => $order1->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 2,
            'lock_status' => OrderItem::SKU_SUFFINCIENCY,
        ]);

        $order2 = factory(OutboundOrder::class)->create([
            'user_id' => $userId,
            'batch_id' => $batchOutboundOrder->id,
            'shipping_channel_key' => 'FedEx_GRD',
            'warehouse_id' => 1,
        ]);

        $order2->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $order2->stock_sufficiency = true;
        $order2->save();

        factory(OrderItem::class)->create([
            'orderable_id' => $order2->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 2,
            'lock_status' => OrderItem::SKU_SUFFINCIENCY,
        ]);

        $this->adminSignIn()->post(
            route("admin.batch-outbound-orders.store", [
                'ids' => [$order1->id, $order2->id],
                'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER
            ])
        )->assertStatus(200);
    }


    /**
     * 测试在订单未打水印的情况下，应该无法创建订单，并且会分发一个打水印任务
     */
    public function testCreateBatchWithoutWatermark()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP',
            'warehouse_id' => 1,
            'stock_sufficiency' => true,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id,
        ]);
        $order->label_image_url = "/label-of-images/2023/10/label-image-of-3197-" . $order->orderId; //未打水印
        $order->changeState(OutboundOrder::STATE_WAITING_FOR_SORT);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
            'lock_status' => OrderItem::SKU_SUFFINCIENCY,
        ]);
        \Queue::fake();
        $response = $this->adminSignIn()->post(
            route("admin.batch-outbound-orders.store", [
                'ids' => [$order->id],
                'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER
            ])
        );
        $response->assertStatus(422);
        $this->assertEquals($response->json('message'), "批次创建失败，订单 $order->orderId 正在打水印，请稍后再试");
        // 断言分发了一个打水印的 job
        \Queue::assertPushedOn('file-service', OutboundOrderLabelWatermark::class);

        // 假设是打了水印，则可以创建批次
        $order->label_image_url = "/label-of-pdfs/2023/10/5a88e506-16db-4b72-8666-e79d961e7e5b.pdf";
        $order->save();
        $response = $this->adminSignIn()->post(
            route("admin.batch-outbound-orders.store", [
                'ids' => [$order->id],
                'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER
            ])
        );
        $response->assertStatus(200);
    }

    /**
     * 测试创建批次时频繁发起请求
     */
    public function testTooManyRequests()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP',
            'warehouse_id' => 1,
            'stock_sufficiency' => true,
        ]);
        $lockKey = 'lock:batch_order_creating:' . md5(implode(',', [$order->id]));
        // 模拟所占用
        Cache::lock($lockKey, 10)->get();
        $response = $this->adminSignIn()->post(
            route("admin.batch-outbound-orders.store", [
                'ids' => [$order->id],
                'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER
            ])
        );
        $response->assertStatus(422);
        $this->assertEquals($response->json('message'), "请求过于频繁，请稍后再试");
    }

    /**
     * 测试刷新订单item_count - 异步处理
     * @test
     */
    public function testRefreshItemCountAsync()
    {
        // Mock Artisan::queue 来避免真正调用队列
        Artisan::shouldReceive('queue')
            ->once()
            ->with('update:item-count')
            ->andReturnNull();

        // 创建测试订单
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);

        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'state' => OutboundOrder::STATE_WAITING_FOR_SORT, // 等待分拣状态
            'item_count' => 0, // 初始为0，需要更新
        ]);

        // 创建订单项
        factory(OrderItem::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 2,
        ]);

        // 调用刷新接口
        $response = $this->adminSignIn()->post(
            route('admin.batch-outbound-orders.refresh-item-count')
        );
        $response->assertStatus(200);
    }

}
// @codingStandardsIgnoreEnd
