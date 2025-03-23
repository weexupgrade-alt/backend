<?php

namespace Tests\Unit\Commands;

use App\Console\Commands\MigrateBoxDataToOrderCommand;
use App\Helper;
use App\OutboundOrderDeliveryBox;
use App\OutboundOrder;
use App\PackingMaterial;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\FeatureTestCase;
use Illuminate\Console\OutputStyle;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\ConsoleOutput;

/**
 * 测试箱子数据迁移到订单层的命令
 */
class MigrateBoxDataToOrderCommandTest extends FeatureTestCase
{
    use RefreshDatabase;

    /**
     * @var User
     */
    protected $user;

    /**
     * 测试准备
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $user = User::query()->first();
        if ($user) {
            $user->balance = 100;
            $user->credit = 100;
            $user->save();
            $this->user = $user;
            $this->actingAs($user);
            $this->mockUserPanel($user->getAttributes());
        }
        $this->mockMessageServer();
    }

    /**
     * 设置命令的output属性
     *
     * @param MigrateBoxDataToOrderCommand $command
     * @return void
     */
    private function setCommandOutput(MigrateBoxDataToOrderCommand $command): void
    {
        $reflector = new \ReflectionClass($command);
        $property = $reflector->getProperty('output');
        $property->setAccessible(true);

        // 创建一个新的 OutputStyle 实例
        $output = new OutputStyle(
            new ArrayInput([]),
            new ConsoleOutput()
        );

        $property->setValue($command, $output);
    }

