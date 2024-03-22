<?php

namespace Commands\Ones;

use App\BulkCommodity;
use App\BulkCommodityWarehouse;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryItem;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkStorageHistory;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\CommodityWarehouse;
use App\Console\Commands\Ones\StatisticRepeatLockStockCommoditiesCommand;
use App\Jobs\Inventory\AvaiInventoryIncreaseJob;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\OrderItem;
use App\OutboundOrder;
use App\ReturnOrder;
use App\User;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Support\Facades\Bus;
use ReflectionClass;
use Tests\FeatureTestCase;

class AddPutOnAtForReturnOrdersCommandTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $user = User::query()->first();
        $this->user = $user;
    }

    public function testHandle()
    {
        $order = factory(ReturnOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'created_at' => now(),
            // updated_at 为一个随机时间
            'updated_at' => now()->addDays(rand(1, 10))->toDateTimeString(),
        ]);
        $order->state = ReturnOrder::STATE_FINISHED;
        $order->save();
        $this->artisan('add:put-on-at-for-return-orders')
            ->expectsOutput('开始添加上架时间')
            ->expectsOutput('添加上架时间完成')
            ->assertExitCode(0);
        $order->refresh();
        $this->assertEquals($order->updated_at, $order->put_on_at);
    }
}
