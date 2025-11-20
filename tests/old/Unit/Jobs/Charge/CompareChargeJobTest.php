<?php

namespace Tests\old\Unit\Jobs\Charge;

use App\Commodity;
use App\Exceptions\LogicException;
use App\InboundOrder;
use App\Jobs\Charge\CompareChargeJob;
use App\OrderAddress;
use App\OutboundOrder;
use App\PutawayWarehouseCommodityBatch;
use App\PutawayWarehouseStorageBatch;
use App\ReturnOrder;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryError;
use App\Services\Business\Charge\Manager\PutCommodityBatchManager;
use App\Services\Business\Charge\Manager\ReturnStorageHistoryManager;
use App\Services\Business\Charge\Manager\TransportStorageHistoryManager;
use App\Services\Business\Charge\Schedule\ScheduleCommodityStorage;
use App\Services\Business\Charge\Schedule\ScheduleTransportStorageHistory;
use App\Services\Internal\Notify\Feishu;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use App\WarehouseStorageHistory;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\old\TestCase;
use Tests\old\Traits\MockData;

// @codingStandardsIgnoreStart
class CompareChargeJobTest extends TestCase
{
    use DatabaseTransactions;
    use MockData;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        // mock user_panel service 数据
        $this->mock("user_panel", function ($mock) {

            //第一次用户状态返回active 第二次返回limited
            $mock->shouldReceive('getUser')->withAnyArgs()->andReturn(
                [
                    'status' => 'active'
                ],
            );
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn(
                $this->getChargeNamesMockData()
            );
            $mock->shouldReceive('getOneDiscount')->withAnyArgs();
            $mock->shouldReceive('changeUserStatus')->withAnyArgs();
            $mock->shouldReceive('pay')->withAnyArgs()->andThrow(LogicException::class, '余额或信用额度不足'); // @codingStandardsIgnoreLine
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getChargePackages')->withAnyArgs()->andReturn([]);
        });
        // mock Fei Shu 通知
        $this->mock(Feishu::class, function ($mock) {
            $mock->shouldReceive('sendNotifyText')->withAnyArgs();
        });

