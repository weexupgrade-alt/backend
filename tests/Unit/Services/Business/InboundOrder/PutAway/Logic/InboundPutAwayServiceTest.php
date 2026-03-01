<?php

namespace Services\Business\InboundOrder\PutAway\Logic;

use App\AdminUser;
use App\Commodity;
use App\InboundOrder;
use App\InboundOrderStocktake;
use App\InboundOrderStocktakeItem;
use App\Services\Business\InboundOrder\PutAway\PutAwayService;
use App\Warehouse;
use App\WarehouseStorage;
use Tests\TestCase;

class InboundPutAwayServiceTest extends TestCase
{
    public function testRunSuccess()
    {
        $commodity1 = factory(Commodity::class)->create();
        // 整理第一次上架数据
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();
        $item1 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity1->id,
            'count' => 20,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        // 查找一个流通区储位
        $storageRack = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_RACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();

        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => $storageRack->storage_area,
                    'container_id' => $storageRack->container_id,
                    'count' => 20,
                    'maxcount' => '100',
                    'stocktake_item_id' => $item1->id
                ],
            ]
        ];
        // 模拟登陆， 拿取管理员id
        $adminUser = AdminUser::find(1);
        $token = auth()->login($adminUser);
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $token
        ]);

        $service = PutAwayService::getService('inbound_put_away', $requestData);
        $service->handle();

        // 查看储位情况
        $storageRack->fresh();
        $this->assertEquals(20, $storageRack->total_mounted_count);
    }
}
