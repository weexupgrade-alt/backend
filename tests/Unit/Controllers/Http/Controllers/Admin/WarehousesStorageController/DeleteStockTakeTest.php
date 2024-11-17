<?php

namespace Http\Controllers\Admin\WarehousesStorageController;

use App\InboundOrderStocktake;
use Tests\Unit\UnitTestCase;

class DeleteStockTakeTest extends UnitTestCase
{
    /**
     * 测试删除清点单
     */
    public function testDeleteStockTake()
    {
        $route = 'admin.warehouse-storage.delete';
        $stock = factory(InboundOrderStocktake::class)->create();

        $response = $this->adminSignIn()->delete(route($route, ['id' => $stock->id]));
        $response->assertOk();
        $stock->refresh();
        $this->assertNotNull($stock->deleted_at);

        $this->artisan('ones:permissions:add-permissions-to-role-bulk-warehouse-20240719')->assertSuccessful();
    }
}
