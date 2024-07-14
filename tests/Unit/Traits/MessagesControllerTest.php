<?php

namespace Tests\Unit\Traits;

use App\BulkStorageBoxItem;
use App\BulkWarehouseInventoryLog;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\Http\Controllers\Admin\MessagesController;
use App\InventoryLog;
use App\Traits\ChargeTable;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

class MessagesControllerTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    /**
     * @group message-find
     */
    public function testFindSourcePosition()
    {
        $commodity = factory(Commodity::class)->create();
        $container = factory(BulkWarehouseStorage::class)->create();
        $commodityId = $commodity->id;
        factory(BulkWarehouseInventoryLog::class)->create([
            'event' => InventoryLog::EVENT_BULK_STORAGE_CHANGE,
            'meta' => ['change-type' => 'outbound', 'commodity_id' => $commodity->id, 'container_id' => $container->id],
        ]);
        $messagesController = new MessagesController();
        $findPosition = $this->invokePrivateMethod($messagesController, "findSourcePosition", [$commodityId]);
        $this->assertEquals($container->join_container_id . "($container->warehouse_id)", $findPosition);
    }
}
