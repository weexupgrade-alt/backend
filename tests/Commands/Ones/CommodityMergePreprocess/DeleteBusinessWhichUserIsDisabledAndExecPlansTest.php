<?php

namespace Tests\Commands\Ones\CommodityMergePreprocess;

use App\BulkOutboundOrder;
use App\BulkWarehouseEntry;
use App\Commodity;
use App\CommodityPlan;
use App\Models\WarehouseStorageTask;
use App\OrderItem;
use App\OutboundOrder;
use App\ReturnOrder;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryError;
use App\User;
use App\Warehouse;
use App\WarehouseEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;

class DeleteBusinessWhichUserIsDisabledAndExecPlansTest extends FeatureTestCase
{
    use RefreshDatabase;

    private $user = null;

    public function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $user = User::query()->first();
        $this->user = $user;
    }

//    public function testDeleteBusinessWhichUserIsDisabledAndExecPlansSuccess()
//    {
//        $plans = [];
//        $warehouseEntries = [];
//        $bulkWarehouseEntries = [];
//        $orders = [];
//        $bulkOutboundOrders = [];
//        $warehouseStorageTasks = [];
//        $returnPlanOrders = [];
//        $returnOrders = [];
//        $returnPlanEntryErrors = [];
//        $warehouse = Warehouse::query()->first();
//        for ($i = 0; $i < 10; $i++) {
//            $user = factory(User::class)->create([
//                'state' => 'disabled',
//                'default_warehouse' => $warehouse->id,
//            ]);
//
//            for ($j = 0; $j < 10; $j++) {
//                $commodity = factory(Commodity::class)->create([
//                    'user_id' => $user->id,
//                ]);
//
//                // 创建未完成的业务
//                $warehouseEntry = factory(WarehouseEntry::class)->create([
//                    'user_id' => $user->id,
//                    'warehouse_id' => $user->default_warehouse,
//                    'state' => WarehouseEntry::STATE_DRAFT,
//                ]);
//                $warehouseEntries[] = $warehouseEntry->id;
//
//                $bulkWarehouseEntry = factory(BulkWarehouseEntry::class)->create([
//                    'user_id' => $user->id,
//                    'warehouse_id' => $user->default_warehouse,
//                    'state' => BulkWarehouseEntry::STATE_DRAFT,
//                ]);
//                $bulkWarehouseEntries[] = $bulkWarehouseEntry->id;
//
//                $outboundOrder = factory(OutboundOrder::class)->create([
//                    'user_id' => $user->id,
//                    'warehouse_id' => $user->default_warehouse,
//                    'state' => OutboundOrder::STATE_DRAFT,
//                ]);
//
//                factory(OrderItem::class)->create([
//                    'orderable_id' => $outboundOrder->id,
//                    'commodity_id' => $commodity->id,
//                    'count' => 10,
//                ]);
//                $orders[] = $outboundOrder->id;
//
//                $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create([
//                    'user_id' => $user->id,
//                    'warehouse_id' => $user->default_warehouse,
//                    'state' => BulkOutboundOrder::STATE_DRAFT,
//                ]);
//                $bulkOutboundOrders[] = $bulkOutboundOrder->id;
//
//                $warehouseStorageTask = factory(WarehouseStorageTask::class)->create([
//                    'user_id' => $user->id,
//                    'warehouse_id' => $user->default_warehouse,
//                    'status' => WarehouseStorageTask::STATUS_ON_SHELF,
//                ]);
//                $warehouseStorageTasks[] = $warehouseStorageTask->id;
//
//                $returnPlanOrder = factory(ReturnPlanEntry::class)->create([
//                    'user_id' => $user->id,
//                    'warehouse_id' => $user->default_warehouse,
//                    'state' => ReturnPlanEntry::STATE_DRAFT,
//                ]);
//                $returnPlanOrders[] = $returnPlanOrder->id;
//
//                // $returnOrder = factory(ReturnOrder::class)->create([
//                //     'user_id' => $user->id,
//                //     'warehouse_id' => $user->default_warehouse,
//                //     'state' => ReturnOrder::STATE_DRAFT,
//                // ]);
//                // $returnOrders[] = $returnOrder->id;
//
//                // $returnPlanEntryError = factory(ReturnPlanEntryError::class)->create([
//                //     'user_id' => $user->id,
//                //     'state' => ReturnPlanEntryError::STATE_WAITING_FOR_BARCODE_CHANGE,
//                // ]);
//                // $returnPlanEntryErrors[] = $returnPlanEntryError->id;
//
//                // 创建删除计划
//                $plan = factory(CommodityPlan::class)->create([
//                    'user_id' => $user->id,
//                    'from_commodity_id' => $commodity->id,
//                    'to_commodity_id' => $commodity->id,
//                    'plan_type' => CommodityPlan::PLAN_TYPE_DELETE,
//                    'state' => CommodityPlan::STATE_WAITING_FOR_BUSINESS_END
//                ]);
//                $plans[] = $plan;
//            }
//        }
//
//        $this->artisan('ones:commodityMergePreprocess:delete-business-which-user-is-disabled-and-exec-plans --save=1')
//             ->expectsOutput('所有已禁用客户「等待业务完成」的删除计划确认完成')
//             ->assertExitCode(0);
//
//        foreach ($plans as $plan) {
//            $plan->refresh();
//            // 断言计划已完成
//            $this->assertEquals(CommodityPlan::STATE_PROCESSED, $plan->state);
//
//            // 断言来源产品在唯一产品表
//            $this->assertNotNull($plan->fromCommodity->deleted_at);
//            $this->assertNotNull($plan->toCommodity->deleted_at);
//        }
//
//        foreach ($warehouseEntries as $id) {
//            $warehouseEntry = WarehouseEntry::query()->withTrashed()->find($id);
//            $this->assertNotNull($warehouseEntry->deleted_at);
//        }
//
//        foreach ($bulkWarehouseEntries as $id) {
//            $bulkWarehouseEntry = BulkWarehouseEntry::query()->withTrashed()->find($id);
//            $this->assertNotNull($bulkWarehouseEntry->deleted_at);
//        }
//
//        foreach ($orders as $id) {
//            $order = OutboundOrder::query()->withTrashed()->find($id);
//            $this->assertNotNull($order->deleted_at);
//        }
//
//        foreach ($bulkOutboundOrders as $id) {
//            $bulkOutboundOrder = BulkOutboundOrder::query()->withTrashed()->find($id);
//            $this->assertNotNull($bulkOutboundOrder->deleted_at);
//        }
//
//        foreach ($warehouseStorageTasks as $id) {
//            $this->assertEquals(0, WarehouseStorageTask::query()->where('id', $id)->count());
//        }
//
//        foreach ($returnPlanOrders as $id) {
//            $returnPlanOrder = ReturnPlanEntry::query()->withTrashed()->find($id);
//            $this->assertNotNull($returnPlanOrder->deleted_at);
//        }
//
//        foreach ($returnOrders as $id) {
//            $returnOrder = ReturnOrder::query()->withTrashed()->find($id);
//            $this->assertNotNull($returnOrder->deleted_at);
//        }
//
//
//        foreach ($returnPlanEntryErrors as $id) {
//            $returnPlanEntryError = ReturnPlanEntryError::query()->withTrashed()->find($id);
//            $this->assertNotNull($returnPlanEntryError->deleted_at);
//        }
//    }
}
