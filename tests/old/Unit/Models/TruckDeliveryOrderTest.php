<?php

namespace Tests\old\Unit\Models;

use App\Exceptions\LogicException;
use App\Models\TruckDeliveryOrder;
use App\Services\Internal\Sender\SenderService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\WithFaker;
use Mockery\MockInterface;
use Tests\old\TestCase;
use Tests\old\Traits\MockData;

class TruckDeliveryOrderTest extends TestCase
{
    use WithFaker;
    use MockData;

    public function setUp(): void
    {
        parent::setUp();

        // mock message service
        $this->mock('message_server', function (MockInterface $mock) {
            $mock->shouldReceive('createMessage')->withAnyArgs()->andReturn([]);
        });
        // mock sender-service
        $this->mock(SenderService::class, function (MockInterface $mock) {
            $mock->shouldReceive('email')->withAnyArgs()->andReturn([]);
        });

        $defaultItems = config('truck_delivery_charge');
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
     * 送货单创建后，草稿状态修改报价
     * @group TruckService
     */
    public function testDeliveryDraftStateChangeChargeItemsSuccess()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create();
        $this->panelMock->shouldReceive('getTruckChargesWithDefault')->withAnyArgs()->andReturn(
            $this->defaultItems,
            $this->defaultItems,
            $this->changedItems,
        );
        $delivery->checkdetails()->save(); // 默认配置保存
        $firstChargeTable = $delivery->refresh()->chargeTable;
        $delivery->checkdetails()->save(); // 修改后的价格
        $secondChargeTable = $delivery->refresh()->chargeTable;
        $this->assertNotEquals($firstChargeTable, $secondChargeTable);
        $this->assertEquals($delivery->queryOrder->chargeItems, $delivery->getDefaultChargeItems());
    }
    /**
     * 送货单创建后，非草稿状态修改报价
     * @group TruckService
     */
    public function testDeliveryNonDraftStateChangeChargeItemsSuccess()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create();
        $this->panelMock->shouldReceive('getTruckChargesWithDefault')->withAnyArgs()->andReturn($this->defaultItems, $this->changedItems);
        $delivery->runEvent('submit');
        $this->assertNotEmpty($delivery->saved_charges);
        $this->assertNotEquals($delivery->queryOrder->chargeItems, $delivery->getDefaultChargeItems());
    }
    /**
     * 送货单创建后，价格表为空
     * @group TruckService
     */
    public function testDeliveryWithNonDraftStateAndNullSavedChargesFail()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create();
        $delivery->changeState(TruckDeliveryOrder::STATE_SUBMITTED);
        $this->expectExceptionMessage('送货单价格表出错');
        $delivery->getDefaultChargeItems();
    }
    /**
     * 送货单创建失败 - queryId参数不正确
     * @group TruckService
     */
    public function testCreateDeliveryWithWrongQueryIdFail()
    {
        $this->expectException(LogicException::class);
        TruckDeliveryOrder::create([
            'queryId' => $this->faker->numerify('#######'),
            'email' => $this->faker->lexify('??????@example.com'),
            'containerNumber' => $this->faker->regexify('[A-Z]{4}\d{7}'),
            'arrivedAt' => Carbon::now(),
            'shipUnloadAt' => Carbon::now()->addDay(),
            'freeChargeUntil' => Carbon::now()->addHour()
        ]);
    }
    /**
     * 送货单创建失败 - queryId参数丢失
     * @group TruckService
     */
    public function testCreateDeliveryWithNullQueryIdFail()
    {
        $this->expectException(LogicException::class);
        TruckDeliveryOrder::create([
            'email' => $this->faker->lexify('??????@example.com'),
            'containerNumber' => $this->faker->regexify('[A-Z]{4}\d{7}'),
            'arrivedAt' => Carbon::now(),
            'shipUnloadAt' => Carbon::now()->addDay(),
            'freeChargeUntil' => Carbon::now()->addHour()
        ]);
    }
    /**
     * 送货单更新失败 - query order 丢失
     * @group TruckService
     */
    public function testCreateDeliveryWithNullQueryFail()
    {
        $delivery = factory(TruckDeliveryOrder::class)->create();
        $delivery->queryId = (int)$this->faker->numerify('########');
        $this->expectExceptionMessage('未找到关联的询价单');
        $delivery->checkDetails();
    }
}
