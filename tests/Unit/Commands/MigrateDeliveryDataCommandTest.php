<?php

namespace Tests\Unit\Commands;

use App\Console\Commands\MigrateDeliveryDataCommand;
use App\Models\OutboundOrderDeliveryItemNewBarcode;
use App\OrderAddress;
use App\OrderItem;
use App\BulkOutboundOrder;
use App\OutboundOrder;
use App\OutboundOrderDelivery;
use App\OutboundOrderDeliveryItem;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\FeatureTestCase;

/**
 * 测试 MigrateDeliveryDataCommand
 */
class MigrateDeliveryDataCommandTest extends FeatureTestCase
{
    use RefreshDatabase;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $user = User::query()->first();
        $user->balance = 100;
        $user->credit = 100;
        $user->save();
        $this->user = $user;
        $this->mockUserPanel($user->getAttributes());
        $this->mockMessageServer();
    }


    /**
     * 测试一对一的delivery数据迁移
     */
    public function testMigrateSingleDeliveryData(): void
    {
        // 准备测试数据
        $order = factory(OutboundOrder::class)->create();

        // ship_from 字段可能为空，也可能是一个 JSON 字符串, 随机其中一种情况
        $shipFrom = $this->faker->randomElement([null, ['key' => 'value']]);

        $delivery = factory(OutboundOrderDelivery::class)->create([
            'order_id' => $order->id,
            'shipping_channel_key' => 'new_channel',
            'warehouse_code' => 'new_warehouse',
            'reference_1' => 'ref1',
            'reference_2' => 'ref2',
            'third_part_order_id' => 'third_id',
            'packing_slip_url' => 'slip_url',
            'bill_of_landing' => 'bill123',
            'sub_box_type' => 1,
            'ship_from' => $shipFrom,
            'custom_channel' => 1,
        ]);

        // 运行命令
        $this->artisan('migrate:delivery-data')
            ->assertExitCode(exitCode: 0);

        // 验证数据迁移结果
        $updatedOrder = OutboundOrder::find($order->id);

        // 根据 MigrateDeliveryDataCommand 中定义的字段进行验证
        $fieldsToCheck = [
            'shipping_channel_key' => 'new_channel',
            'warehouse_code' => 'new_warehouse',
            'reference_1' => 'ref1',
            'reference_2' => 'ref2',
            'third_part_order_id' => 'third_id',
            'packing_slip_url' => 'slip_url',
            'bill_of_landing' => 'bill123',
            'sub_box_type' => 1,
            'ship_from' => json_encode(['key' => 'value']),
            'custom_channel' => 1,
        ];

        foreach ($fieldsToCheck as $field => $expectedValue) {
            if (in_array($field, ['ship_from'])) {
                $this->assertEquals(
                    json_decode($expectedValue, true),
                    $updatedOrder->$field,
                    "字段 {$field} 的 JSON 内容不匹配"
                );
            } else {
                var_dump($updatedOrder->getRawOriginal($field), $field);
                $this->assertEquals(
                    $expectedValue,
                    $updatedOrder->getRawOriginal($field),
                    "字段 {$field} 的值不匹配 {$expectedValue} != {$updatedOrder->getRawOriginal($field)}");
            }
        }
    }

    /**
     * 测试一对多的delivery数据迁移
     */
    public function testMigrateMultipleDeliveryData(): void
    {
        // 准备测试数据
        $order = factory(OutboundOrder::class)->create([
            'shipping_channel_key' => 'old_channel',
            'warehouse_code' => null,
            'reference_1' => null,
            'reference_2' => null,
            'third_part_order_id' => null,
            'packing_slip_url' => null,
            'bill_of_landing' => null,
            'sub_box_type' => null,
            'ship_from' => null,
        ]);


        // 创建多个delivery记录
        $delivery1 = factory(OutboundOrderDelivery::class)->create([
            'order_id' => $order->id,
            'shipping_channel_key' => 'channel_1',
            'warehouse_code' => 'warehouse_1',
            'reference_1' => 'ref1_1',
            'reference_2' => 'ref2_1',
            'third_part_order_id' => 'third_id_1',
            'packing_slip_url' => 'slip_url_1',
            'bill_of_landing' => 'bill123_1',
            'sub_box_type' => 1,
            'ship_from' => ['key' => 'value'],
            'custom_channel' => 1,
        ]);

        $delivery2 = factory(OutboundOrderDelivery::class)->create([
            'order_id' => $order->id,
            'shipping_channel_key' => 'channel_2',
            'warehouse_code' => 'warehouse_2',
            'reference_1' => 'ref1_2',
            'reference_2' => 'ref2_2',
            'third_part_order_id' => 'third_id_2',
            'packing_slip_url' => 'slip_url_2',
            'bill_of_landing' => 'bill123_2',
            'sub_box_type' => 1,
            'ship_from' => ['key' => 'value'],
            'custom_channel' => 1,
        ]);

        // 运行命令
        $this->artisan('migrate:delivery-data')
            ->assertExitCode(0);

        // 验证数据迁移结果
        $updatedOrder = OutboundOrder::find($order->id);

        // 验证所有字段都被正确拼接
        $fieldsToCheck = [
            'shipping_channel_key' => 'old_channel,channel_1,channel_2',
            'warehouse_code' => 'warehouse_1,warehouse_2',
            'reference_1' => 'ref1_1,ref1_2',
            'reference_2' => 'ref2_1,ref2_2',
            'third_part_order_id' => 'third_id_1,third_id_2',
            'packing_slip_url' => 'slip_url_1,slip_url_2',
            'bill_of_landing' => 'bill123_1,bill123_2',
            'sub_box_type' => 1,
            'ship_from' => json_encode(['key' => 'value']),
            'custom_channel' => 1,
        ];

        foreach ($fieldsToCheck as $field => $expectedValue) {
            if (in_array($field, ['ship_from'])) {
                $this->assertEquals(
                    json_decode($expectedValue, true),
                    $updatedOrder->$field,
                    "字段 {$field} 的 JSON 内容不匹配"
                );
            } else {
                $this->assertEquals($expectedValue, $updatedOrder->getRawOriginal($field), "字段 {$field} 的值不匹配 {$expectedValue} != {$updatedOrder->$field}");
            }
        }
    }


    /**
     * 测试 updateDeliveryItemsSnowflakeId 方法
     * 验证将 delivery items 的 ID 更新为雪花 ID 的功能
     */
    public function testUpdateDeliveryItemsSnowflakeId(): void
    {

        //创建 delivery
        $delivery = factory(OutboundOrderDelivery::class)->create();

        // 创建测试数据
        $oldId1 = 1;
        $oldId2 = 2;

        $item1 = factory(OutboundOrderDeliveryItem::class)->create([
            'id' => $oldId1,
            'delivery_id' => $delivery->id,
            'count' => 1
        ]);

        $item2 = factory(OutboundOrderDeliveryItem::class)->create([
            'id' => $oldId2,
            'delivery_id' => $delivery->id,
            'count' => 2,
        ]);

        // 创建关联的条码数据
        $barcode1 = factory(OutboundOrderDeliveryItemNewBarcode::class)->create([
            'item_id' => $oldId1,
            'new_barcode' => 'BAR001',
            'count' => 1
        ]);

        $barcode2 = factory(OutboundOrderDeliveryItemNewBarcode::class)->create([
            'item_id' => $oldId2,
            'new_barcode' => 'BAR002',
            'count' => 2
        ]);

        // 运行命令
        $command = new MigrateDeliveryDataCommand();
        $reflector = new \ReflectionClass($command);
        $property = $reflector->getProperty('output');
        $property->setAccessible(true);

        // 创建一个新的 OutputStyle 实例
        $output = new \Illuminate\Console\OutputStyle(
            new \Symfony\Component\Console\Input\ArrayInput([]),
            new \Symfony\Component\Console\Output\ConsoleOutput()
        );

        $property->setValue($command, $output);
        $command->updateDeliveryItemsSnowflakeId();

        // 验证 delivery items 的 ID 已更新为雪花 ID
        $this->assertEquals(0,
            DB::table('outbound_order_delivery_items')->where('id', '<', 1000000000)->count(),
            '仍存在未更新为雪花ID的记录'
        );

        // 验证关联的条码记录也已更新
        $this->assertEquals(0,
            DB::table('outbound_order_item_new_barcodes')
                ->whereIn('item_id', [$oldId1, $oldId2])
                ->count(),
            '条码表中仍存在旧的 item_id'
        );

        $this->assertCount(1, DB::table('outbound_order_delivery_items')->where('id', $barcode1->refresh()->item_id)->get());
        $this->assertCount(1, DB::table('outbound_order_delivery_items')->where('id', $barcode2->refresh()->item_id)->get());
    }

    /**
     * 测试 migrateDeliveryItemsToOutboundItems 方法
     * 验证 delivery items 数据是否正确迁移到 outbound_items 表
     */
    public function testMigrateDeliveryItemsToOutboundItems(): void
    {
        // 创建测试数据
        $order = factory(OutboundOrder::class)->create();
        $delivery = factory(OutboundOrderDelivery::class)->create([
            'order_id' => $order->id
        ]);

        // 创建两个 delivery items
        $deliveryItem1 = factory(OutboundOrderDeliveryItem::class)->create([
            'delivery_id' => $delivery->id,
            'count' => 2,
            'commodity_id' => 1001,
            'new_barcode' => 'TEST001',
            'lock_status' => OrderItem::SKU_SUFFINCIENCY
        ]);

        $deliveryItem2 = factory(OutboundOrderDeliveryItem::class)->create([
            'delivery_id' => $delivery->id,
            'count' => 3,
            'commodity_id' => 1002,
            'new_barcode' => 'TEST002',
            'lock_status' => OrderItem::SKU_INSUFFINCIENCY
        ]);

        // 运行命令
        $command = new MigrateDeliveryDataCommand();
        $reflector = new \ReflectionClass($command);
        $property = $reflector->getProperty('output');
        $property->setAccessible(true);

        // 创建一个新的 OutputStyle 实例
        $output = new \Illuminate\Console\OutputStyle(
            new \Symfony\Component\Console\Input\ArrayInput([]),
            new \Symfony\Component\Console\Output\ConsoleOutput()
        );

        $property->setValue($command, $output);
        $command->migrateDeliveryItemsToOutboundItems();

        // 验证第一条记录
        $item1 = DB::table('order_items')->where('id', $deliveryItem1->id)->first();
        $this->assertNotNull($item1);
        $this->assertEquals($order->id, $item1->orderable_id);
        $this->assertEquals(BulkOutboundOrder::class, $item1->orderable_type);
        $this->assertEquals(2, $item1->count);
        $this->assertEquals(1001, $item1->commodity_id);
        $this->assertEquals('TEST001', $item1->new_barcode);
        $this->assertEquals(OrderItem::SKU_SUFFINCIENCY, $item1->lock_status);

        // 验证第二条记录
        $item2 = DB::table('order_items')->where('id', $deliveryItem2->id)->first();
        $this->assertNotNull($item2);
        $this->assertEquals($order->id, $item2->orderable_id);
        $this->assertEquals(BulkOutboundOrder::class, $item2->orderable_type);
        $this->assertEquals(3, $item2->count);
        $this->assertEquals(1002, $item2->commodity_id);
        $this->assertEquals('TEST002', $item2->new_barcode);
        $this->assertEquals(OrderItem::SKU_INSUFFINCIENCY, $item2->lock_status);
    }

    /**
     * 测试 updateOrderAddress 方法
     * 验证 order_addresses 表中的数据是否正确更新
     */
    public function testUpdateOrderAddress(): void
    {
        // 创建测试数据
        $order = factory(OutboundOrder::class)->create();
        $delivery = factory(OutboundOrderDelivery::class)->create([
            'order_id' => $order->id
        ]);

        // 创建两个地址记录
        $address1 = factory(OrderAddress::class)->create([
            'orderable_id' => $delivery->id,
            'orderable_type' => 'App\OutboundOrderDelivery',
            'country' => 'US',
            'company_name' => 'Company 1',
            'state' => 'CA',
            'city' => 'Los Angeles',
            'street1' => '123 Main St',
            'postal_code' => '90001'
        ]);

        $address2 = factory(OrderAddress::class)->create([
            'orderable_id' => $delivery->id,
            'orderable_type' => 'App\OutboundOrderDelivery',
            'country' => 'US',
            'company_name' => 'Company 2',
            'state' => 'NY',
            'city' => 'New York',
            'street1' => '456 Park Ave',
            'postal_code' => '10001'
        ]);

        // 运行命令
        $command = new MigrateDeliveryDataCommand();
        $reflector = new \ReflectionClass($command);
        $property = $reflector->getProperty('output');
        $property->setAccessible(true);

        // 创建一个新的 OutputStyle 实例
        $output = new \Illuminate\Console\OutputStyle(
            new \Symfony\Component\Console\Input\ArrayInput([]),
            new \Symfony\Component\Console\Output\ConsoleOutput()
        );

        $property->setValue($command, $output);
        $command->updateOrderAddress();

        // 验证地址记录已正确更新
        $updatedAddress1 = DB::table('order_addresses')->find($address1->id);
        $this->assertNotNull($updatedAddress1);
        $this->assertEquals($order->id, $updatedAddress1->orderable_id);
        $this->assertEquals(BulkOutboundOrder::class, $updatedAddress1->orderable_type);

        $updatedAddress2 = DB::table('order_addresses')->find($address2->id);
        $this->assertNotNull($updatedAddress2);
        $this->assertEquals($order->id, $updatedAddress2->orderable_id);
        $this->assertEquals(BulkOutboundOrder::class, $updatedAddress2->orderable_type);

        // 验证原始数据保持不变
        $this->assertEquals('US', $updatedAddress1->country);
        $this->assertEquals('Company 1', $updatedAddress1->company_name);
        $this->assertEquals('CA', $updatedAddress1->state);
        $this->assertEquals('Los Angeles', $updatedAddress1->city);
        $this->assertEquals('123 Main St', $updatedAddress1->street1);
        $this->assertEquals('90001', $updatedAddress1->postal_code);

        $this->assertEquals('US', $updatedAddress2->country);
        $this->assertEquals('Company 2', $updatedAddress2->company_name);
        $this->assertEquals('NY', $updatedAddress2->state);
        $this->assertEquals('New York', $updatedAddress2->city);
        $this->assertEquals('456 Park Ave', $updatedAddress2->street1);
        $this->assertEquals('10001', $updatedAddress2->postal_code);
    }

    /**
     * 测试 updateDeliveryBox 方法
     * 验证 outbound_order_boxes 表中的 delivery_id 是否正确更新为 order_id
     */
    public function testUpdateDeliveryBox(): void
    {
        // 创建测试数据
        $order = factory(OutboundOrder::class)->create();
        $delivery = factory(OutboundOrderDelivery::class)->create([
            'order_id' => $order->id
        ]);

        // 创建两个箱子记录
        $box1 = DB::table('outbound_order_boxes')->insertGetId([
            'id' => 1,
            'delivery_id' => $delivery->id,
        ]);

        $box2 = DB::table('outbound_order_boxes')->insertGetId([
            'id' => 2,
            'delivery_id' => $delivery->id,
        ]);

        // 运行命令
        $command = new MigrateDeliveryDataCommand();
        $reflector = new \ReflectionClass($command);
        $property = $reflector->getProperty('output');
        $property->setAccessible(true);

        // 创建一个新的 OutputStyle 实例
        $output = new \Illuminate\Console\OutputStyle(
            new \Symfony\Component\Console\Input\ArrayInput([]),
            new \Symfony\Component\Console\Output\ConsoleOutput()
        );

        $property->setValue($command, $output);
        $command->updateDeliveryBox();

        // 验证箱子记录已正确更新
        $updatedBox1 = DB::table('outbound_order_boxes')->find($box1);
        $this->assertNotNull($updatedBox1);
        $this->assertEquals($order->id, $updatedBox1->order_id);

        $updatedBox2 = DB::table('outbound_order_boxes')->find($box2);
        $this->assertNotNull($updatedBox2);
        $this->assertEquals($order->id, $updatedBox2->order_id);
    }

}
