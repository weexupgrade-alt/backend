<?php

namespace Tests\Feature\Admin;

use App\AdminUser;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\BulkOutboundOrderDeliveryBoxItem;
use App\BulkOutboundOrderDeliveryItem;
use Tests\FeatureTestCase;
use App\Models\RobotToteBin;
use App\Models\RobotOrderJob;
use App\Models\RobotOrderJobPicking;
use App\Models\RobotOrderJobTask;
use App\OutboundOrder;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;

class RobotOrderJobsBulkControllerTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([
            'balance' => 1000,
            'credit' => 1000
        ]);
    }
    /**
     * 废弃
     * 通过商品条码获取对应出库单 - 成功
     * @group Robots
     */
    public function testRobotSearchOutboundOrderSuccess()
    {
        $order = factory(BulkOutboundOrder::class)->create([
            'user_id' => 80000,
            'order_type' => OutboundOrder::TYPE_BILL_TO_THIRD,
        ]);

        $task = factory(RobotOrderJobTask::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => BulkOutboundOrder::class
        ]);

        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $order->id
        ]);
        $box = factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
            'label_image_url' => "label-image-url",
        ]);
        factory(BulkOutboundOrderDeliveryItem::class)->create([
            'commodity_id' => $task->commodity_id,
            'count' => 11,
            'delivery_id' => $delivery->id,
        ]);

        factory(BulkOutboundOrderDeliveryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $task->commodity_id,
            'count' => 11,
        ]);

        factory(BulkOutboundOrderDeliveryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $task->commodity_id,
            'count' => 11,
        ]);

        factory(BulkOutboundOrderDeliveryItem::class)->create([
            'commodity_id' => $task->commodity_id,
            'count' => 11,
            'delivery_id' => $delivery->id,
        ]);

        $job = RobotOrderJob::find($task->job_id);
        $job->single_unit = true;
        $job->save();
        $task->state = RobotOrderJobTask::STATE_SORTED;
        $task->save();
        $order->state = BulkOutboundOrder::STATE_SORTED;
        $order->save();
        $admin = factory(AdminUser::class)->create();
        $response = $this->adminSignIn($admin)->get(
            route("admin.robot.robot-scan-order", ['query' => $task->item_upc]),
        );
        $response->assertStatus(200)->assertSee($order->orderId);

        $data = $response->json('data');
        $this->assertArrayHasKey('items', $data);
        $this->assertArrayHasKey('commodity', $data['items'][0]);
        $this->assertNotNull($data['label_image_url']);

        $newAdmin = factory(AdminUser::class)->create();
        // 不同的人第二次扫描被锁定
        $this->adminSignIn($newAdmin)->get(
            route("admin.robot.robot-scan-order", ['query' => $task->item_upc]),
        )->assertStatus(422)
        ->assertSee($admin->name)
        ->assertSee("\u9501\u5b9a"); // 订单：XXX 已被 XXX 锁定
    }

    /**
     * 废弃
     * 通过料箱格编码获取对应出库单 - 成功返回多个料箱的编码
     * @group Robots
     */
    public function testRobotSearchOutboundOrderReturnMultiLabelSnSuccess()
    {
        $order = factory(BulkOutboundOrder::class)->create([
            'user_id' => 80000,
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);

        $task = factory(RobotOrderJobTask::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => BulkOutboundOrder::class
        ]);

        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $order->id
        ]);
        $box = factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
            'label_image_url' => "label-image-url",
        ]);
        factory(BulkOutboundOrderDeliveryItem::class)->create([
            'commodity_id' => $task->commodity_id,
            'count' => 11,
            'delivery_id' => $delivery->id,
        ]);

        factory(BulkOutboundOrderDeliveryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $task->commodity_id,
            'count' => 11,
        ]);

        factory(BulkOutboundOrderDeliveryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $task->commodity_id,
            'count' => 11,
        ]);

        factory(BulkOutboundOrderDeliveryItem::class)->create([
            'commodity_id' => $task->commodity_id,
            'count' => 11,
            'delivery_id' => $delivery->id,
        ]);

        factory(RobotOrderJobPicking::class)->create([
            'job_id' => $task->job_id,
            'task_id' => $task->id,
            'label_sn' => 'P10001'
        ]);
        factory(RobotOrderJobPicking::class)->create([
            'job_id' => $task->job_id,
            'task_id' => $task->id,
            'label_sn' => 'P10001'
        ]);
        factory(RobotOrderJobPicking::class)->create([
            'job_id' => $task->job_id,
            'task_id' => $task->id,
            'label_sn' => 'P10002'
        ]);
        $job = RobotOrderJob::find($task->job_id);
        $job->single_unit = true;
        $job->save();
        $task->state = RobotOrderJobTask::STATE_SORTED;
        $task->save();
        $order = BulkOutboundOrder::find($task->orderable_id);
        $order->state = BulkOutboundOrder::STATE_SORTED;
        $order->save();
        $response = $this->adminSignIn()->get(
            route("admin.robot.robot-scan-order", ['query' => $task->item_upc]),
        );
        $response->assertStatus(200)->assertJsonFragment(['all_label_sn' => ['P10001','P10002']]); // 返回多个料箱编码，合并重复的

        $data = $response->json('data');
        $this->assertArrayHasKey('items', $data);
        $this->assertArrayHasKey('commodity', $data['items'][0]);
        $this->assertNotNull($data['label_image_url']);
    }
    /**
     * 通过料箱格编码获取对应出库单 - 成功
     * @group Robots
     */
    public function testRobotSearchOutboundOrderWithLabelSnSuccess()
    {
        $order = factory(BulkOutboundOrder::class)->create([
            'user_id' => 80000,
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);
        $task = factory(RobotOrderJobTask::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => BulkOutboundOrder::class
        ]);
        $bin = factory(RobotToteBin::class)->create([
            'label_sn' => 'T001',
        ]);
        factory(RobotOrderJobPicking::class)->create([
            'job_id' => $task->job_id,
            'task_id' => $task->id,
            'bin_id' => $bin->id,
            'label_sn' => $bin->label_sn,
        ]);
        $order = BulkOutboundOrder::find($task->orderable_id);

        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $order->id
        ]);
        $box = factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
            'label_image_url' => "label-image-url",
        ]);
        factory(BulkOutboundOrderDeliveryItem::class)->create([
            'commodity_id' => $task->commodity_id,
            'count' => 11,
            'delivery_id' => $delivery->id,
        ]);

        factory(BulkOutboundOrderDeliveryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $task->commodity_id,
            'count' => 11,
        ]);

        factory(BulkOutboundOrderDeliveryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $task->commodity_id,
            'count' => 11,
        ]);

        factory(BulkOutboundOrderDeliveryItem::class)->create([
            'commodity_id' => $task->commodity_id,
            'count' => 11,
            'delivery_id' => $delivery->id,
        ]);

        $task->state = RobotOrderJobTask::STATE_SORTED;
        $task->save();
        $order->state = BulkOutboundOrder::STATE_SORTED;
        $order->save();
        $response = $this->adminSignIn()->get(
            route("admin.robot.robot-scan-order", ['query' => $bin->label_sn]),
        );

        $response->assertStatus(200)
        ->assertSee($order->orderId)
        ->assertJsonFragment(['count' => 22]); // 合并后的产品数量



        // 第二次扫描仍是同一个订单
        $response = $this->adminSignIn()->get(
            route("admin.robot.robot-scan-order", ['query' => $bin->label_sn]),
        );
        $response->assertStatus(200)
        ->assertSee($order->orderId)
        ->assertJsonFragment(['count' => 22]); // 合并后的产品数量
        $data = $response->json('data');
        $this->assertArrayHasKey('items', $data);
        $this->assertArrayHasKey('commodity', $data['items'][0]);
        $this->assertNotNull($data['label_image_url']);
    }
}
