<?php

namespace Services\Business\InboundOrder\ShelvesStorage\Logic;

use App\AdminUser;
use App\Commodity;
use App\InboundOrder;
use App\InboundOrderStocktake;
use App\InboundOrderStocktakeItem;
use App\Services\Business\InboundOrder\ShelvesStorage\ShelvesStorageService;
use Tests\TestCase;

class ShelvesForStockTakeServiceTest extends TestCase
{
    public function testRunSuccess()
    {
        // 模拟登陆， 拿取管理员id
        $adminUser = AdminUser::find(1);
        $token = auth()->login($adminUser);
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $token
        ]);

        // 整理数据，
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $inboundOrder = factory(InboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => 'printed',
            'source' => InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'source_id' => $inboundOrder->id,
            'user_id' => 80000,
            'is_robot_job' => false,
        ]);
        // 清点详情
        $stockTakeItem = factory(InboundOrderStocktakeItem::class)->create([
            'stocktake_id' => $stockTake->id,
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'count' => 2,
            'user_id' => 80000,
            'put_item_count' => 0,
        ]);

        $requestData = [
            'stocktake_id' => $stockTake->id,
            'warehouse_id' => 1,
        ];

        $service = ShelvesStorageService::getService('stocktake', $requestData);
        $result = $service->handle();

        $this->assertCount(2, $result['data']);
    }
}