        // mock message service
        $this->mock('message_server', function ($mock) {
            $mock->shouldReceive('createMessage')->withAnyArgs()->andReturn([]);
        });
    }

    /**
     * 测试正常情况 - 出库单
     */
    public function testOutboundOrder(): void
    {
        Queue::fake();
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class
        ]);
        $order->changeState(OutboundOrder::STATE_UNCHARGED);
        $manager = $order->getChargeManager();
        $manager->doChargeSuccess();
        Queue::assertPushedOn('compare-charge', CompareChargeJob::class);
    }
    /**
     * 测试正常情况 - 官方入库单
     */
    public function testOfficialInboundOrder(): void
    {
        Queue::fake();
        $order = factory(InboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'is_official_shipper' => true,
            'entry_type' => $this->faker->randomElement([
                InboundOrder::TYPE_FULL,
                InboundOrder::TYPE_PARTLY,
            ]),
            'container_standard' => $this->faker->randomElement([
                '20GP','40GP','40HQ','45HQ'
            ]),
        ]);
        $order->setChargeType(InboundOrder::CHARGE_UNLOADING);
        $manager = $order->getChargeManager();
        $manager->doChargeSuccess();
        Queue::assertPushedOn('compare-charge', CompareChargeJob::class);
    }
    /**
     * 测试正常情况 - 三方入库单
     */
    public function testThirdInboundOrder(): void
    {
        Queue::fake();
        $order = factory(InboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'is_official_shipper' => false,
            'entry_type' => $this->faker->randomElement([
                InboundOrder::TYPE_FULL,
                InboundOrder::TYPE_PARTLY,
            ]),
            'container_standard' => $this->faker->randomElement([
                '20GP','40GP','40HQ','45HQ'
            ]),
        ]);
        $order->setChargeType(InboundOrder::CHARGE_UNLOADING);
        $manager = $order->getChargeManager();
        $manager->doChargeSuccess();
        Queue::assertPushedOn('compare-charge', CompareChargeJob::class);
    }
    /**
     * 测试正常情况 - 退件订单
     */
    public function testReturnOrder(): void
    {
        Queue::fake();
        $order = factory(ReturnOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => ReturnOrder::class
        ]);
        $manager = $order->getChargeManager();
        $manager->doChargeSuccess();
        Queue::assertPushedOn('compare-charge', CompareChargeJob::class);
    }
    /**
     * 测试正常情况 - 退仓订单
     */
    public function testReturnPlanEntry(): void
    {
        Queue::fake();
        $order = factory(ReturnPlanEntry::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        $manager = $order->getChargeManager();
        $manager->doChargeSuccess();
        Queue::assertPushedOn('compare-charge', CompareChargeJob::class);
    }
    /**
     * 测试正常情况 - 退仓错误订单
     */
    public function testReturnPlanEntryError(): void
    {
        Queue::fake();
        $order = factory(ReturnPlanEntryError::class)->create([
            'user_id' => 80000,
        ]);
        $manager = $order->getChargeManager();
        $manager->doChargeSuccess();
        Queue::assertPushedOn('compare-charge', CompareChargeJob::class);
    }
    /**
     * 测试正常情况 - 转运仓储
     */
    public function testPutCommodityBatch(): void
    {
        Queue::fake();
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $container = factory(WarehouseStorage::class)->create([
            'type' => 'box',
            'user_id' => $commodity->user_id,
            'source' => 'bulk_warehouse_entry',
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 1000,
            'is_transport' => false,
        ]);
        $putStoragePatch = factory(PutawayWarehouseStorageBatch::class)->create([
            'user_id' => $commodity->user_id,
            'warehouse_id' => 1,
        ]);
        $putCommodityBatch = factory(PutawayWarehouseCommodityBatch::class)->create([
            'commodity_id' => $commodity->id,
            'parent_batch_id' => $putStoragePatch->id,
        ]);
        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container->id,
        ]);
        $boxItem = factory(WarehouseStorageBoxCommodity::class)->create([
            'mounted_count' => 10,
            'deleted_at' => null,
            'box_id' => $box->id,
            'commodity_id' => $commodity->id,
            'storage_batch_id' => $putStoragePatch->id,
            'storage_area' => Warehouse::AREA_RACK,
            'warehouse_id' => $container->warehouse_id,
            'container_id' => $container->container_id,
            'last_executed_at' => null,
        ]);
        factory(WarehouseStorageHistory::class)->create([
            'type' => 'box',
            'source' => 'bulk_warehouse_entry',
            'container_id' => $container->id,
            'released_at' => null,
        ]);
        $manager = new PutCommodityBatchManager($putCommodityBatch);
        $manager->setMeta(['warehouse_id' => 1]);

        $scheduleServer = \Mockery::mock(ScheduleCommodityStorage::class);
        $scheduleServer->shouldReceive('getScheduleDate')->withAnyArgs()->andReturn(date('Y-m-d', strtotime('-1 day')));
        $manager->setScheduleService($scheduleServer);
        $manager->doChargeSuccess();
        Queue::assertPushedOn('compare-charge', CompareChargeJob::class);
    }
    /**
     * 测试正常情况 - 转运仓储
     */
    public function testTransportStorage(): void
    {
        Queue::fake();
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
        ]);
        $bulkWarehouseStorage = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => WarehouseStorage::TYPE_TRANSPORT_BOX,
            'user_id' => $commodity->user_id,
        ]);
        $bulkStorageBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
        ]);
        $bulkStorageBoxItem = factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $bulkStorageBox->id,
            'mounted_count' => 1,
            'user_id' => $commodity->user_id,
            'container_id' => $bulkWarehouseStorage->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
        ]);
        $bulkStorageHistory = factory(WarehouseStorageHistory::class)->create([
            'type' => WarehouseStorage::TYPE_TRANSPORT_BOX,
            'container_id' => $bulkWarehouseStorage->id,
            'user_id' => $commodity->user_id,
            'released_at' => null,
            'last_executed_at' => null,
            'held_at' => Carbon::now()->subDays(400),
        ]);
        $schedule = Mockery::mock(ScheduleTransportStorageHistory::class)->makePartial();
        $schedule->shouldReceive('getScheduleDate')->andReturn(Carbon::now()->format('Y-m-d'));
        $manager = new TransportStorageHistoryManager($bulkStorageHistory);
        $this->setPrivateValue($manager, 'scheduleService', $schedule);
        $manager->setMeta(['warehouse_id' => 1]);
        $manager->doChargeSuccess();
        Queue::assertPushedOn('compare-charge', CompareChargeJob::class);
    }
    /**
     * 测试比较Job运行
     */
    public function testJobRun(): void
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        $job = new CompareChargeJob(null, 0, []);
        $code = $job->handle();
        $this->assertEquals(0, $code);
        $job = new CompareChargeJob($order, 0, []);
        $code = $job->handle();
        $this->assertEquals(0, $code);
    }
    /**
     *  退仓获取正确的Manager
     */
    public function testReturnPlanEntryGetManagerSuccess(): void
    {
        // 构建退仓数据 T_Oversize
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
            'width' => 150,
            'height' => 150,
            'weight' => 150,
            'length' => 150,
        ]);
        $bulkWarehouseStorage = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => WarehouseStorage::TYPE_BOX,
            'user_id' => $commodity->user_id,
            'is_transport' => false,
        ]);
        $bulkStorageBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
        ]);
        // 创建大宗批次
        $bulkPutBatch = factory(PutawayWarehouseStorageBatch::class)->create([
            'source' => WarehouseStorage::SOURCE_RETURN_PLAN_ENTRY,
        ]);
        $bulkPutCommodityBatch = factory(PutawayWarehouseCommodityBatch::class)->create([
            'parent_batch_id' => $bulkPutBatch->id,
            'commodity_id' => $commodity->id,
        ]);
        factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $bulkStorageBox->id,
            'mounted_count' => 1,
            'storage_batch_id' => $bulkPutBatch->id,
            'container_id' => $bulkWarehouseStorage->container_id,
            'warehouse_id' => $bulkWarehouseStorage->warehouse_id,
            'storage_area' => $bulkWarehouseStorage->storage_area,
            'put_on_at' => Carbon::now()->subDays(100),
            'last_executed_at' => Carbon::now()->subDays(100),
        ]);
        factory(WarehouseStorageHistory::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
            'user_id' => $commodity->user_id,
            'released_at' => null,
            'last_executed_at' => null,
            'type' => 'box',
        ]);

        $job = new CompareChargeJob($bulkPutCommodityBatch, 0, []);
        $job->handle();
        $this->assertInstanceOf(ReturnStorageHistoryManager::class, $job->manager);
    }
    /**
     * 转运仓储获取正确的Manager
     */
    public function testTransportStorageGetManagerSuccess(): void
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
        ]);
        $bulkWarehouseStorage = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => WarehouseStorage::TYPE_TRANSPORT_BOX,
            'user_id' => $commodity->user_id,
        ]);
        $bulkStorageBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
        ]);
        $bulkStorageBoxItem = factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $bulkStorageBox->id,
            'mounted_count' => 1,
            'user_id' => $commodity->user_id,
            'container_id' => $bulkWarehouseStorage->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
        ]);
        $bulkStorageHistory = factory(WarehouseStorageHistory::class)->create([
            'type' => WarehouseStorage::TYPE_TRANSPORT_BOX,
            'container_id' => $bulkWarehouseStorage->id,
            'user_id' => $commodity->user_id,
            'released_at' => null,
            'last_executed_at' => null,
            'held_at' => Carbon::now()->subDays(400),
        ]);

        $job = new CompareChargeJob($bulkStorageHistory, 0, []);
        $job->handle();
        $this->assertInstanceOf(TransportStorageHistoryManager::class, $job->manager);
    }
}

// @codingStandardsIgnoreEnd
