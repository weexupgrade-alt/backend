<?php

namespace Services\Business\InboundOrder\PutAway\Logic;

use App\AdminUser;
use App\Commodity;
use App\CommodityWarehouse;
use App\InventoryLog;
use App\Models\Acl\WarehouseCommodity;
use App\Models\Acl\WarehouseUser;
use App\PutawayWarehouseStorageBatch;
use App\Services\Business\InboundOrder\PutAway\PutAwayService;
use App\Warehouse;
use App\WarehouseInventoryLog;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Tests\TestCase;

class CommodityPutAwayServiceTest extends TestCase
{
    /**
     * 测试指定产品进行上架
     * @return void
     */
    public function testRunSuccess()
    {
        // 模拟登陆， 拿取管理员id
        $adminUser = AdminUser::find(1);
        $token = auth()->login($adminUser);
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $token
        ]);

        $warehouse = factory(Warehouse::class)->create();
        $warehouseId = $warehouse->id;

        // 整理测试数据
        $commodity1 = factory(Commodity::class)->create();
        factory(WarehouseStorage::class)->create([
            'storage_area' => Warehouse::AREA_RACK,
            'warehouse_id' => $warehouseId,
            'commodity_id' => null
        ]);
        // 查找一个流通区储位
        $storage = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_RACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', $warehouseId)
            ->orderBy('id')
            ->first();
        // 整理需要上架的商品数据
        $requestData = [
            'warehouse_id' => $warehouseId,
        ];
        $shelvesData = [
            [
                'commodity_id' => $commodity1->id,
                'SKU' => $commodity1->SKU,
                'storage_area' => $storage->storage_area,
                'container_id' => $storage->container_id,
                'count' => 20,
                'maxcount' => '20',
            ]
        ];
        $requestData['shelves_data'] = $shelvesData;

        $service = PutAwayService::getService('commodity', $requestData);
        $result = $service->handle();

        // 首次上架成功，查看一些相关数据是否成功写入
        // 首先查看储位是否被占用
        $storage->refresh();
        $this->assertEquals($commodity1->id, $storage->commodity_id);
        $this->assertEquals(20, $storage->maxcount);
        $this->assertEquals(20, $storage->total_mounted_count);
        // 批次是否成功被创建
        $warehouseStorageCommodity = WarehouseStorageBoxCommodity::query()
            ->where([
                'container_id' => $storage->container_id,
                'commodity_id' => $commodity1->id,
                'warehouse_id' => $warehouseId,
            ])
            ->first();

        if (empty($warehouseStorageCommodity)) {
            throw new \Exception('批次创建失败');
        }
        $this->assertEquals($warehouseStorageCommodity->id, $storage->take_batch_id);
        $this->assertEquals($warehouseStorageCommodity->put_on_at, $storage->take_batch_time);
        // 批次数据是否正确
        $this->assertEquals(InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY, $warehouseStorageCommodity->source);
        $this->assertEquals(20, $warehouseStorageCommodity->count);
        $this->assertEquals($warehouseStorageCommodity->source_id, $commodity1->id);
        $this->assertEquals($warehouseStorageCommodity->storage_area, $storage->storage_area);

        // 查看箱子数据是否正常写入
        $storage->refresh();
        $box = WarehouseStorageBox::query()->where('container_id', $storage->id)->first();
        if (empty($box)) {
            throw new \Exception('创建箱子失败');
        }
        $this->assertEquals($box->tracking_no, 'commodity-' . $storage->commodity_id);
        $this->assertEquals($box->tracking_no, 'commodity-' . $warehouseStorageCommodity->commodity_id);
        $this->assertEquals($box->id, $warehouseStorageCommodity->box_id);

        // 查看批次数据是否写入
        $batch = PutawayWarehouseStorageBatch::query()->where([
            'source' => InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY,
            'source_id' => $commodity1->id,
        ])->first();
        $this->assertNotNull($batch);
        $this->assertEquals($commodity1->user_id, $batch->user_id);
        $this->assertEquals($warehouseId, $batch->warehouse_id);

        // 老批次的 批次id查看是否插入
        $this->assertEquals($warehouseStorageCommodity->storage_batch_id, $batch->id);

        // 查看批次详情是否写入
        $batchItem = $batch->getCommodityBatch($storage->commodity_id);
        $this->assertNotNull($batchItem);
        $this->assertNotNull($batchItem->currency);

        // 查看下储位历史是否正常创建
        $history = $storage->currentHistory();
        $this->assertNotNull($history);
        $this->assertEquals(WarehouseStorage::TYPE_BOX, $history->type);
        $this->assertEquals($commodity1->user_id, $history->user_id);
        $this->assertEquals(InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY, $history->source);
        $this->assertEquals('USD', $history->currency);

        // 查看一下出入库日志
        $log = WarehouseInventoryLog::query()->orderByDesc('id')->first();
        $this->assertEquals(Warehouse::CONTAINER_AREA_TYPE_DEFAULT, $log->container_type);

        // 查看发货区域表是否正常创建
        $warehouseCommodityArea = CommodityWarehouse::query()
            ->where('commodity_id', $commodity1->id)
            ->where('warehouse_id', $warehouseId)
            ->first();
        if (empty($warehouseCommodityArea)) {
            throw new \Exception('生成发货区域失败');
        }
        $this->assertEquals(Warehouse::AREA_RACK, $warehouseCommodityArea->storage_area);

        // 仓库-产品关系，仓库客户关系是否建立
        $this->assertTrue(
            WarehouseCommodity::query()
                ->where([
                    'warehouse_id' => $warehouseId,
                    'commodity_id' => $commodity1->id,
                ])
                ->exists()
        );

        $this->assertTrue(
            WarehouseUser::query()
                ->where([
                    'warehouse_id' => $warehouseId,
                    'user_id' => $commodity1->user_id,
                ])
                ->exists()
        );
    }
}
