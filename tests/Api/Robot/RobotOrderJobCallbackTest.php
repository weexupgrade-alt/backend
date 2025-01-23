<?php

namespace Tests\Api\Robot;

use App\BulkOutboundOrder;
use App\Commodity;
use App\Models\RobotOrderJob;
use App\Models\RobotOrderJobTask;
use App\Models\RobotUser;
use App\OutboundOrderDelivery;
use App\OutboundOrderDeliveryBox;
use App\OutboundOrderDeliveryItem;
use App\OutboundOrderPickingBatch;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Cache;
use Spatie\ArrayToXml\ArrayToXml;
use Tests\TestCase;
use Tests\Traits\SignIn;
use Tymon\JWTAuth\Facades\JWTAuth;

class RobotOrderJobCallbackTest extends TestCase
{
    use DatabaseTransactions;
    use WithFaker;
    use SignIn;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
        });
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
        $this->seed(TestingSeeder::class);
    }

    public function setHeaders()
    {
        $robotUserId = 'locusServer-1';
        $token = JWTAuth::fromUser(new RobotUser($robotUserId));
        Cache::put("robot_access_token:$robotUserId", $token, Carbon::now()->addHours(8));

        return [
            'HTTP_Authorization' => 'Bearer ' . $token,
            'CONTENT_TYPE' => 'application/xml'
        ];
    }

    /**
     * 测试机器人回调完成大宗拣货任务 - 成功
     * @group Robots/OrderJobs
     */
    public function testRobotOrderJobCompleteSuccess()
    {
        $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([
            'warehouse_id' => 1,
            'state' => OutboundOrderPickingBatch::STATE_SORTING,
            'batchable_type' => BulkOutboundOrder::class,
            'sort_with' => OutboundOrderPickingBatch::SORT_WITH_ROBOT
        ]);
        $bulkCommodity = factory(Commodity::class)->create();
        $bulkOutbound = factory(BulkOutboundOrder::class)->create([
            'user_id' => $bulkCommodity->user_id,
            'shipping_channel_key' => 'ZIPTO_EXP',
            'type' => BulkOutboundOrder::TYPE_BILL_TO_THIRD,
            'order_type' => BulkOutboundOrder::TYPE_BILL_TO_THIRD,
            'warehouse_id' => $batchOutboundOrder->warehouse_id,
            'stock_sufficiency' => true,
            'batch_id' => $batchOutboundOrder->id
        ]);
        $bulkOutbound->changeState(BulkOutboundOrder::STATE_SORTING);
        $delivery = factory(OutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutbound->id
        ]);
        factory(OutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
            'label_image_url' => "label-image-url",
        ]);
        $item = factory(OutboundOrderDeliveryItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
            'delivery_id' => $delivery->id,
        ]);
        // 储位信息
        $storage = factory(WarehouseStorage::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'maxcount' => 100,
            'release_at' => null,
        ]);
        $stackBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $storage->id,
        ]);
        $stackItem = factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $stackBox->id,
            'warehouse_id' => $storage->warehouse_id,
            'storage_area' => $storage->storage_area,
            'container_id' => $storage->container_id,
            'mounted_count' => 1,
        ]);
        $storage->take_batch_id = $stackItem->id;
        $storage->take_batch_time = $stackItem->put_on_at;
        $storage->save();
        // 机器人作业
        $orderJob = factory(RobotOrderJob::class)->create([
            'batch_id' => $batchOutboundOrder->id,
        ]);
        $orderJobTask = factory(RobotOrderJobTask::class)->create([
            'job_id' => $orderJob->id,
            'user_id' => $bulkCommodity->user_id,
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => $bulkOutbound->warehouse_id,
            'orderable_id' => $bulkOutbound->id,
            'orderable_type' => BulkOutboundOrder::class,
            'order_sn' => $bulkOutbound->orderId,
            'container_id' => $storage->container_id,
            'storage_area' => $storage->storage_area,
            'task_qty' => $item->count,
            'item_no' => $bulkCommodity->barCode,
            'item_upc' => $bulkCommodity->SKU,
        ]);
        $orderJobTask->state = RobotOrderJobTask::STATE_SORTED;
        $orderJobTask->save();
        $orderJob->state = RobotOrderJob::STATE_PROCESSING;
        $orderJob->save();

        // 构建回调数据
        $data = [
            'EventType' => 'PICKCOMPLETE',
            'JobId' => $orderJob->id,
            'JobStatus' => 'COMPLETED',
            'JobDate' => Carbon::now()->format('Y-m-d\TH:i:s'),
            'RequestId' => $this->faker->uuid(),
        ];
        $orderJobResultTasks[] = [
            'JobTaskId' => $orderJobTask->id,
            'OrderId' => $orderJobTask->order_sn,
            'OrderLineId' => $orderJobTask->order_line_id,
            'OrderTaskId' => $orderJobTask->order_task_id,
            'CustOwner' => $orderJobTask->cust_owner,
            'SiteId' => $orderJobTask->site_id,
            'TaskStatus' => 'COMPLETED',
            'TaskType' => $orderJobTask->task_type,
            'TaskLocation' => $orderJobTask->task_location,
            'TaskQty' => $orderJobTask->task_qty,
            'ExecQty' => $orderJobTask->task_qty,
            'ExecUser' => 'LOCUS',
            'ExecDate' => \now()->format('Y-m-d\TH:i:s'),
            'ExecRobot' => $orderJob->robot->robot_sn,
            'ItemNo' => $orderJobTask->item_no,
            'ExceptionCode' => '',
            'ExceptionReason' => '',
        ];
        $data['JobTasks']['OrderJobResultTask'] = $orderJobResultTasks;
        $xmlData = ArrayToXml::convert($data, 'OrderJobResult');

        $this->call(
            'POST',
            route('api.robot.orderJobResult'),
            [],
            [],
            [],
            $this->setHeaders(),
            $xmlData
        )->assertStatus(200);
        $this->assertEquals(RobotOrderJob::STATE_SORTED, $orderJob->refresh()->state);
        $this->assertEquals(BulkOutboundOrder::STATE_SORTED, $bulkOutbound->refresh()->currentState());
    }
    /**
     * 测试机器人回调完成大宗拣货任务 - 缺货失败
     * @group Robots/OrderJobs
     */
    public function testRobotOrderJobCompleteFail()
    {
        $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([
            'warehouse_id' => 1,
            'state' => OutboundOrderPickingBatch::STATE_SORTING,
            'batchable_type' => BulkOutboundOrder::class,
            'sort_with' => OutboundOrderPickingBatch::SORT_WITH_ROBOT
        ]);
        $bulkCommodity = factory(Commodity::class)->create();
        $bulkOutbound = factory(BulkOutboundOrder::class)->create([
            'user_id' => $bulkCommodity->user_id,
            'shipping_channel_key' => 'ZIPTO_EXP',
            'type' => BulkOutboundOrder::TYPE_BILL_TO_THIRD,
            'warehouse_id' => $batchOutboundOrder->warehouse_id,
            'stock_sufficiency' => true,
            'batch_id' => $batchOutboundOrder->id
        ]);
        $bulkOutbound->changeState(BulkOutboundOrder::STATE_SORTING);
        $delivery = factory(OutboundOrderDelivery::class)->create([
            'order_id' => $bulkOutbound->id
        ]);
        factory(OutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
            'label_image_url' => "label-image-url",
        ]);
        $item = factory(OutboundOrderDeliveryItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
            'delivery_id' => $delivery->id,
        ]);
        // 储位信息
        $storage = factory(WarehouseStorage::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'maxcount' => 100,
            'release_at' => null,
        ]);
        $stackBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $storage->id,
        ]);
        $stackItem = factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $stackBox->id,
            'warehouse_id' => $storage->warehouse_id,
            'storage_area' => $storage->storage_area,
            'container_id' => $storage->container_id,
            'mounted_count' => 1,
        ]);
        $storage->take_batch_id = $stackItem->id;
        $storage->take_batch_time = $stackItem->put_on_at;
        $storage->save();
        // 机器人作业
        $orderJob = factory(RobotOrderJob::class)->create([
            'batch_id' => $batchOutboundOrder->id,
        ]);
        $orderJobTask = factory(RobotOrderJobTask::class)->create([
            'job_id' => $orderJob->id,
            'user_id' => $bulkCommodity->user_id,
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => $bulkOutbound->warehouse_id,
            'orderable_id' => $bulkOutbound->id,
            'orderable_type' => BulkOutboundOrder::class,
            'order_sn' => $bulkOutbound->orderId,
            'container_id' => $storage->container_id,
            'storage_area' => $storage->storage_area,
            'task_qty' => $item->count,
            'item_no' => $bulkCommodity->barCode,
            'item_upc' => $bulkCommodity->SKU,
        ]);
        $orderJobTask->state = RobotOrderJobTask::STATE_PROCESSING;
        $orderJobTask->save();
        $orderJob->state = RobotOrderJob::STATE_PROCESSING;
        $orderJob->save();

        // 构建回调数据 - 缺货异常
        $data = [
            'EventType' => 'PICK',
            'EventInfo' => '',
            'JobId' => $orderJob->id,
            'JobStatus' => 'COMPLETED',
            'JobDate' => \now()->format('Y-m-d\TH:i:s'),
            'JobStation' => 'LOCUS',
            'ToteId' => $orderJob->label_sn,
            'JobRobot' => $orderJob->robot->robot_sn,
            'JobMethod' => $orderJob->job_method,
            'RequestId' => $this->faker->uuid(),
        ];
        $orderJobResultTasks[] = [
            'JobTaskId' => $orderJobTask->id,
            'OrderId' => $orderJobTask->order_sn,
            'OrderLineId' => $orderJobTask->order_line_id,
            'OrderTaskId' => $orderJobTask->order_task_id,
            'CustOwner' => $orderJobTask->cust_owner,
            'SiteId' => $orderJobTask->site_id,
            'TaskStatus' => 'COMPLETED',
            'TaskType' => $orderJobTask->task_type,
            'TaskLocation' => $orderJobTask->task_location,
            'TaskQty' => $orderJobTask->task_qty,
            'ExecQty' => 0,
            'ExecUser' => 'LOCUS',
            'ExecDate' => \now()->format('Y-m-d\TH:i:s'),
            'ExecRobot' => $orderJob->robot->robot_sn,
            'ItemNo' => $orderJobTask->item_no,
            'ExceptionCode' => 'SHORT',
            'ExceptionReason' => 'MISSING',
            'LotNo' => '',
            'SerialNo' => '',
        ];
        $data['JobTasks']['OrderJobResultTask'] = $orderJobResultTasks;
        $xmlData = ArrayToXml::convert($data, 'OrderJobResult');

        $this->assertNull($bulkOutbound->robot_pick_failed_at);
        $this->call(
            'POST',
            route('api.robot.orderJobResult'),
            [],
            [],
            [],
            $this->setHeaders(),
            $xmlData
        )->assertStatus(200);
        $this->assertEquals(RobotOrderJob::STATE_PROCESSING, $orderJob->refresh()->state);
        $this->assertEquals(RobotOrderJobTask::STATE_FAILED, $orderJobTask->refresh()->state);
        $this->assertEquals(BulkOutboundOrder::STATE_SORTING, $bulkOutbound->refresh()->currentState());
        $this->assertNotNull($bulkOutbound->robot_pick_failed_at);
    }
}
