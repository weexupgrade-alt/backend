<?php

namespace Tests\old\Unit\Models;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Exceptions\TransferException;
use App\Helper;
use App\InventoryLog;
use App\Jobs\Inventory\AvaiInventoryIncreaseJob;
use App\Jobs\Kafka\OutboundOrderLabelImageToPdf;
use App\Jobs\Kafka\OutboundOrderLabelWatermark;
use App\Models\HybridPickingOrderJob;
use App\Models\HybridPickingOrderJobTask;
use App\Models\RobotOrderJob;
use App\Models\RobotOrderJobTask;
use App\Models\WarehouseStorageCommodityBacklog;
use App\Models\WarehouseStorageTask;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\OutboundOrderBox;
use App\Services\Business\Charge\ChargeItem;
use App\Services\Internal\Notify\Feishu;
use App\ShippingChannel;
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
use Mockery;
use Mockery\MockInterface;
use App\Models\LabelChangeLog;
use App\Services\Internal\Label\LabelService;
use Tests\old\FeatureTestCase;

// @codingStandardsIgnoreStart
class OutboundOrderTest extends FeatureTestCase
{
    use DatabaseTransactions;
    use WithFaker;

    private $user;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $this->mockMessageServer();
        $user = User::query()->first();
        $this->user = $user;
    }


    /**
     * @return void
     */
    public function testGetLabelSuccess()
    {
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => '测试费用',
                ]
            ]);
        });
        $outboundOrder = factory(OutboundOrder::class)->create([
            'id' => 3,
            'warehouse_id' => 1,
        ]);

        $shippingChannel = Mockery::mock(ShippingChannel::class, function (MockInterface $mock) {
            $mock->shouldReceive('getLabel')->once()->andReturn([
                'labelUrl' => $this->faker->word(),
                'trackingNumber' => $this->faker->word(),
            ]);
            $labelInfo = [
                'shipFrom' => [
                    'name' => 'SZSYFSYYXGS-81028',
                    'address1' => '1111 W 35th St',
                    'address2' => 'Unit 101 / Dock 21',
                    'city' => 'Chicago',
                    'state' => 'IL',
                    'country' => 'US',
                    'postalCode' => '60609',
                    'meta' => [
                        'companyName' => 'ZIPTO'
                    ]
                ],
                'shipTo' => [
                    'name' => 'Noah Daniel',
                    'companyName' => '',
                    'address1' => '14028 lemon valley AVE',
                    'address2' => '',
                    'country' => 'US',
                    'city' => 'Eastvale',
                    'state' => 'CA',
                    'postalCode' => '92880',
                    'meta' => []
                ],
                'package' => [
                    'packageId' => 'O8102825110500010',
                    'packageDescription' => 'YF-D071C-075',
                    'packageCount' => 1,
                    'items' => [
                        [
                            'sku' => 'YF-D071C-075',
                            'itemDescription' => 'toy',
                            'unitPrice' => '4.80',
                            'count' => 1
                        ]
                    ],
                    'weight' => [
                        'units' => 'lb',
                        'value' => 1.1
                    ],
                    'dimensions' => [
                        'length' => '9.1',
                        'width' => '4.3',
                        'height' => '3.1',
                        'units' => 'in'
                    ],
                    'meta' => [
                        'reference1' => 'XM33G4N84613'
                    ]
                ],
                'payment' => []
            ];
            $mock->shouldReceive('getLabelInfoForMd5')->andReturn($labelInfo);
        });
        $this->setPrivateValue($outboundOrder, 'api', $shippingChannel);

        $return = $outboundOrder->getLabel();
        $this->assertEquals($return, true);

        $outboundOrder->refresh();
        $this->assertEquals($outboundOrder->label_md5, 'getlabel-73cdf8ebaab04aacb2441f31dbcf9a61-' . $outboundOrder->orderId);

        // 检查 label_change_logs 是否保存
        $this->assertDatabaseHas('label_change_logs', [
            'orderable_id' => $outboundOrder->id,
            'orderable_type' => OutboundOrder::class,
            'change_type' => 'getlabel',
            'label_image_url' => $outboundOrder->getRawOriginal('label_image_url'),
            'label_md5' => $outboundOrder->label_md5,
        ]);
    }

    /**
     * 如果箱子获得 label 异常， 异常应当会抛到订单这层
     */
    public function testGetLabelWhileError()
    {
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => '测试费用',
                ]
            ]);
        });

        $outboundOrder = factory(OutboundOrder::class)->create([
            'id' => 3,
            'warehouse_id' => 1,
            'user_id' =>  $this->user->id,
            'order_type' => OutboundOrder::TYPE_BILL_TO_THIRD,
            'bill_third_party_account' => 'test',
            'bill_third_party_postal_code' => '123456',
            'shipping_channel_key' => "UPS_GRD",
        ]);

        $shippingChannel = Mockery::mock(ShippingChannel::class, function (MockInterface $mock) {
            $mock->shouldReceive('getLabel')->once()->andThrow(new LogicException("server error"));
            $mock->shouldReceive('setBillThirdPartyInApi')->once()->andReturn([]);
            $mock->shouldReceive('getLabelInfoForMd5')->once()->andReturn();
        });
        $this->setPrivateValue($outboundOrder, 'api', $shippingChannel);

        factory(OrderAddress::class)->create([
            'orderable_id' => $outboundOrder->id,
            'orderable_type' => OutboundOrder::class,
        ]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('server error');
        $outboundOrder->getLabel();
    }

    public function testLabelImageToPdfByKafkaReturnFalseWhenIsUserDefinedChannelOrderReturnTrue()
    {
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });

        OutboundOrder::unsetEventDispatcher();

        $outboundOrder = factory(OutboundOrder::class)->create([
            'id' => 3,
            'warehouse_id' => 1,
            'shipping_channel_key' => 'PAC_SS'
        ]);

        $this->assertEquals($outboundOrder->isUserDefinedChannelOrder(), true);

        $this->assertEquals($outboundOrder->labelImageToPdfByKafka('confirm'), false);
    }

    public function testLabelImageToPdfByKafkaReturnFalseWhenSortImageUrlIsNull()
    {
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });

        OutboundOrder::unsetEventDispatcher();

        $outboundOrder = factory(OutboundOrder::class)->create([
            'id' => 4,
            'warehouse_id' => 1,
        ]);

        $this->assertEquals($outboundOrder->sort_image_url, null);

        $this->assertEquals($outboundOrder->labelImageToPdfByKafka('confirm'), false);
    }

    public function testLabelImageToPdfByKafkaQueue()
    {
        \Queue::fake();

        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getChargePackages')->withAnyArgs()->andReturn([]);
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => '测试费用',
                ]
            ]);
            $mock->shouldReceive('getUser')->withAnyArgs()->andReturn([
                'balance' => 10,
                'credit' => 10,
                'wallets' => [],
            ]);
        });

        OutboundOrder::unsetEventDispatcher();

        $outboundOrder = factory(OutboundOrder::class)->create([
            'id' => 5,
            'warehouse_id' => 1,
        ]);
        factory(OrderAddress::class)->create([
            'id' => 1,
            'orderable_id' => $outboundOrder->id,
        ]);

        $outboundOrder->label_image_url = 'http://baidu.com';
        $outboundOrder->label_md5 = '123456';
        $outboundOrder->save();
        $outboundOrder->labelImageToPdfByKafka('confirm');
        \Queue::assertPushedOn('file-service', OutboundOrderLabelImageToPdf::class);
    }

    public function testLabelImageWatermarkSuccess()
    {
        \Queue::fake();
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => '测试费用',
                ]
            ]);
        });

        $outboundOrder = factory(OutboundOrder::class)->create([
            'id' => 6,
            'warehouse_id' => 1,
            'shipping_channel_key' => 'ZIPTO_PS',
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
        ]);

        factory(OrderAddress::class)->create([
            'orderable_id' => $outboundOrder->id
        ]);

        $outboundOrder->label_image_url = '/label-of-images/2023/07/label-image-of-8787-O800502209220097';
        $outboundOrder->save();
        $outboundOrder->labelImageWatermarkByKafka('confirm');
        \Queue::assertPushedOn('file-service', OutboundOrderLabelWatermark::class);

        $this->assertStringContainsString($outboundOrder->orderId, $outboundOrder->label_watermark_md5);
        $this->assertStringContainsString('watermark', $outboundOrder->label_watermark_md5);

        $outboundOrder->order_type = OutboundOrder::TYPE_CUSTOMER_LABEL;
        $outboundOrder->labelImageWatermarkByKafka('confirm');
        \Queue::assertPushedOn('file-service', OutboundOrderLabelWatermark::class);

        $this->assertStringContainsString($outboundOrder->orderId, $outboundOrder->label_watermark_md5);
        $this->assertStringContainsString('watermark', $outboundOrder->label_watermark_md5);
    }

    public function testLabelImageWatermarkIsNull()
    {
        $this->expectExceptionMessage("确认失败，订单未发现label");

        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => '测试费用',
                ]
            ]);
        });

        $outboundOrder = factory(OutboundOrder::class)->create([
            'id' => 6,
            'warehouse_id' => 1,
            'shipping_channel_key' => 'ZIPTO_PS'
        ]);
        $outboundOrder->label_image_url = null;
        $outboundOrder->save();

        $this->assertEquals($outboundOrder->label_image_url, null);
        $this->assertEquals($outboundOrder->labelImageWatermarkByKafka('confirm'), false);
    }

    public function testHumanState()
    {
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => '测试费用',
                ]
            ]);
        });
        $outboundOrder = factory(OutboundOrder::class)->create([
            'id' => 6,
            'warehouse_id' => 1,
            'shipping_channel_key' => 'ZIPTO_PS'
        ]);
        $outboundOrder->state = OutboundOrder::STATE_CONFIRMING;
        $humanState = $outboundOrder->humanState();
        $this->assertEquals(trans('outbound-orders.confirming'), $humanState);
    }

    /**
     * 测试修改渠道
     */
    public function testChangeShippingChannel()
    {

        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });

        $order = factory(OutboundOrder::class)->create([
            'shipping_channel_key' => 'PAC_SS',
        ]);
        factory(\App\OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $shippingChannel = Mockery::mock(ShippingChannel::class, function (MockInterface $mock) {
            $mock->shouldReceive('getLabel')->twice()->andReturn([
                'labelUrl' => $this->faker->word(),
                'trackingNumber' => $this->faker->word(),
            ]);
            $mock->shouldReceive('getLabelInfoForMd5')->times(3)->andReturn();
        });
        $this->setPrivateValue($order, 'api', $shippingChannel);
        $order->runEvent('confirming');

        \Queue::fake();

        $newChannel = 'UPS_GRD';
        $scene = 'change-channel';
        $return = $order->changeShippingChannel($newChannel);

        \Queue::assertPushed(function (OutboundOrderLabelWatermark $job) use ($scene) {
            return $job->data['scene'] === $scene;
        });
    }


    private function factoryOrder($commodity, $warehouseId)
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'PAC_SS',
            'warehouse_id' => $warehouseId,
            'label_image_url' => '',
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 10,
        ]);
        return $order;
    }

    private function factoryContainer($commodity, $warehouseId, $area)
    {
        $container = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $warehouseId,
            'storage_area' => $area,
            'release_at' => null,
            'container_id' => $this->faker->numberBetween(1, 99999),
            'type' => null,
        ]);
        return $container;
    }

    /**
     * @param $count
     * @param $commodity
     * @param $container
     * @param $warehouseId
     * @return \Illuminate\Database\Eloquent\Collection|\Illuminate\Database\Eloquent\Model|mixed
     */
    public function factoryBatch($count, $commodity, $container, $warehouseId, $storageArea, $putOnAt = null): mixed
    {
        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container->id,
        ]);
        $batch = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => $count,
            'mounted_count' => $count,
            'user_id' => $commodity->user_id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => $warehouseId,
            'released_at' => null,
            'put_on_at' => $putOnAt == null ? now() : $putOnAt,
            'storage_area' => $storageArea,
            'box_id' => $box->id,
        ]);
        return $batch;
    }

    /**
     * @param mixed $commodity
     * @param mixed $order
     * @return array
     */
    private function factoryStorage($commodity, $warehouseId, $area, $count): array
    {
        $container = $this->factoryContainer($commodity, $warehouseId, $area);
        $batch = $this->factoryBatch($count, $commodity, $container, $warehouseId, $area);
        factory(WarehouseStorageBox::class)->create([
            'container_id' => $container->id,
        ]);
        factory(WarehouseStorageHistory::class)->create([
            'user_id' => 80000,
            'type' => WarehouseStorage::TYPE_BOX,
            'source' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'container_id' => $container->id,
        ]);
        $container->take_batch_id = $batch->id;
        $container->take_batch_time = $batch->put_on_at;
        $container->save();
        return [$container, $batch];
    }

    /**
     * 流通区库存充足的情况下，订单库存为充足
     */
    public function testOutboundSufficiencyWhenHasStorageInRack()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $warehouseId = 1;
        $order = $this->factoryOrder($commodity, $warehouseId);
        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $order->warehouse->id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $this->factoryStorage($commodity, $warehouseId, Warehouse::AREA_RACK, 10);
        $order->changeState(OutboundOrder::STATE_ACCOUNTING_INVENTORY);
        $order->runEvent('accounting_inventory');
        $order->refresh();
        $this->assertEquals($order->stock_sufficiency, true);
        $this->assertEquals(OutboundOrder::SORT_AREA_RACK, $order->sort_area);
    }

    /**
     * 密集区库存充足的情况下，订单库存为充足
     */
    public function testOutboundSufficiencyWhenHasStorageInStack()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $warehouseId = 1;
        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $warehouseId,
            'storage_area' => Warehouse::AREA_STACK,
        ]);
        $order = $this->factoryOrder($commodity, $warehouseId);
        $this->factoryStorage($commodity, $warehouseId, Warehouse::AREA_STACK, 10);
        $order->changeState(OutboundOrder::STATE_ACCOUNTING_INVENTORY);
        $order->runEvent('accounting_inventory');
        $order->refresh();
        $this->assertEquals($order->stock_sufficiency, true);
        $this->assertEquals(OutboundOrder::SORT_AREA_STACK, $order->sort_area);
    }

    /**
     * 在库存充足的情况下, 从流通区扣减储位
     */
    public function testDeduceInventoryInRack()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $warehouseId = 1;
        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $warehouseId,
            'sorting_count' => 0
        ]);
        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $warehouseId,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $order = $this->factoryOrder($commodity, $warehouseId);
        list($container, $batch) = $this->factoryStorage($commodity, $warehouseId, Warehouse::AREA_RACK, 10);
        $container->take_batch_id = $batch->id;
        $container->take_batch_time = $batch->put_on_at;
        $container->save();
        $order->changeState(OutboundOrder::STATE_SORTED);
        // 生成下架方案
        $this->generateBacklog($order);
        $order->runEvent('deduce_success');
        // 断言批次库存已扣减，批次和储位已经被释放
        $this->assertEquals($batch->refresh()->mounted_count, 0);
        $this->assertNotNull($batch->refresh()->released_at);
        $this->assertNull($container->refresh()->commodity_id);
        // 断言有写入出入库日志
        $this->assertDatabaseHas('warehouse_inventory_logs', [
            'commodity_id' => $commodity->id,
            'warehouse_id' => $warehouseId,
            'deduce_quantity' => 10,
        ]);
    }

    public function testDeduceInventoryInStack()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $warehouseId = 1;
        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $warehouseId,
            'sorting_count' => 0
        ]);
        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $warehouseId,
            'storage_area' => Warehouse::AREA_STACK,
        ]);
        $order = $this->factoryOrder($commodity, $warehouseId);
        list($container, $batch) = $this->factoryStorage($commodity, $warehouseId, Warehouse::AREA_STACK, 10);
        $container->take_batch_id = $batch->id;
        $container->take_batch_time = $batch->put_on_at;
        $container->save();
        // 生成下架方案
        $this->generateBacklog($order);
        $order->changeState(OutboundOrder::STATE_SORTED);
        $order->runEvent('deduce_success');
        // 断言批次库存已扣减，批次和储位已经被释放
        $this->assertEquals($batch->refresh()->mounted_count, 0);
        $this->assertNotNull($batch->refresh()->released_at);
        $this->assertNull($container->refresh()->commodity_id);
        // 断言有写入出入库日志
        $this->assertDatabaseHas('warehouse_inventory_logs', [
            'commodity_id' => $commodity->id,
            'warehouse_id' => $warehouseId,
            'deduce_quantity' => 10,
        ]);
    }

    /**
     * 测试有多个密集区储位出库
     */
    public function testDeduceInventoryInMultiStack()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $warehouseId = 1;
        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $warehouseId,
            'sorting_count' => 0
        ]);
        $order = $this->factoryOrder($commodity, $warehouseId);
        $order->changeState(OutboundOrder::STATE_SORTED);
        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $warehouseId,
            'storage_area' => Warehouse::AREA_STACK,
        ]);
        list($container1, $batch1) = $this->factoryStorage($commodity, $warehouseId, Warehouse::AREA_STACK, 5);
        $batch2 = $this->factoryBatch(3, $commodity, $container1, $warehouseId, Warehouse::AREA_STACK, '2023-08-03');
        list($container2, $batch3) = $this->factoryStorage($commodity, $warehouseId, Warehouse::AREA_STACK, 10);

        $container1->take_batch_id = $batch2->id;
        $container1->take_batch_time = $batch2->put_on_at;
        $container1->save();

        $container2->take_batch_id = $batch3->id;
        $container2->take_batch_time = $batch3->put_on_at;
        $container2->save();

        $this->generateBacklog($order);

        $order->runEvent('deduce_success');
        // 应该 $container1 和其批次都释放了，$batch3 释放了 2 个
        $this->assertEquals($batch1->refresh()->mounted_count, 0);
        $this->assertEquals($batch2->refresh()->mounted_count, 0);
        $this->assertNotNull($batch1->refresh()->released_at);
        $this->assertNotNull($batch2->refresh()->released_at);
        $this->assertNull($container1->refresh()->commodity_id);
        $this->assertEquals($batch3->refresh()->mounted_count, 8);
        $this->assertEquals($batch2->refresh()->commodity_id, $commodity->id);
    }


    /**
     * 测试订单出库的情况
     * 主要验证 backlog 是否符合预期
     */
    public function testOrderOutbound()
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
        ]);
        $container = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $order->warehouse->id,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => mt_rand(76000, 86000),
        ]);
        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container->id,
        ]);
        $batch = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $order->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => $order->warehouse->id,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'box_id' => $box->id,
        ]);
        $container->take_batch_id = $batch->id;
        $container->take_batch_time = $batch->put_on_at;
        $container->save();
        factory(OrderAddress::class)->create([
            'id' => 2,
            'orderable_id' => $order->id,
        ]);

        $order->changeState(OutboundOrder::STATE_WAITING_FOR_SORT);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 2,
        ]);

        // 生成下架方案
        $this->generateBacklog($order);
        $order->changeState(OutboundOrder::STATE_SORTED);
        $order->runEvent('deduce_success');

        $this->assertEquals($batch->refresh()->mounted_count, 98);
        $backlog = WarehouseStorageCommodityBacklog::first();
        $this->assertEquals($backlog->count, 2);
        $this->assertEquals($backlog->source, WarehouseStorageCommodityBacklog::SOURCE_ORDER);
        $this->assertEquals($backlog->source_id, $order->id);
        $this->assertEquals($backlog->status, WarehouseStorageCommodityBacklog::STATUS_CONFIRM);
    }

    /**
     * @param mixed $order
     * @return void
     * @throws \App\Exceptions\InventoryException
     */
    private function generateBacklog(mixed $order): void
    {
        // 生成下架方案
        foreach ($order->items as $item) {
            WarehouseStorageCommodityBacklog::generate(
                $item->commodity->id,
                $order->warehouse_id,
                $item->count,
                $order->id,
                WarehouseStorageCommodityBacklog::SOURCE_ORDER
            );
        }
    }


    /**
     * 断言订单如果被删除，生成的下架方案应当被取消
     */
    public function testTryLockItemsWhileOrderDeleted()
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
            'stock_sufficiency' => false,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
            'lock_status' => OrderItem::SKU_SUFFINCIENCY,
        ]);
        $order->delete();
        $order->stock_sufficiency = true;
        $order->save();

        $container = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $order->warehouse->id,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => mt_rand(92000, 93000),
            'type' => null,
        ]);
        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container->id,
        ]);
        $batch = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $order->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => $order->warehouse->id,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'box_id' => $box->id,
        ]);
        $container->take_batch_id = $batch->id;
        $container->take_batch_time = $batch->put_on_at;
        $container->save();
        $order->tryLockItems();

        $backlog = WarehouseStorageCommodityBacklog::where([
            'source_id' => $order->id,
        ])->first();
        // 此时应当不会生成下架方案
        $this->assertEquals($backlog, null);
    }

    /**
     * 断言订单整体库存不足的情况下
     * 应当无法生成下架方案
     */
    public function testTryLockItemsWithNotSuffiency()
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
            'stock_sufficiency' => false,
        ]);
        $order->tryLockItems();
        $exist = WarehouseStorageCommodityBacklog::where([
            'source_id' => $order->id,
        ])->exists();
        $this->assertEquals($exist, false);
    }

    public function testTryLockItemsWhenSuffiencyOrExistBackLog()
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
        ]);
        $item = factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
            'lock_status' => OrderItem::SKU_SUFFINCIENCY,
        ]);
        $order->tryLockItems();
        // 当 orderItem 为充足，也不会生成下架方案：
        $exist = WarehouseStorageCommodityBacklog::where([
            'source_id' => $order->id,
        ])->exists();
        $this->assertEquals($exist, false);

        $item->lock_status = null;
        $item->save();
        // 测试当已经存在对应的backlog了，也不会重新生成
        $container = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $order->warehouse->id,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => mt_rand(92000, 93000),
        ]);
        $existBacklog = new WarehouseStorageCommodityBacklog([
            'source_id' => $order->id,
            'source' => WarehouseStorageCommodityBacklog::SOURCE_ORDER,
            'commodity_id' => $commodity->id,
            'warehouse_id' => $order->warehouse_id,
            'count' => 1,
            'container_id' => $container->container_id,
            'batch_id' => 1,
            'warehouses_storages_id' => $container->id,
            'is_location_last_storage' => false,
            'put_on_at' => now(),
            'serial_number' => 1,
        ]);
        $existBacklog->save();
        $order->tryLockItems();

        $exist = WarehouseStorageCommodityBacklog::where([
            'source_id' => $order->id,
        ])->where('id', '!=', $existBacklog->id)
            ->exists();
        $this->assertEquals($exist, false);
    }

    /**
     * 断言订单在有商品转移待办任务时，应当抛出 TransferException 异常
     */
    public function testTryLockItemsWhileOrderHasTransferTask()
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
        ]);
        $item = factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);
        // 创建一个商品的转移任务
        factory(WarehouseStorageTask::class)->create([
            'status' => WarehouseStorageTask::STATUS_DRAFT,
            'source_type' => WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER,
            'source_id' => $commodity->id,
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'count' => 1,
            'user_id' => $this->user->id,
        ]);

        $container = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $order->warehouse->id,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => mt_rand(93000, 94000),
            'type' => WarehouseStorage::TYPE_BOX,
        ]);
        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container->id,
        ]);
        $batch = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $order->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => $order->warehouse->id,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'box_id' => $box->id,
        ]);
        $container->take_batch_id = $batch->id;
        $container->take_batch_time = $batch->put_on_at;
        $container->save();

        $order->stock_sufficiency = true;
        $order->save();

        $this->expectException(TransferException::class);
        $order->tryLockItems();
    }


    public function testItemsToDescriptionPackageLabel()
    {
        $outboundOrder = factory(OutboundOrder::class)->create([
            'package_type' => OutboundOrder::PACKAGE_TYPE_BOX,
        ]);
        $this->assertStringContainsString("BOX", $outboundOrder->itemsToDescription());

        $outboundOrder = factory(OutboundOrder::class)->create([
            'package_type' => OutboundOrder::PACKAGE_TYPE_BUBBLE,
        ]);
        $this->assertStringContainsString("PAK-PAD", $outboundOrder->itemsToDescription());

        $outboundOrder = factory(OutboundOrder::class)->create([
            'package_type' => OutboundOrder::PACKAGE_TYPE_PLASTIC,
        ]);
        $this->assertStringContainsString("PAK", $outboundOrder->itemsToDescription());

        $outboundOrder = factory(OutboundOrder::class)->create([
            'package_type' => OutboundOrder::PACKAGE_TYPE_CUSTOM,
        ]);
        $this->assertStringContainsString("PKG", $outboundOrder->itemsToDescription());
    }

    /**
     * 删除小包订单时，取消对应的机器人拣货作业
     */
    public function cancelRobotOrderJobWhenDeleteOutboundOrder($testState)
    {
        $this->mock("robotService", function ($mock) {
            $mock->shouldReceive('orderJob')->withAnyArgs()->andReturn([
                'Code' => 200,
                'Message' => 'JobID 0887660517_KP1016 Successfully sent to Locus',
                'RequestId' => null,
            ]);
        });

        $robotORderJobTask = \factory(RobotOrderJobTask::class)->create();
        $outboundOrder = OutboundOrder::query()
            ->where('id', $robotORderJobTask->orderable_id)
            ->first();
        $outboundOrder->state = OutboundOrder::STATE_SORTING;
        $outboundOrder->save();

        $robotOrderJob = RobotOrderJob::query()
            ->where('id', $robotORderJobTask->job_id)
            ->first();

        $robotOrderJob->deleted_at = null;
        $robotOrderJob->state = $testState;
        $robotOrderJob->save();

        $outboundOrder->delete();
        $robotOrderJob->refresh();

        $this->assertEquals('CANCELING_FROM_' . $testState, $robotOrderJob->state);
    }

    /**
     * 删除小包订单时，取消对应的机器人拣货作业 - 成功
     * @test
     * @group Unit/Models
     */
    public function cancelRobotOrderJobWhenDeleteOutboundOrderSuccess()
    {
        $testStates = [
            RobotOrderJob::STATE_ACCEPT,
            RobotOrderJob::STATE_HOLD,
            RobotOrderJob::STATE_PROCESSING,
        ];

        foreach ($testStates as $testState) {
            $this->cancelRobotOrderJobWhenDeleteOutboundOrder($testState);
        }
    }

    /**
     * 完成分拣时，标记对应机器人任务已分拣 - 成功
     * @group Unit/Models
     */
    public function testMarkRobotOrderJobTaskWhenSortedOutboundOrderSuccess()
    {
        $robotTask = factory(RobotOrderJobTask::class)->create([
            'state' => RobotOrderJobTask::STATE_OUTBOUND
        ]);
        $outboundOrder = OutboundOrder::find($robotTask->orderable_id);
        $this->assertFalse($robotTask->refresh()->order_completed);
        $outboundOrder->markRobotOrderJobTasks();
        $this->assertEquals(RobotOrderJobTask::STATE_COMPLETED, $robotTask->refresh()->state);
        $this->assertEquals(RobotOrderJob::STATE_COMPLETED, $robotTask->job->refresh()->state);
        $this->assertTrue($robotTask->refresh()->order_completed);
    }

    /**
     * 完成分拣时，标记对应混合拣货任务已分拣 - 成功
     * @group Unit/Models
     */
    public function testMarkHybridPickingOrderJobTaskWhenSortedOutboundOrderSuccess()
    {
        $robotTask = factory(HybridPickingOrderJobTask::class)->create([
            'state' => HybridPickingOrderJobTask::STATE_OUTBOUND
        ]);
        $outboundOrder = OutboundOrder::find($robotTask->orderable_id);
        $this->assertFalse($robotTask->refresh()->order_completed);
        $outboundOrder->markHybridPickingOrderJobTasks();
        $this->assertEquals(HybridPickingOrderJobTask::STATE_COMPLETED, $robotTask->refresh()->state);
        $this->assertEquals(HybridPickingOrderJob::STATE_COMPLETED, $robotTask->job->refresh()->state);
        $this->assertTrue($robotTask->refresh()->order_completed);
    }

    public function testConfirmInBtask()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'PAC_SS',
            'warehouse_id' => 1,
            'label_image_url' => '',
            'stock_sufficiency' => false,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        $order->runEvent('confirming');
        $this->assertEquals($order->state, OutboundOrder::STATE_WAITING_FOR_SORT);
    }


    /**
     * 测试取消订单，AvaiInventoryIncreaseJob 应当延迟10s分发
     */
    public function testCancelDispatchAvaiInventoryIncreaseJob()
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
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);
        $container = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $order->warehouse->id,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => mt_rand(93000, 94000),
        ]);
        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container->id,
        ]);
        $batch = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $order->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => $order->warehouse->id,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'box_id' => $box->id,
        ]);
        $container->take_batch_id = $batch->id;
        $container->take_batch_time = $batch->put_on_at;
        $container->save();
        factory(WarehouseStorageCommodityBacklog::class)->create([
            'source_id' => $order->id,
            'source' => WarehouseStorageCommodityBacklog::SOURCE_ORDER,
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'count' => 50,
            'container_id' => $container->container_id,
            'batch_id' => $batch->id,
            'warehouses_storages_id' => $container->id,
            'is_location_last_storage' => false,
            'put_on_at' => now(),
            'serial_number' => 1,
        ]);
        \Queue::fake();
        $order->runEvent('cancel_confirm');
        Queue::assertPushed(function (AvaiInventoryIncreaseJob $job) {
            return $job->delay < now()->addSeconds(10) && $job->delay > now()->addSeconds(9);
        });
    }

    /**
     * 测试订单删除和恢复
     */
    public function testDeletedAndRestore()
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
            'label_image_url' => ''
        ]);
        $order->changeState(OutboundOrder::STATE_WAITING_FOR_SORT);
        $item = factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);
        $container = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $order->warehouse->id,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => mt_rand(91000, 92000),
            'type' => null,
        ]);
        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container->id,
        ]);
        $batch = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $order->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => $order->warehouse->id,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'box_id' => $box->id,
        ]);
        $container->take_batch_id = $batch->id;
        $container->take_batch_time = $batch->put_on_at;
        $container->save();

        $order->tryLockStockSufficiency();
        $order->tryLockItems();

        // 此时库存充足，stock_sufficiency 为 true ，且生成了下架方案
        $this->assertEquals(true, $order->stock_sufficiency);
        $this->assertTrue($item->backlogs()->isNotEmpty());

        // 删除订单，那么订单的库存充足状态应该为 false， 且下架方案应该被删除
        $order->delete();
        $this->assertEquals(false, $order->stock_sufficiency);
        $this->assertTrue($item->backlogs()->isEmpty());

        // 恢复订单， 库存充足状态应该为 true，且下架方案应该被重新生成
        sleep(21); // 等待 21s ， 因为前面删除订单会有20秒的锁
        $order->restore();
        $this->assertEquals(true, $order->stock_sufficiency);
        $this->assertTrue($item->backlogs()->isNotEmpty());
    }

    /**
     * 管理员可以作废 分拣中 的订单
     */
    public function testAdminCanDeleteSortingOrder()
    {
        $this->assertContains(OutboundOrder::STATE_SORTING, OutboundOrder::adminCanDeleteStates());
    }

    /**
     * 管理员可以作废 分拣中 的订单
     */
    public function testClientCanNotDeleteSortingOrder()
    {
        $this->assertNotContains(OutboundOrder::STATE_SORTING, OutboundOrder::canDeleteStates());
    }

    /**
     * 管理员不能作废作废 未扣费 的订单
     */
    public function testHostCanNotDeleteUnchargedOrder()
    {
        $this->assertContains(OutboundOrder::STATE_UNCHARGED, OutboundOrder::adminCanNotDeleteStates());
    }

    /**
     * Client 可以查看分拣中状态
     */
    public function testClientCanSeeSortingState()
    {

        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP', // 该渠道是走的 osm
            'warehouse_id' => 1,
            'label_image_url' => ''
        ]);

        $order->changeState(OutboundOrder::STATE_SORTING);
        $this->assertEquals(OutboundOrder::STATE_SORTING, $order->show_state);

        $order->changeState(OutboundOrder::STATE_SORTED);
        $this->assertEquals(OutboundOrder::STATE_SORTED, $order->show_state);

        $order->changeState(OutboundOrder::STATE_ACCOUNTING_INVENTORY);
        $this->assertEquals(OutboundOrder::STATE_ACCOUNTING_INVENTORY, $order->show_state);
    }

    /**
     * PAC_SS 渠道应当无法计算运费
     */
    public function testCalcBaseShippingChargeWhilePACSS()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'PAC_SS',
            'warehouse_id' => 1,
            'label_image_url' => '',
            'order_type' => OutboundOrder::TYPE_TRANSFER
        ]);
        $this->assertEquals(null, $order->calcBaseShippingCharge());
    }

    /**
     * 删除小包订单时，取消对应的机器人拣货作业
     */
    public function cancelHybridPickingOrderJobWhenDeleteOutboundOrder($testState)
    {
        $hybridPickingOrderJobTask = \factory(HybridPickingOrderJobTask::class)->create();
        $outboundOrder = OutboundOrder::query()
            ->where('id', $hybridPickingOrderJobTask->orderable_id)
            ->first();
        $outboundOrder->state = OutboundOrder::STATE_SORTING;
        $outboundOrder->save();

        $hybridPickingOrderJob = HybridPickingOrderJob::query()
            ->where('id', $hybridPickingOrderJobTask->job_id)
            ->first();

        $hybridPickingOrderJob->deleted_at = null;
        $hybridPickingOrderJob->state = $testState;
        $hybridPickingOrderJob->save();

        $outboundOrder->delete();
        $hybridPickingOrderJob->refresh();

        $this->assertEquals('CANCELED', $hybridPickingOrderJob->state);
    }

    /**
     * 删除小包订单时，取消对应的机器人拣货作业 - 成功
     * @test
     * @group Unit/Models
     */
    public function cancelHybridPickingOrderJobWhenDeleteOutboundOrderSuccess()
    {
        $testStates = [
            HybridPickingOrderJob::STATE_WAITING_FOR_PICKING,
            HybridPickingOrderJob::STATE_PICKING,
        ];

        foreach ($testStates as $testState) {
            $this->cancelHybridPickingOrderJobWhenDeleteOutboundOrder($testState);
        }
    }

    public function testGetOriginLabelForMark()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
        ]);

        // 1. 当 label_image_url 未打水印时，获得的 getOriginLabelForMark 应当返回 label_image_url
        $order->label_image_url = 'label-of-O8100012345.';
        $order->save();
        $this->assertEquals($order->label_image_url, $order->getOriginLabelForMark());

        // 2. 当 label_image_url 打水印时，在没有 meta.origin_label 的情况下，还是返回 label_image_url
        $order->label_image_url = 'watermark-label-of-O8100012345.pdf';
        $order->meta = [];
        $order->save();
        $this->assertEquals($order->label_image_url, $order->getOriginLabelForMark());

        // 3. 当 label_image_url 打水印时，在有 meta.origin_label 的情况下，返回 meta.origin_label
        $order->meta = [
            'origin_label' => 'label-of-O8100012345'
        ];
        $order->save();
        $this->assertEquals(Helper::ossUrl($order->meta['origin_label']), $order->getOriginLabelForMark());
    }

    /**
     * 测试 delivery_info 属性返回翻译后的文本
     */
    public function testGetDeliveryInfoAttributeReturnsTranslated()
    {
        // 定义一下数据库实际的值
        $actualDeliveryInfo = [
            'USPS已接受',
            '在途',
            '外出投递',
            '已取件',
            '已接受',
            '异常',
            '转运中',
            '送达',
            '',
            null,
        ];
        // 定义翻译后的值
        $translatedDeliveryInfo = [
            'USPS已接受',
            'on the way',
            'out for delivery',
            'picked up',
            'accepted',
            'exception',
            'in transit',
            'delivered',
            '',
            null,
        ];
        // 循环验证
        foreach ($actualDeliveryInfo as $index => $info) {
            app()->setLocale('en_US');
            $order = factory(OutboundOrder::class)->create([
                'user_id'              => $this->user->id,
                'state'                => 'draft',
                'shipping_channel_key' => 'PAC_SS',
                'warehouse_id'         => 1,
                'label_image_url'      => '',
                'delivery_info'        => $info
            ]);
            // 断言 delivery_info 属性返回翻译后的文本
            $this->assertEquals($translatedDeliveryInfo[$index], $order->delivery_info);
        }
    }


    public function testmarkBarcodesToPDFByKafkaWithBox()
    {

        Queue::fake();

        $this->mock('user_panel', function (MockInterface $mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });

        $user = factory(User::class)->create();

        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'user_id' => $user->id,
            'label_image_url' => 'label-of-pdf/hello',
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $bulkOutboundOrder->id,
        ]);

        $bulkOutboundOrder = OutboundOrder::find($bulkOutboundOrder->id);

        $bulkOutboundOrder->labelImageWatermarkByKafka();
        Queue::assertPushedOn('file-service', OutboundOrderLabelWatermark::class);
    }

    /**
     * transfer订单运费和自提费不可以同时为0
     */
    public function testTransferOrderChargeNotify()
    {
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs()->andReturn([
                'balance' => 10,
                'credit' => 10,
                'wallets' => [],
            ]);
            $mock->shouldReceive('pay')->withAnyArgs();
            $mock->shouldReceive('charge')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getOneDiscount')->withAnyArgs();
            $mock->shouldReceive('getChargePackages')->withAnyArgs()->andReturn([]);
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => 'CHARGE_NAME_SHIPPING',
                ],
                [
                    'key' => 'CHARGE_NAME_SIGCON',
                    'chinese_name' => 'CHARGE_NAME_SIGCON',
                ],
                [
                    'key' => 'CHARGE_NAME_HANDLE',
                    'chinese_name' => 'CHARGE_NAME_HANDLE',
                ],
                [
                    'key' => 'CHARGE_NAME_PACKING',
                    'chinese_name' => 'CHARGE_NAME_PACKING',
                ],
                [
                    'key' => 'CHARGE_NAME_SERVICE',
                    'chinese_name' => 'CHARGE_NAME_SERVICE',
                ],
                [
                    'key' => 'CHARGE_NAME_FUEL',
                    'chinese_name' => 'CHARGE_NAME_FUEL',
                ],
                [
                    'key' => 'CHARGE_NAME_ADDRESS_REMOTE',
                    'chinese_name' => 'CHARGE_NAME_ADDRESS_REMOTE',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_LONG',
                    'chinese_name' => 'CHARGE_NAME_OVER_LONG',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_WEIGHT',
                    'chinese_name' => 'CHARGE_NAME_OVER_WEIGHT',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_LARGE',
                    'chinese_name' => 'CHARGE_NAME_OVER_LARGE',
                ],
                [
                    'key' => 'CHARGE_NAME_BUSY_SEASON',
                    'chinese_name' => 'CHARGE_NAME_BUSY_SEASON',
                ],
                [
                    'key' => 'CHARGE_NAME_CHANGE_BARCODE',
                    'chinese_name' => 'CHARGE_NAME_CHANGE_BARCODE',
                ],
                [
                    'key' => 'CHARGE_NAME_CATEGORY',
                    'chinese_name' => 'CHARGE_NAME_CATEGORY',
                ],
                [
                    'key' => 'CHARGE_NAME_PICKUP_SELF',
                    'chinese_name' => 'CHARGE_NAME_PICKUP_SELF',
                ],

            ]);
        });

        // mock Fei Shu 通知
        $this->mock(Feishu::class, function ($mock) {
            $mock->shouldReceive('sendNotifyText')->withAnyArgs();
        });

        $user = factory(User::class)->create();
        $warehouse = factory(Warehouse::class)->create();
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_TRANSFER,
            'user_id' => $user->id,
            'shipping_channel_key' => 'truck',
            'warehouse_id' => $warehouse->id,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $bulkOutboundOrder->id,
        ]);

        $bulkOutboundOrder->state = OutboundOrder::STATE_UNCHARGED;
        $bulkOutboundOrder->save();

        factory(OutboundOrderBox::class)->create([
            'order_id' => $bulkOutboundOrder->id,
        ]);

        $bulkOutboundOrder = OutboundOrder::find($bulkOutboundOrder->id);
        $message =  "订单 " . $bulkOutboundOrder->getOrderId() . " 运费与自提费不可同时为0";
        $this->expectExceptionMessage($message);
        $bulkOutboundOrder->charge();
    }

    /**
     * 打水印没有箱子的情况
     */
    public function testmarkBarcodesToPDFByKafkaWithoutBox()
    {
        $this->mock('user_panel', function (MockInterface $mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });

        // 没有箱子是的正常的， 断言没有异常
        $this->expectNotToPerformAssertions(); // 表示此测试不执行任何断言，如果没有异常抛出则测试通过
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'label_image_url' => 'label-of-pdf/hello'
        ]);

        factory(OrderAddress::class)->create([
            'orderable_id' => $bulkOutboundOrder->id,
        ]);

        $bulkOutboundOrder->labelImageWatermarkByKafka();
    }

    /**
     * 测试订单完成分拣后，是否会更新最后打印时间
     * @test
     * @group Unit/Models/zpczpc
     * @return void
     */
    public function testOrderPrintedSuccess()
    {
        $this->seed(TestingSeeder::class);
        $bulkOutboundOrder = factory(OutboundOrder::class)->make([
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
            'user_id' => 80000,
            'state' => OutboundOrder::STATE_SORTING,
        ]);
        $bulkOutboundOrder->runEvent('finish_sort');
        $this->assertNotNull($bulkOutboundOrder->last_printed_at);
    }

    /**
     * 测试 Transfer 订单获取ShippingChannel
     * @test
     * @group Unit/Models
     * @return void
     */
    public function testOrderGetShippingChannel()
    {
        $this->mock('user_panel', function (MockInterface $mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'type' => OutboundOrder::TYPE_TRANSFER,
            'shipping_channel_key' => 'FedEx_GRD_LARGE'
        ]);

        $channel = $bulkOutboundOrder->getShippingChannel();

        $this->assertNotNull($channel);
    }

    /**
     * 测试transfer订单获取 canChangeAddress true
     * @test
     * @group Unit/Models
     * @return void
     */
    public function testTransferOrderCanChangeAddressTrue()
    {
        $this->mock('user_panel', function (MockInterface $mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'type' => OutboundOrder::TYPE_TRANSFER,
            'order_type' => OutboundOrder::TYPE_TRANSFER,
            'shipping_channel_key' => 'FedEx_GRD'
        ]);
        $bulkOutboundOrder->state = OutboundOrder::STATE_WAITING_FOR_TRACKING;
        $bulkOutboundOrder->save();

        $this->assertTrue($bulkOutboundOrder->canChangeAddress());
    }

    /**
     * 测试transfer订单获取 canChangeAddress false
     * @test
     * @group Unit/Models
     * @return void
     */
    public function testTransferOrderCanChangeAddressFalse()
    {
        $this->mock('user_panel', function (MockInterface $mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
        });
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'type' => OutboundOrder::TYPE_TRANSFER,
            'order_type' => OutboundOrder::TYPE_TRANSFER,
            'shipping_channel_key' => 'FedEx_GRD'
        ]);
        $bulkOutboundOrder->state = OutboundOrder::STATE_WAITING_FOR_TRACKING;
        $bulkOutboundOrder->save();

        factory(OutboundOrderBox::class)->create([
            'order_id' => $bulkOutboundOrder->id,
            'label_image_url' => 'dsfdsfd'
        ]);

        $this->assertFalse($bulkOutboundOrder->canChangeAddress());
    }

    /**
     * 测试 transfer 订单PAC_SS渠道保存价格表
     * @test
     * @group Unit/Models
     * @return void
     */
    public function testTransferOrderCustomChannelSavePriceTable()
    {
        $this->mock('user_panel', function (MockInterface $mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getOneDiscount')->withAnyArgs();
            $mock->shouldReceive('getChargePackages')->withAnyArgs()->andReturn([new ChargeItem('自提费',1),new ChargeItem('处理费',1)]);
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn($this->getChargeNamesMockData());
            $mock->shouldReceive('pay')->withAnyArgs();
        });
        $bulkOutboundOrder = factory(OutboundOrder::class)->create([
            'type' => OutboundOrder::TYPE_TRANSFER,
            'order_type' => OutboundOrder::TYPE_TRANSFER,
            'shipping_channel_key' => 'PAC_SS',
            'custom_channel' => 1,
        ]);
        $bulkOutboundOrder->state = OutboundOrder::STATE_CHARGING;
        $bulkOutboundOrder->save();
        factory(OutboundOrderBox::class)->create([
            'order_id' => $bulkOutboundOrder->id,
        ]);

        $bulkOutboundOrder->runCharge();
        // 自提渠道
        $this->assertStringContainsString('\u81ea\u63d0\u8d39', $bulkOutboundOrder->getRawOriginal('price_table')); // 自提费
        $this->assertStringContainsString('\u5904\u7406\u8d39', $bulkOutboundOrder->getRawOriginal('price_table')); // 处理费
    }

    /**
     * 测试 isWatermarked 方法
     * @test
     * @group Unit/Models
     * @return void
     */
    public function testIsWatermarkedSuccess()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
        ]);

        // 自定义物流渠道，返回 true
        $order->shipping_channel_key = 'PAC_SS';
        $order->save();
        $this->assertTrue($order->isWatermarked());

        // 其他渠道
        $order->shipping_channel_key = 'FedEx_GRD_LARGE';

        // 1. label_image_url 为空，返回 false
        $order->label_image_url = '';
        $order->save();
        $this->assertFalse($order->isWatermarked());

        // 2. label_image_url 包含 watermark，返回 true
        $order->label_image_url = 'watermark-label-of-' . $order->order_id . '.pdf';
        $order->save();
        $this->assertTrue($order->isWatermarked());

        // 3. label_image_url 不包含 watermark，不包含 orderId, pdf 结尾，返回 true
        $order->label_image_url = 'label-of-sdfsdkjlk32432.pdf';
        $order->save();
        $this->assertTrue($order->isWatermarked());
    }

    /**
     * 测试 labelChangeLogs 关联关系
     * @test
     * @group Unit/Models
     * @return void
     */
    public function testLabelChangeLogsRelationSuccess()
    {
        $outboundOrder = factory(OutboundOrder::class)->create();
        factory(LabelChangeLog::class)->create([
            'orderable_type' => OutboundOrder::class,
            'orderable_id' => $outboundOrder->id,
            'change_type' => 'getlabel',
        ]);

        $this->assertTrue($outboundOrder->labelChangeLogs()->where('change_type', 'getlabel')->exists());

    }

    /**
     * 测试 label 一致性检查
     * @test
     * @group Unit/Models
     * @return void
     */
    public function testValidateLabelConsistencySuccess()
    {
        $outboundOrder = factory(OutboundOrder::class)->create();
        factory(OrderAddress::class)->create([
            'orderable_id' => $outboundOrder->id,
            'orderable_type' => OutboundOrder::class,
        ]);

        $shippingChannel = Mockery::mock(ShippingChannel::class, function (MockInterface $mock) {
            $labelInfo = [
                'shipFrom' => [
                    'name' => 'SZSYFSYYXGS-81028',
                    'address1' => '1111 W 35th St',
                    'address2' => 'Unit 101 / Dock 21',
                    'city' => 'Chicago',
                    'state' => 'IL',
                    'country' => 'US',
                    'postalCode' => '60609',
                    'meta' => [
                        'companyName' => 'ZIPTO'
                    ]
                ],
                'shipTo' => [
                    'name' => 'Noah Daniel',
                    'companyName' => '',
                    'address1' => '14028 lemon valley AVE',
                    'address2' => '',
                    'country' => 'US',
                    'city' => 'Eastvale',
                    'state' => 'CA',
                    'postalCode' => '92880',
                    'meta' => []
                ],
                'package' => [
                    'packageId' => 'O8102825110500010',
                    'packageDescription' => 'YF-D071C-075',
                    'packageCount' => 1,
                    'items' => [
                        [
                            'sku' => 'YF-D071C-075',
                            'itemDescription' => 'toy',
                            'unitPrice' => '4.80',
                            'count' => 1
                        ]
                    ],
                    'weight' => [
                        'units' => 'lb',
                        'value' => 1.1
                    ],
                    'dimensions' => [
                        'length' => '9.1',
                        'width' => '4.3',
                        'height' => '3.1',
                        'units' => 'in'
                    ],
                    'meta' => [
                        'reference1' => 'XM33G4N84613'
                    ]
                ],
                'payment' => []
            ];
            $mock->shouldReceive('getLabelInfoForMd5')->andReturn($labelInfo);
        });
        $this->setPrivateValue($outboundOrder, 'api', $shippingChannel);

        // 获取 label
        // 构造 label_md5 信息并保存
        $labelInfo = $outboundOrder->getLabelInfoForMd5();
        $labelMd5Suffix = LabelService::getLabelMd5Suffix($labelInfo, 'getlabel', $outboundOrder->orderId);
        $outboundOrder->label_md5 = $labelMd5Suffix;
        $outboundOrder->save();

        // 匹配
        $url1 = config('filesystems.disks.oss.domains') . "/test-{$labelMd5Suffix}?ha=hei";
        // 保存 label_change_logs
        factory(LabelChangeLog::class)->create([
            'orderable_type' => OutboundOrder::class,
            'orderable_id' => $outboundOrder->id,
            'change_type' => 'getlabel',
            'label_md5' => $outboundOrder->label_md5,
            'label_image_url' => $url1,
        ]);
        $outboundOrder->label_image_url = $url1;
        $outboundOrder->save();
        $this->assertStringContainsString($url1, $outboundOrder->label_image_url);

        // 不匹配，第一阶段允许更新
        $url2 = config('filesystems.disks.oss.domains') . "/test-{$labelMd5Suffix}-1?hei=ha";
        // 保存 label_change_logs
        factory(LabelChangeLog::class)->create([
            'orderable_type' => OutboundOrder::class,
            'orderable_id' => $outboundOrder->id,
            'change_type' => 'getlabel',
            'label_md5' => $outboundOrder->label_md5,
            'label_image_url' => $url2,
        ]);
        $outboundOrder->label_image_url = $url2;
        $outboundOrder->save();
        $this->assertStringContainsString($url2, $outboundOrder->label_image_url);

        // 打水印
        // 构造 label_md5 信息并保存
        $labelInfo = $outboundOrder->getLabelInfoForMd5();
        $desc = $outboundOrder->itemsToDescription();
        $labelInfo['watermarkDesc'] = str_replace("\r\n", "", $desc);
        $labelMd5Suffix = LabelService::getLabelMd5Suffix($labelInfo, 'watermark', $outboundOrder->orderId);
        $outboundOrder->label_watermark_md5 = $labelMd5Suffix;
        $outboundOrder->save();

        // 匹配
        $url3 = config('filesystems.disks.oss.domains') . "/test-{$labelMd5Suffix}.png";
        // 保存 label_change_logs
        factory(LabelChangeLog::class)->create([
            'orderable_type' => OutboundOrder::class,
            'orderable_id' => $outboundOrder->id,
            'change_type' => 'watermark',
            'label_md5' => $outboundOrder->label_watermark_md5,
            'label_image_url' => $url3,
        ]);

        $outboundOrder->label_image_url = $url3;
        $outboundOrder->save();
        $this->assertStringContainsString($url3, $outboundOrder->label_image_url);

        // 不匹配，第1阶段允许更新
        $url4 = config('filesystems.disks.oss.domains') . "/test-{$labelMd5Suffix}-1.png?hei=ha";
        // 保存 label_change_logs
        factory(LabelChangeLog::class)->create([
            'orderable_type' => OutboundOrder::class,
            'orderable_id' => $outboundOrder->id,
            'change_type' => 'watermark',
            'label_md5' => $outboundOrder->label_watermark_md5,
            'label_image_url' => $url4,
        ]);
        $outboundOrder->label_image_url = $url4;
        $outboundOrder->save();
        $this->assertStringContainsString($url4, $outboundOrder->label_image_url);

        // 其他类型
        $url5 = config('filesystems.disks.oss.domains') . "/test-other-type-2.png";
        // 保存 label_change_logs
        factory(LabelChangeLog::class)->create([
            'orderable_type' => OutboundOrder::class,
            'orderable_id' => $outboundOrder->id,
            'change_type' => 'other-type',
            'label_md5' => $outboundOrder->label_md5,
            'label_image_url' => $url5,
        ]);
        $outboundOrder->label_image_url = $url5;
        $outboundOrder->save();
        $this->assertStringContainsString($url5, $outboundOrder->label_image_url);
    }

    /**
     * 测试重命名标签图片 URL 成功
     *
     * @return void
     */
    public function testRenameLabelImageUrlSuccess()
    {
        $outboundOrder = factory(OutboundOrder::class)->create();
        factory(OrderAddress::class)->create([
            'orderable_id' => $outboundOrder->id,
            'orderable_type' => OutboundOrder::class,
        ]);

        $shippingChannel = Mockery::mock(ShippingChannel::class, function (MockInterface $mock) {
            $labelInfo = [
                'shipFrom' => [
                    'name' => 'SZSYFSYYXGS-81028',
                    'address1' => '1111 W 35th St',
                    'address2' => 'Unit 101 / Dock 21',
                    'city' => 'Chicago',
                    'state' => 'IL',
                    'country' => 'US',
                    'postalCode' => '60609',
                    'meta' => [
                        'companyName' => 'ZIPTO'
                    ]
                ],
                'shipTo' => [
                    'name' => 'Noah Daniel',
                    'companyName' => '',
                    'address1' => '14028 lemon valley AVE',
                    'address2' => '',
                    'country' => 'US',
                    'city' => 'Eastvale',
                    'state' => 'CA',
                    'postalCode' => '92880',
                    'meta' => []
                ],
                'package' => [
                    'packageId' => 'O8102825110500010',
                    'packageDescription' => 'YF-D071C-075',
                    'packageCount' => 1,
                    'items' => [
                        [
                            'sku' => 'YF-D071C-075',
                            'itemDescription' => 'toy',
                            'unitPrice' => '4.80',
                            'count' => 1
                        ]
                    ],
                    'weight' => [
                        'units' => 'lb',
                        'value' => 1.1
                    ],
                    'dimensions' => [
                        'length' => '9.1',
                        'width' => '4.3',
                        'height' => '3.1',
                        'units' => 'in'
                    ],
                    'meta' => [
                        'reference1' => 'XM33G4N84613'
                    ]
                ],
                'payment' => []
            ];
            $mock->shouldReceive('getLabelInfoForMd5')->andReturn($labelInfo);
        });
        $this->setPrivateValue($outboundOrder, 'api', $shippingChannel);

        // 获取 label
        // 构造 label_md5 信息并保存
        $labelInfo = $outboundOrder->getLabelInfoForMd5();
        $labelMd5Suffix = LabelService::getLabelMd5Suffix($labelInfo, 'getlabel', $outboundOrder->orderId);

        $originUrl = Helper::uploadOss(base_path('tests/Unit/testFile.png'), 'tests/Unit/testFile.png');
        $res = $outboundOrder->renameLabelImageUrl($originUrl);

        // 检查是否包含 labelMd5Suffix
        $this->assertStringContainsString($labelMd5Suffix, $res);

        // 删重新命名后的文件
        Helper::deleteOssFile($res);

        // 检查是否保存了 label_change_logs
        $this->assertDatabaseHas('label_change_logs', [
            'orderable_type' => OutboundOrder::class,
            'orderable_id' => $outboundOrder->id,
            'change_type' => 'getlabel',
            'label_md5' => $outboundOrder->label_md5,
            'label_image_url' => $res,
        ]);
    }
}
// @codingStandardsIgnoreEnd
