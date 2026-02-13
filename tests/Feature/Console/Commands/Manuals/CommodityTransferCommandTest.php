<?php

namespace Tests\Feature\Console\Commands\Manuals;

use App\Commodity;
use App\CommodityWarehouse;
use App\Console\Commands\Manuals\CommodityTransferCommand;
use App\InventoryLog;
use App\Jobs\Kafka\OutboundOrderLabelWatermark;
use App\Models\WarehouseStorageCommodityBacklog;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\OutboundOrderBox;
use App\OutboundOrderPickingBatch;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use App\WarehouseStorageHistory;
use Illuminate\Foundation\Testing\WithFaker;
use Symfony\Component\Console\Output\ConsoleOutput;
use Tests\FeatureTestCase;

class CommodityTransferCommandTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
    }

    public function testHandleWhenStart()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'barCode' => 'BARCODE001',
            'SKU' => 'SKU001',
        ]);
        $this->commodityWarehouseCreateOrUpdate([
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $commodity->id,
        ]);
        $container = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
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
            'count' => 1,
            'mounted_count' => 1,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'box_id' => $box->id,
        ]);
        $container->take_batch_id = $batch->id;
        $container->take_batch_time = $batch->put_on_at;
        $container->save();

        $toContainer = WarehouseStorage::query()->where([
            'commodity_id' => null,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
        ])->orderBy('id')->first();

        // 数据格式：仓库，产品条码，转移数量，转出储位区域，转出储位编号，转入储位区域，转入储位编号，产品发货区域（跨区转移变更发货区域需填写）
        $data = [
            [
                1,
                'BARCODE001',
                1,
                $container->storage_area,
                $container->container_id,
                $toContainer->storage_area,
                $toContainer->container_id,
                ''
            ]
        ];
        $command = new CommodityTransferCommand();
        // Mock 设置 protected output 属性 为 ConsoleOutput
        $reflector = new \ReflectionClass($command);
        $property = $reflector->getProperty('output');
        $property->setAccessible(true);
        $consoleOutput = new ConsoleOutput();
        $property->setValue($command, $consoleOutput);
        $command->transferStart($data);

        //检查转入储位库存
        $toContainer->refresh();
        $rackContainer = $toContainer;
        $this->assertEquals($toContainer->storageCommodity()->sum('mounted_count'), 1);

        //重新再执行，会提示库存不足
        $command->transferStart($data);
        //库存还在
        $this->assertEquals($toContainer->storageCommodity()->sum('mounted_count'), 1);

        //增加一个密集区储位
        $stackContainer = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_STACK,
        ]);
        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $stackContainer->id,
        ]);
        factory(WarehouseStorageHistory::class)->create([
            'user_id' => $commodity->user_id,
            'type' => WarehouseStorage::TYPE_BOX,
            'source' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'container_id' => $stackContainer->id,
        ]);
        $batch = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 1,
            'mounted_count' => 10,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $stackContainer->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_STACK,
            'box_id' => $box->id,
        ]);
        $stackContainer->take_batch_id = $batch->id;
        $stackContainer->take_batch_time = $batch->put_on_at;
        $stackContainer->save();
        //当前库存为10个
        $this->assertEquals($stackContainer->storageCommodity()->sum('mounted_count'), 10);

        $toContainer = WarehouseStorage::query()->where([
            'commodity_id' => null,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
        ])->orderBy('id')->first();
        //跨区转移
        $data = [
            [
                1,
                'BARCODE001',
                10,
                $stackContainer->storage_area,
                $stackContainer->container_id,
                $toContainer->storage_area,
                $toContainer->container_id,
                'rack'
            ]
        ];
        //失败，不能存在2个流通区储位
        $command->transferStart($data);

        //跨区转移
        $data = [
            [
                1,
                'BARCODE001',
                10,
                $stackContainer->storage_area,
                $stackContainer->container_id,
                $rackContainer->storage_area,
                $rackContainer->container_id,
                'rack'
            ]
        ];
        //成功
        $command->transferStart($data);
        $this->assertEquals($rackContainer->storageCommodity()->sum('mounted_count'), 11);
        $this->assertEquals($stackContainer->storageCommodity()->sum('mounted_count'), 0);

        //跨区转移变更发货区域
        $toContainer = WarehouseStorage::query()->where([
            'commodity_id' => null,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
        ])->orderBy('id')->first();
        $data = [
            [
                1,
                'BARCODE001',
                10,
                $rackContainer->storage_area,
                $rackContainer->container_id,
                $toContainer->storage_area,
                $toContainer->container_id,
                'stack'
            ]
        ];
        //不成功，流通区还剩余库存
        $command->transferStart($data);
        $this->assertEquals($rackContainer->storageCommodity()->sum('mounted_count'), 11);

        $data = [
            [
                1,
                'BARCODE001',
                11,
                $rackContainer->storage_area,
                $rackContainer->container_id,
                $toContainer->storage_area,
                $toContainer->container_id,
                'stack'
            ]
        ];
        //成功
        $command->transferStart($data);
        $this->assertEquals($toContainer->storageCommodity()->sum('mounted_count'), 11);
        $this->assertEquals($rackContainer->storageCommodity()->sum('mounted_count'), 0);
        //为密集区发货
        $area = CommodityWarehouse::where([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
        ])->first();
        $this->assertEquals($area->storage_area, Warehouse::AREA_STACK);
    }

    /**
     * 有下架方案也能库存转移
     * @return void
     * @throws \App\Exceptions\InventoryException
     */
    public function testHandleWhenBacklogStart()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'barCode' => 'BARCODE002',
            'SKU' => 'SKU002',
        ]);
        $this->commodityWarehouseCreateOrUpdate([
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $commodity->id,
        ]);
        $container = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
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
            'count' => 10,
            'mounted_count' => 10,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'box_id' => $box->id,
        ]);
        $container->take_batch_id = $batch->id;
        $container->take_batch_time = $batch->put_on_at;
        $container->save();


        $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([
            'warehouse_id' => 1,
            'state' => OutboundOrderPickingBatch::STATE_SORTING,
            'sort_with' => OutboundOrderPickingBatch::SORT_WITH_ROBOT
        ]);
        $outbound = factory(OutboundOrder::class)->create([
            'user_id' => $commodity->user_id,
            'shipping_channel_key' => 'ZIPTO_EXP',
            'warehouse_id' => $commodity->warehouse_id,
            'stock_sufficiency' => true,
            'batch_id' => $batchOutboundOrder->id,
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'label_image_url' => '/label-of-images/2023/07/label-image-of-8787-O800502209220097',
        ]);
        $outbound->changeState(OutboundOrder::STATE_SORTING);

        $item = new OrderItem([
            'commodity_id' => $commodity->id,
            'lock_status' => OrderItem::SKU_SUFFINCIENCY,
            'count' => 1,
        ]);
        $outbound->items()->save($item);
        factory(OrderAddress::class)->create([
            'orderable_id' => $outbound->id,
            'orderable_type' => OutboundOrder::class
        ]);

        // 生成下架方案
        WarehouseStorageCommodityBacklog::generate(
            $commodity->id,
            $outbound->warehouse_id,
            $item->count,
            $outbound->id,
            WarehouseStorageCommodityBacklog::SOURCE_ORDER,
            [$container->id],
        );

        $toContainer = WarehouseStorage::query()->where([
            'commodity_id' => null,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
        ])->orderBy('id')->first();

        $command = new CommodityTransferCommand();
        // Mock 设置 protected output 属性 为 ConsoleOutput
        $reflector = new \ReflectionClass($command);
        $property = $reflector->getProperty('output');
        $property->setAccessible(true);
        $consoleOutput = new ConsoleOutput();
        $property->setValue($command, $consoleOutput);

        \Queue::fake();
        //数据格式：仓库,产品条码,转移数量,转出储位区域,转出储位编号,转入储位区域,转入储位编号,产品发货区域（跨区转移变更发货区域需填写）
        $data = [
            [
                1,
                'BARCODE002',
                10,
                $container->storage_area,
                $container->container_id,
                $toContainer->storage_area,
                $toContainer->container_id,
                '',
            ]
        ];
        $command->transferStart($data);
        $toContainer->refresh();
        $this->assertEquals($toContainer->storageCommodity()->sum('mounted_count'), 10);

        //检查下架方案是否同步转移
        $backlog = WarehouseStorageCommodityBacklog::query()->where([
            'source_id' => $outbound->id,
            'source' => WarehouseStorageCommodityBacklog::SOURCE_ORDER,
            'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
        ])->first();
        $this->assertEquals($toContainer->container_id, $backlog->container_id);
        //触发重新打水印
        \Queue::assertPushedOn('file-service', OutboundOrderLabelWatermark::class);
    }

    public function testHandleWhenMoreBacklogStart()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'barCode' => 'BARCODE004',
            'SKU' => 'SKU004',
        ]);
        $this->commodityWarehouseCreateOrUpdate([
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $commodity->id,
        ]);
        $container = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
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
            'count' => 10,
            'mounted_count' => 10,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'box_id' => $box->id,
        ]);
        $container->take_batch_id = $batch->id;
        $container->take_batch_time = $batch->put_on_at;
        $container->save();
        //密集区
        $stackContainer = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
        ]);
        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $stackContainer->id,
        ]);
        factory(WarehouseStorageHistory::class)->create([
            'user_id' => $commodity->user_id,
            'type' => WarehouseStorage::TYPE_BOX,
            'source' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'container_id' => $stackContainer->id,
        ]);
        $batch = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 10,
            'mounted_count' => 10,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $stackContainer->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_STACK,
            'box_id' => $box->id,
        ]);
        $stackContainer->take_batch_id = $batch->id;
        $stackContainer->take_batch_time = $batch->put_on_at;
        $stackContainer->save();

        $batchOutboundOrder = factory(OutboundOrderPickingBatch::class)->create([
            'warehouse_id' => 1,
            'state' => OutboundOrderPickingBatch::STATE_SORTING,
            'sort_with' => OutboundOrderPickingBatch::SORT_WITH_ROBOT
        ]);
        $outbound = factory(OutboundOrder::class)->create([
            'user_id' => $commodity->user_id,
            'shipping_channel_key' => 'ZIPTO_EXP',
            'warehouse_id' => $commodity->warehouse_id,
            'stock_sufficiency' => true,
            'batch_id' => $batchOutboundOrder->id,
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            'label_image_url' => '/label-of-images/2023/07/label-image-of-8787-O800502209220097',
        ]);
        $outbound->changeState(OutboundOrder::STATE_SORTING);

        $item = new OrderItem([
            'commodity_id' => $commodity->id,
            'lock_status' => OrderItem::SKU_SUFFINCIENCY,
            'count' => 1,
        ]);
        $outbound->items()->save($item);
        factory(OrderAddress::class)->create([
            'orderable_id' => $outbound->id,
            'orderable_type' => OutboundOrder::class
        ]);

        // 生成下架方案
        WarehouseStorageCommodityBacklog::generate(
            $commodity->id,
            $outbound->warehouse_id,
            $item->count,
            $outbound->id,
            WarehouseStorageCommodityBacklog::SOURCE_ORDER,
            [$container->id],
        );

        $command = new CommodityTransferCommand();
        // Mock 设置 protected output 属性 为 ConsoleOutput
        $reflector = new \ReflectionClass($command);
        $property = $reflector->getProperty('output');
        $property->setAccessible(true);
        $consoleOutput = new ConsoleOutput();
        $property->setValue($command, $consoleOutput);

        \Queue::fake();
        //数据格式：仓库,产品条码,转移数量,转出储位区域,转出储位编号,转入储位区域,转入储位编号,产品发货区域（跨区转移变更发货区域需填写）
        $data = [
            [
                1,
                $commodity->barCode,
                10,
                $container->storage_area,
                $container->container_id,
                $stackContainer->storage_area,
                $stackContainer->container_id,
                '',
            ]
        ];
        $command->transferStart($data);
        $stackContainer->refresh();
        $this->assertEquals($stackContainer->storageCommodity()->sum('mounted_count'), 20);

        //检查下架方案是否同步转移
        $backlog = WarehouseStorageCommodityBacklog::query()->where([
            'source_id' => $outbound->id,
            'source' => WarehouseStorageCommodityBacklog::SOURCE_ORDER,
            'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
        ])->first();
        $this->assertEquals($stackContainer->container_id, $backlog->container_id);
        //触发重新打水印
        \Queue::assertPushedOn('file-service', OutboundOrderLabelWatermark::class);
    }


    /**
     * 测试规则3
     * @group CommodityTransferCommand-rule3
     * @return void
     */
    public function testHandleWhenRule3()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'barCode' => 'BARCODE001',
            'SKU' => 'SKU001',
        ]);
        $this->commodityWarehouseCreateOrUpdate([
            'warehouse_id' => 2,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $commodity->id,
        ]);
        $container = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 2,
            'storage_area' => Warehouse::AREA_RACK,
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
            'count' => 1,
            'mounted_count' => 1,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => 2,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'box_id' => $box->id,
        ]);
        $container->take_batch_id = $batch->id;
        $container->take_batch_time = $batch->put_on_at;
        $container->save();

        factory(WarehouseStorage::class)->create([
            'commodity_id' => null,
            'warehouse_id' => 2,
            'storage_area' => Warehouse::AREA_STACK,
        ]);
        $toContainer = WarehouseStorage::query()->where([
            'commodity_id' => null,
            'warehouse_id' => 2,
            'storage_area' => Warehouse::AREA_STACK,
        ])->orderBy('id')->first();

        //测试成功匹配到转出储位
        //库位,所在层,储位号码,条码,产品数量
        $data = [
            [
                'B1-1-1',
                '1',
                $toContainer->container_id,
                $commodity->barCode,
                $commodity->warehouseMountedCountRealTime(2)
            ]
        ];

        $command = new CommodityTransferCommand();
        // Mock 设置 protected output 属性 为 ConsoleOutput
        $reflector = new \ReflectionClass($command);
        $property = $reflector->getProperty('output');
        $property->setAccessible(true);
        $consoleOutput = new ConsoleOutput();
        $property->setValue($command, $consoleOutput);
        $resp = $command->rule3($data);
        $this->assertIsArray($resp);
        $this->assertCount(1, $resp);
        $this->assertEquals([
            [
                'warehouse_id' => 2,
                'barcode' => $commodity->barCode,
                'commodity_id' => $commodity->id,
                'count' => 1,
                'from_area' => $container->storage_area,
                'from_containerId' => $container->container_id,
                'to_area' => 'stack',
                'to_containerId' => $toContainer->container_id,
                'order_area' => '',
            ]
        ], $resp);

        //总库存不满足
        //库位,所在层,储位号码,条码,产品数量
        $data = [
            [
                'B1-1-1',
                1,
                $toContainer->container_id,
                $commodity->barCode,
                10
            ]
        ];
        $command = new CommodityTransferCommand();
        // Mock 设置 protected output 属性 为 ConsoleOutput
        $reflector = new \ReflectionClass($command);
        $property = $reflector->getProperty('output');
        $property->setAccessible(true);
        $consoleOutput = new ConsoleOutput();
        $property->setValue($command, $consoleOutput);
        $resp = $command->rule3($data);
        $this->assertCount(1, $resp);
        $this->assertEquals([
            [
                'warehouse_id' => 2,
                'barcode' => $commodity->barCode,
                'commodity_id' => $commodity->id,
                'count' => 1,
                'from_area' => $container->storage_area,
                'from_containerId' => $container->container_id,
                'to_area' => 'stack',
                'to_containerId' => $toContainer->container_id,
                'order_area' => '',
            ],
        ], $resp);

        //产品不存在
        $data = [
            [
                'B1-1-1',
                1,
                $toContainer->container_id,
                'barcode',
                10
            ]
        ];
        $command = new CommodityTransferCommand();
        // Mock 设置 protected output 属性 为 ConsoleOutput
        $reflector = new \ReflectionClass($command);
        $property = $reflector->getProperty('output');
        $property->setAccessible(true);
        $consoleOutput = new ConsoleOutput();
        $property->setValue($command, $consoleOutput);
        $resp = $command->rule3($data);
        $this->assertCount(0, $resp);

        //储位不存在
        $data = [
            [
                'B1-1-1',
                1,
                100,
                $commodity->barCode,
                10
            ]
        ];
        $command = new CommodityTransferCommand();
        // Mock 设置 protected output 属性 为 ConsoleOutput
        $reflector = new \ReflectionClass($command);
        $property = $reflector->getProperty('output');
        $property->setAccessible(true);
        $consoleOutput = new ConsoleOutput();
        $property->setValue($command, $consoleOutput);
        $resp = $command->rule3($data);
        $this->assertCount(0, $resp);

        //一个储位库存数满足多条转移数据
        $batch->mounted_count = 20;
        $batch->save();

        $data = [
            [
                'B1-1-1',
                1,
                $toContainer->container_id,
                $commodity->barCode,
                10
            ],
            [
                'B1-1-1',
                1,
                $toContainer->container_id,
                $commodity->barCode,
                5
            ],
            [
                'B1-1-1',
                1,
                $toContainer->container_id,
                $commodity->barCode,
                8
            ],
        ];
        $command = new CommodityTransferCommand();
        // Mock 设置 protected output 属性 为 ConsoleOutput
        $reflector = new \ReflectionClass($command);
        $property = $reflector->getProperty('output');
        $property->setAccessible(true);
        $consoleOutput = new ConsoleOutput();
        $property->setValue($command, $consoleOutput);
        $resp = $command->rule3($data);
        $this->assertCount(3, $resp);
        $this->assertEquals([
            [
                'warehouse_id' => 2,
                'barcode' => $commodity->barCode,
                'commodity_id' => $commodity->id,
                'count' => 10,
                'from_area' => $container->storage_area,
                'from_containerId' => $container->container_id,
                'to_area' => 'stack',
                'to_containerId' => $toContainer->container_id,
                'order_area' => '',
            ],
            [
                'warehouse_id' => 2,
                'barcode' => $commodity->barCode,
                'commodity_id' => $commodity->id,
                'count' => 5,
                'from_area' => $container->storage_area,
                'from_containerId' => $container->container_id,
                'to_area' => 'stack',
                'to_containerId' => $toContainer->container_id,
                'order_area' => '',
            ],
            [
                'warehouse_id' => 2,
                'barcode' => $commodity->barCode,
                'commodity_id' => $commodity->id,
                'count' => 5,
                'from_area' => $container->storage_area,
                'from_containerId' => $container->container_id,
                'to_area' => 'stack',
                'to_containerId' => $toContainer->container_id,
                'order_area' => '',
            ]
        ], $resp);
    }

    public function testHandleWhenRule5()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'barCode' => 'BARCODE003',
            'SKU' => 'SKU003',
        ]);
        $this->commodityWarehouseCreateOrUpdate([
            'warehouse_id' => 2,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $commodity->id,
        ]);
        $container = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 2,
            'storage_area' => Warehouse::AREA_RACK,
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
            'count' => 1,
            'mounted_count' => 1,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => 2,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'box_id' => $box->id,
        ]);
        $container->take_batch_id = $batch->id;
        $container->take_batch_time = $batch->put_on_at;
        $container->save();

        factory(WarehouseStorage::class)->create([
            'commodity_id' => null,
            'warehouse_id' => 2,
            'storage_area' => Warehouse::AREA_STACK,
        ]);
        $toContainer = WarehouseStorage::query()->where([
            'commodity_id' => null,
            'warehouse_id' => 2,
            'storage_area' => Warehouse::AREA_STACK,
        ])->orderBy('id')->first();

        //库位,所在层,储位号码,条码,产品数量
        $data = [
            [
                'B1-1-1',
                '1',
                $toContainer->container_id,
                $commodity->barCode,
                $commodity->warehouseMountedCountRealTime(2)
            ]
        ];

        $command = new CommodityTransferCommand();
        // Mock 设置 protected output 属性 为 ConsoleOutput
        $reflector = new \ReflectionClass($command);
        $property = $reflector->getProperty('output');
        $property->setAccessible(true);
        $consoleOutput = new ConsoleOutput();
        $property->setValue($command, $consoleOutput);
        $resp = $command->rule5($data);
        $this->assertIsArray($resp);
        $this->assertCount(1, $resp);
        $this->assertEquals([
            [
                'warehouse_id' => 2,
                'barcode' => $commodity->barCode,
                'commodity_id' => $commodity->id,
                'count' => 1,
                'from_area' => $container->storage_area,
                'from_containerId' => $container->container_id,
                'to_area' => 'stack',
                'to_containerId' => $toContainer->container_id,
                'order_area' => '',
            ]
        ], $resp);
    }
}
