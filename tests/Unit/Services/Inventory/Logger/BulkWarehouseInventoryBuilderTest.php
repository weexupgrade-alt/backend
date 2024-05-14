<?php

namespace Tests\Unit\Services\Inventory\Logger;

use App\BulkCommodity;
use App\BulkWarehouseInventoryLog;
use App\Services\Inventory\Logger\BulkWarehouseInventoryBuilder;
use Tests\TestCase;

class BulkWarehouseInventoryBuilderTest extends TestCase
{
    public function testCheckAndSaveOld()
    {
        $builder = new BulkWarehouseInventoryBuilder('container', 'test');
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
        });
        $bulkCommodity = factory(BulkCommodity::class)->create();

        $param = [
            'event' => 1,
            'warehouse_id' => 1,
            'change_method' => 1,
            'add_quantity' => 1,
            'deduce_quantity' => 1,
            'before_quantity' => 1,
            'after_quantity' => 1,
            'commodity_id' => $bulkCommodity->id,
            'commodity_name' => 1,
            'commodity_barcode' => 1,
            'container_id' => 1,
            'container' => 1,
            'user_id' => 1,
        ];

        $new = BulkWarehouseInventoryLog::build($param);
        $builder->checkAndSaveOld($new, $param, $bulkCommodity);
        $this->expectOutputString('');

        $param['event'] = 2;
        $builder->checkAndSaveOld($new, $param, $bulkCommodity);
        $this->expectOutputString('');

        // 断言：由于 saveToOld 置为 false , 则 bulk_warehouse_inventory_logs 表没有数据
        $this->assertDatabaseCount('v2_warehouse_inventory_logs', 0);
    }
}
