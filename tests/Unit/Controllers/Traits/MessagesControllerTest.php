<?php

namespace Tests\Unit\Controllers\Traits;

use App\BulkCommodity;
use App\BulkWarehouseInventoryLog;
use App\BulkWarehouseStorage;
use App\Http\Controllers\Traits\MessagesController;
use App\InventoryLog;
use App\User;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;

class MessagesControllerTest extends FeatureTestCase
{
    use MessagesController;

    /**
     * 测试 findSourcePosition 方法能从日志中找到储位
     */
    public function testFindSourcePositionFromLog()
    {
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $user = User::query()->first();
        $warehouseId = 1;

        $commodity = factory(BulkCommodity::class)->create([
            'user_id' => $user->id,
            'barCode' => 'rem',
            'state' => 'enabled',
        ]);
        $container = factory(BulkWarehouseStorage::class)->create([
            'type' => 'box',
            'warehouse_id' => $warehouseId,
            'user_id' => $user->id,
            'source' => null,
        ]);
        factory(BulkWarehouseInventoryLog::class)->create([
            'event' => InventoryLog::EVENT_BULK_STORAGE_CHANGE,
            'warehouse_id' => $warehouseId,
            'change_method' => InventoryLog::CHANGE_METHOD_BULK_RETURN_ERROR_MATCHED,
            'add_quantity' => 1,
            'after_quantity' => 1,
            'commodity_id' => 1,
            'meta' => [
                'change-type' => 'outbound',
                'commodity_id' => $commodity->id,
                'container_id' => $container->id    ,
            ]
        ]);

        $sourcePosition = $this->findSourcePosition($commodity->id);
        $this->assertEquals($sourcePosition, $container->join_container_id . "($warehouseId)");
    }
}