    /**
     * 测试单箱数据迁移
     */
    public function testMigrateSingleBoxData(): void
    {
        // 创建一个第三方类型订单
        $order = factory(OutboundOrder::class)->create([
            'order_type' => $this->faker->randomElement(['bill_to_third', 'customer_label']),
            'package_id' => 0,
            'weight' => null,
            'tracking_no' => null,
            'label_image_url' => null,
            'package_type' => null,
            'meta' => ['some_key' => 'some_value'],
        ]);


        $packing = factory(PackingMaterial::class)->create();

        // 创建单个箱子
        $box = factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $order->id,
            'packing_material_id' => $packing,
            'weight' => 1.5,
            'tracking_no' => 'tracking1',
            'label_image_url' => 'label.jpg',
            'package_type' => 2,
            'meta' => ['box_key' => 'box_value'],
        ]);

        // 创建命令实例并设置output
        $command = new MigrateBoxDataToOrderCommand();
        $this->setCommandOutput($command);

        // 运行命令
        $command->handle();

        // 验证订单数据是否被正确更新
        $updatedOrder = OutboundOrder::find($order->id);


        $this->assertEquals($packing->id, $updatedOrder->package_id, '包材ID字段迁移不正确');
        $this->assertEquals(1.5, $updatedOrder->getRawOriginal('weight'), '重量字段迁移不正确');
        $this->assertEquals('tracking1', $updatedOrder->tracking_no, '跟踪号字段迁移不正确');
        $this->assertEquals("label.jpg", $updatedOrder->getRawOriginal('label_image_url'), '标签图片URL字段迁移不正确');
        $this->assertEquals(2, $updatedOrder->package_type, '包装类型字段迁移不正确');

        // 验证meta字段合并是否正确
        $meta = $updatedOrder->meta;
        $this->assertArrayHasKey('some_key', $meta, '原订单meta信息丢失');
        $this->assertEquals('some_value', $meta['some_key'], '原订单meta信息内容不正确');
        $this->assertArrayHasKey('box_key', $meta, '箱子meta信息未合并到订单');
        $this->assertEquals('box_value', $meta['box_key'], '箱子meta信息内容不正确');
        $this->assertArrayHasKey('original_box_id', $meta, '原箱子ID未记录在meta中');
        $this->assertEquals($box->id, $meta['original_box_id'], '原箱子ID记录不正确');
    }

    /**
     * 测试多箱数据迁移
     */
    public function testMigrateMultiBoxData(): void
    {
        // 创建一个第三方类型订单
        $order = factory(OutboundOrder::class)->create([
            'order_type' =>  $this->faker->randomElement(['customer_label', 'bill_to_third']),
            'package_id' => 0,
            'weight' => null,
            'tracking_no' => null,
            'label_image_url' => null,
            'package_type' => null,
            'meta' => ['original_data' => 'value'],
        ]);

        $packing = factory(PackingMaterial::class)->create();

        // 创建多个箱子
        $box1 = DB::table('outbound_order_boxes')->insertGetId([
            'id' => 1,
            'order_id' => $order->id,
            'packing_material_id' => $packing->id,
            'weight' => 2.5,
            'tracking_no' => 'tracking1',
            'label_image_url' => 'label1.jpg',
            'package_type' => 3,
            'meta' => json_encode(['box1_data' => 'value1']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $box1 = OutboundOrderDeliveryBox::find($box1);

        $box2 = DB::table('outbound_order_boxes')->insertGetId([
            'id' => 2,
            'order_id' => $order->id,
            'packing_material_id' => $packing->id,
            'weight' => 3.5,
            'tracking_no' => 'tracking2',
            'label_image_url' => 'label2.jpg',
            'package_type' => 4,
            'meta' => json_encode(['box2_data' => 'value2']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $box2 = OutboundOrderDeliveryBox::find($box2);

        // 创建命令实例并设置output
        $command = new MigrateBoxDataToOrderCommand();
        $this->setCommandOutput($command);

        // 运行命令
        $command->handle();

        // 验证订单数据是否被正确更新
        $updatedOrder = OutboundOrder::find($order->id);

        // 验证第一个箱子的数据被用于订单字段（除了weight）
        $this->assertEquals($box1->packing_material_id, $updatedOrder->package_id, '第一个箱子的包材ID未迁移到订单');
        $this->assertEquals($box1->tracking_no, $updatedOrder->tracking_no, '第一个箱子的跟踪号未迁移到订单');
        $this->assertEquals($box1->getRawOriginal('label_image_url'), $updatedOrder->getRawOriginal('label_image_url'), '第一个箱子的标签URL未迁移到订单');
        $this->assertEquals($box1->package_type, $updatedOrder->package_type, '第一个箱子的包装类型未迁移到订单');

        // 验证总重量是所有箱子重量的和
        $this->assertEquals(6.0, $updatedOrder->getRawOriginal('weight'), '多箱订单的总重量计算不正确');

        // 验证meta字段是否包含所有箱子信息
        $meta = $updatedOrder->meta;
        $this->assertArrayHasKey('original_data', $meta, '原订单meta信息丢失');
        $this->assertEquals('value', $meta['original_data'], '原订单meta信息内容不正确');

        // 验证multi_box标记
        $this->assertTrue($meta['multi_box'], 'meta中多箱标记不正确');
        $this->assertEquals(2, $meta['box_count'], 'meta中箱子数量不正确');

        // 验证boxes数组包含完整箱子数据
        $this->assertCount(2, $meta['boxes'], 'meta中boxes数组不完整');

        // 检查第一个箱子数据
        $boxData = collect($meta['boxes'])->firstWhere('id', $box1->id);
        $this->assertNotNull($boxData, '找不到第一个箱子的数据');
        $this->assertEquals($box1->packing_material_id, $boxData['packing_material_id'], '箱子包材ID不匹配');
        $this->assertEquals($box1->tracking_no, $boxData['tracking_no'], '箱子跟踪号不匹配');

        // 检查第二个箱子数据
        $boxData = collect($meta['boxes'])->firstWhere('id', $box2->id);
        $this->assertNotNull($boxData, '找不到第二个箱子的数据');
        $this->assertEquals($box2->packing_material_id, $boxData['packing_material_id'], '箱子包材ID不匹配');
        $this->assertEquals($box2->tracking_no, $boxData['tracking_no'], '箱子跟踪号不匹配');
    }
}
