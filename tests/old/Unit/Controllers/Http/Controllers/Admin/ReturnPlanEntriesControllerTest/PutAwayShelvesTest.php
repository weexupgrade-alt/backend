<?php

namespace Tests\old\Unit\Controllers\Http\Controllers\Admin\ReturnPlanEntriesControllerTest;

use App\Commodity;
use App\InboundOrderStocktake;
use App\InboundOrderStocktakeItem;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryBoxItem;
use App\Warehouse;
use App\WarehouseStorage;
use Mockery\MockInterface;
use Tests\old\Unit\UnitTestCase;

// @codingStandardsIgnoreStart
class PutAwayShelvesTest extends UnitTestCase
{
    /**
     * 退仓上架流程测试
     * @test
     * @group return-plan-entries-put-away-shelves
     */
    public function testPutAwayShelves()
    {
        $this->mock('message_server', function (MockInterface $mock) {
            $mock->shouldReceive('createMessage')->withAnyArgs();
            $mock->shouldReceive('getMessage')->withAnyArgs();
            $mock->shouldReceive('getMergedMessage')->withAnyArgs()->andReturn(['data' => [], 'meta' => ['total' => 0]]);
            $mock->shouldReceive('getMergedMessageJsonFilter')->withAnyArgs()->andReturn(['data' => [], 'meta' => ['total' => 0]]);
            $mock->shouldReceive('getMessageList')->withAnyArgs()->andReturn(['data' => [], 'meta' => ['total' => 0]]);
            $mock->shouldReceive('sendGetRequest')->withAnyArgs();
            $mock->shouldReceive('sendPostRequest')->withAnyArgs();
        });
        // 整理一些基础信息
        $url = 'admin.return-plan-entries.put-away-shelves';
        $userId = 80000;
        $warehouseId = 1;
        $trackingNumber = 'tracking-number-001';
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId,
        ]);

        // 创建一个退仓头程
        $entry = factory(ReturnPlanEntry::class)->create([
            'user_id' => $userId,
            'is_truck' => true,
            'is_inbound_first' => true,
            'warehouse_id' => $warehouseId,
        ]);
        // 创建退仓箱子
        $entryBox = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $entry->id,
            'trackingNumber' => $trackingNumber,
            'is_inbound_first' => true,
        ]);
        // 创建箱子物品
        $entryBoxItem = factory(ReturnPlanEntryBoxItem::class)->create([
            'count' => 2,
            'commodity_id' => $commodity->id,
            'box_id' => $entryBox->id,
            'mounted_count' => 2,
        ]);

        // 创建清点数据
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'source_id' => $entry->id,
            'source' => InboundOrderStocktake::SOURCE_TYPE_RETURN_PLAN,
            'has_live_unloading_charge' => true,
            'user_id' => $userId,
        ]);
        $stockTakeItem = factory(InboundOrderStocktakeItem::class)->create([
            'stocktake_id' => $stockTake->id,
            'commodity_id' => $commodity->id,
            'warehouse_id' => $warehouseId,
            'count' => 2,
            'entry_max_count' => 2,
            'user_id' => $userId,
            'box_id' => $entryBox->id,
            'put_item_count' => 0,
        ]);

        // 找一个储位
        $storage = factory(WarehouseStorage::class)->create([
            'allow_type' => 'all',
            'storage_area' => Warehouse::AREA_STACK,
            'warehouse_id' => $warehouseId,
            'commodity_id' => null,
        ]);

        $requestData = [
            'shelves_data' => [
                [
                    'commodity_id' => $commodity->id,
                    'container_id' => $storage->container_id,
                    'count' => 2,
                    'maxcount' => 3,
                    'SKU' => $commodity->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                    'stocktake_item_id' => $stockTakeItem->id,
                ]
            ],
            'stocktake_id' => $stockTake->id,
            'isInboundFirst' => true,
        ];
        // 开始走上架流程
        $response = $this->adminSignIn()->post(route($url), $requestData);
        $response->assertOk();

        $entryBox->refresh();
    }
}
// @codingStandardsIgnoreEnd
