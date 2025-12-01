<?php

namespace Tests\old\Unit\Models;

use App\Exceptions\LogicException;
use App\Models\TruckInboundOrder;
use App\Models\TruckOutboundOrder;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Mockery\MockInterface;
use Tests\old\TestCase;
use Tests\old\Traits\MockData;

class TruckInboundOrderTest extends TestCase
{
    use WithFaker;
    use MockData;

    public function setUp(): void
    {
        parent::setUp();

        $this->seed(TestingSeeder::class);
        // TruckInboundOrderFactory 创建时默认仓库ID为1
        $defaultItems = config('truck_outbound_charge')[1];
        $changedItems = $defaultItems;
        foreach ($changedItems as &$item) {
            $item['price'] = $this->faker->numberBetween(100, 200);
        }
        $this->changedItems = $changedItems;
        $this->defaultItems = $defaultItems;
        $chargeNamesMockData = $this->getChargeNamesMockData();
        $this->panelMock = $this->mock('user_panel', function (MockInterface $mock) use ($chargeNamesMockData) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs()->andReturn([]);
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn($chargeNamesMockData);
        });
    }
    /**
     * 入单卸柜费获取成功
     * @group TruckService
     */
    public function testInboundGetManipulateChargeItemSuccess()
    {
        $this->panelMock->shouldReceive('getTruckChargesWithDefault')->withAnyArgs()->andReturn();
        $inbound = factory(TruckInboundOrder::class)->create();
        $item = $inbound->getUnloadingChargeItem();
        $this->assertEquals($item['price'], $item['final_price']);
    }
    /**
     * 入单获取费用表失败
     * @group TruckService
     */
    public function testInboundGetDefaultChargeItemsFail()
    {
        $this->panelMock->shouldReceive('getTruckChargesWithDefault')->withAnyArgs()->andReturn();
        $inbound = factory(TruckInboundOrder::class)->create();
        $inbound->changeState(TruckInboundOrder::STATE_SUBMITTED);
        $this->expectExceptionMessage("库内操作单价格表出错");
        $inbound->getDefaultChargeItems();
    }
    /**
     * 入单获取卸柜费失败
     * @group TruckService
     */
    public function testInboundGetChargeTableFail()
    {
        $this->panelMock->shouldReceive('getTruckChargesWithDefault')->withAnyArgs()->andReturn();
        $outbound = factory(TruckOutboundOrder::class)->create();
        $inbound = $outbound->inboundOrder;
        $this->expectException(LogicException::class);  // 收费项目不能为空
        $inbound->getChargeTable();
    }
    /**
     * 送货单创建后，草稿状态修改报价
     * @group TruckService
     */
    public function testInboundDraftStateChangeChargeItemsSuccess()
    {
        $inbound = factory(TruckInboundOrder::class)->create();
        $this->panelMock->shouldReceive('getTruckChargesWithDefault')->withAnyArgs()->andReturn(
            $this->defaultItems,
            $this->changedItems,
        );
        $this->assertEquals($this->defaultItems, $inbound->getDefaultChargeItems());
        $this->assertEquals($this->changedItems, $inbound->getDefaultChargeItems());
    }
    /**
     * 送货单创建后，非草稿状态修改报价
     * @group TruckService
     */
    public function testDeliveryNonDraftStateChangeChargeItemsSuccess()
    {
        $this->panelMock->shouldReceive('getTruckChargesWithDefault')->withAnyArgs()->andReturn(
            $this->defaultItems,
            $this->defaultItems,
            $this->changedItems,
        );
        $outbound = factory(TruckOutboundOrder::class)->create();
        $inbound = $outbound->inboundOrder;
        $inbound->runEvent('submit');
        $this->assertNotEmpty($inbound->saved_charges);
        $this->assertEquals($this->defaultItems, $inbound->getDefaultChargeItems());
        $this->assertNotEquals($this->changedItems, $inbound->getDefaultChargeItems());
    }
}
