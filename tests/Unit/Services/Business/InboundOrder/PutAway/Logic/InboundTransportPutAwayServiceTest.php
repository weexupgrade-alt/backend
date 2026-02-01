<?php

namespace Services\Business\InboundOrder\PutAway\Logic;

use App\AdminUser;
use App\Commodity;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\InboundOrderStocktake;
use App\Models\InboundOrderStocktakeBox;
use App\Services\Business\InboundOrder\PutAway\PutAwayService;
use App\Warehouse;
use App\WarehouseStorage;
use Tests\TestCase;

class InboundTransportPutAwayServiceTest extends TestCase
{
    public function testRunSuccess()
    {
        $commodity1 = factory(Commodity::class)->create();
        // 整理测试数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'is_transport' => true,
            'is_truck' => false,
            'entry_type' => InboundOrder::TYPE_EXPRESS,
            'is_official_shipper' => false,
            'has_live_unloading_charge' => false,
            'container_standard' => '',
            'arrived_truck_count' => 0
        ]);
        $entry->state = InboundOrder::STATE_SHIPPING;
        $entry->save();
        $warehouseEntryBoxs = factory(InboundOrderBox::class, 2)->create([
            'entry_id' => $entry->id,
            'state' => InboundOrderBox::STATE_WAIT,
        ]);
        foreach ($warehouseEntryBoxs as $box) {
            factory(InboundOrderBoxItem::class)->create([
                'box_id' => $box->id,
                'commodity_id' => $commodity1,
                'mounted_count' => 0,
                'real_count' => 0,
                'put_on_at' => null,
                'count' => 4,
            ]);
        }

        $entryBoxs = [$warehouseEntryBoxs[0], $warehouseEntryBoxs[1]];


        $userId = 80000;
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
            'source' => InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT,
            'source_id' => $entry->id,
            'is_transport' => true,
            'load_type' => $entry->load_type,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        //清点箱子
        $stockTakeBoxItems = [];
        foreach ($warehouseEntryBoxs as $box) {
            $stockTakeBoxItem = factory(InboundOrderStocktakeBox::class)->create([
                'stocktake_id' => $stockTake->id,
                'user_id' => $userId,
                'box_id' => $box->id,
            ]);
            $stockTakeBoxItems[] = $stockTakeBoxItem;
        }

        $stockTakeBoxItem1 = $stockTakeBoxItems[0];
        $stockTakeBoxItem2 = $stockTakeBoxItems[1];

        $storage = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->orderBy('id')
            ->first();
        $storage->is_full = false;
        $storage->save();
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBoxItem1->box_id . ',' . $stockTakeBoxItem2->box_id,
                    "storage_area" => $storage->storage_area,
                    "container_id" => $storage->container_id,
                    "is_full" => false,
                ],
            ],
        ];

        // 模拟登陆， 拿取管理员id
        $adminUser = AdminUser::find(1);
        $token = auth()->login($adminUser);
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $token
        ]);
        $service = PutAwayService::getService('inbound_transport_put_away', $requestData);
        $service->handle();

        $storage->refresh();
        $this->assertEquals($storage->is_full, false);
        //头程完成状态
        $entry->refresh();
        $this->assertEquals($entry->state, InboundOrder::STATE_ON_SHELVES);
        //验证item_real_count
        $this->assertEquals($entry->item_real_count, 8);
        //验证box状态和item数据
        foreach ($entryBoxs as $box) {
            $box->refresh();
            $this->assertNotNull($box->items);
            $this->assertEquals($box->state, InboundOrderBox::STATE_CHECKED);
            foreach ($box->items as $item) {
                $item->refresh();
                $this->assertNotNull($item->put_on_at);
                $this->assertEquals($item->real_count, 4);
            }
        }
    }
}
