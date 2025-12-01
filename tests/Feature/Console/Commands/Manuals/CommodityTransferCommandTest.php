<?php

namespace Tests\Feature\Console\Commands\Manuals;

use App\Commodity;
use App\CommodityWarehouse;
use App\Console\Commands\Manuals\CommodityTransferCommand;
use App\InventoryLog;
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
}
