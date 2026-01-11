<?php

namespace Tests\Feature\Console\Commands\Sys;

use App\Commodity;
use App\Console\Commands\Sys\CalculateUserUncharged;
use App\Exceptions\LogicException;
use App\Jobs\Charge\CalculateUnchargedJob;
use App\Models\WarehouseShippingChannel;
use App\OrderAddress;
use App\OutboundOrder;
use App\OutboundOrderDeliveryBox;
use App\OutboundOrderDeliveryBoxItem;
use App\Services\Business\Charge\ChargeItem;
use App\Services\Global\SysLock\SimpleRoughLock;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Tests\FeatureTestCase;
use Tests\Traits\MockData;
use Tests\Traits\SignIn;

// @codingStandardsIgnoreStart
class CalculateUserUnchargedTest extends FeatureTestCase
{
    // 回滚测试数据

    use MockData;

    // 方便生成fake数据
    use WithFaker;

    // 方便登录
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();

        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs()->andReturn([
                'balance' => 1000,
                'credit' => 1000,
                'wallets' => [],
            ]);
            $mock->shouldReceive('charge')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getOneDiscount')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn($this->getChargeNamesMockData());
            $mock->shouldReceive('getChargePackages')->withAnyArgs()->andReturn([new ChargeItem('处理费',1)]);
        });
    }

    /**
     * 测试计算未扣费跳过仓储计费阶段
     * @group test-calculate-user-uncharged
     * @return void
     */
    public function testHandleWhenCalculateUserUnchargedSkip()
    {
        Queue::fake();
        // 扣费锁
        SimpleRoughLock::forceLock(
            SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING,
            10
        );
        $this->artisan('sys:calculate-user_uncharged');
        // 解除扣费锁
        SimpleRoughLock::delete(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING);
        Queue::assertNothingPushed();
    }

    /**
     * 测试计算普通一件代发订单获取未扣费价格表
     * @group test-calculate-user-uncharged
     * @return void
     */
    public function testHandleWhenCalculateUserUncharged()
    {
        // @codingStandardsIgnoreStart
        // 加元整理仓库
        $warehouse = Warehouse::query()->find(9);
        if (!$warehouse) {
            $warehouse = factory(Warehouse::class)->create([
                'id' => 9,
                'currency' => Warehouse::CURRENCY_CAD,
            ]);
        }
        $warehouse->currency = Warehouse::CURRENCY_CAD;
        $warehouse->save();
        // 绑定仓储渠道
        factory(WarehouseShippingChannel::class)->create([
            'warehouse_id' => $warehouse->id,
            'channel_key' => 'UPS_CAD_GRD',
        ]);

        // 整理用户
        $user = factory(User::class)->create([
            'email_verify' => 1,
            'confirmed_clause' => true,
            'can_use_bulk_service' => true,
            'can_use_direct_order' => true,
            'can_use_return_plan' => true,
            'can_use_check_repair' => true,
            'can_use_truck_service' => true,
            'default_warehouse' => $warehouse->id,
        ]);

        // 整理商品
        $commodity = factory(Commodity::class)->create([
            'user_id' => $user->id,
            'category_id' => 201,
            "declareChineseName" => "测试商品一",
            "declareEnglishName" => "test produc 1",
            "declareValue" => "1000",
            "weight" => "80",
            "length" => "121",
            "width" => "15",
            "height" => "8",
            "image" => ""
        ]);

        $postData = [
            "consigneeAddress" => [
                "country" => "CA",
                "contact_name" => "张三",
                "state" => "IL",
                "city" => "Chicago",
                "street1" => "地址一",
                "street2" => "地址二",
                "street3" => "地址三",
                "postal_code" => 'A0K1N0',
                "phone" => "13333335566"
            ],
            "warehouse_id" => $warehouse->id,
            "shipping_channel_key" => 'UPS_CAD_GRD',
            "ref_no" => "234234",
            "shop_name" => "测试店铺",
            "remark" => "出库单备注",
            "is_sigcon" => true,
            "items" => [
                [
                    "count" => 1,
                    "key" => $commodity->id
                ]
            ],
            "orderType" => "outbound_order",
        ];

        $this->signIn($user)->postJson(route('home.outbound-orders.store'), $postData)->assertStatus(200);

        $outbound = OutboundOrder::query()->orderBy('id', 'desc')->first();

        $outbound->state = 'uncharged';
        $outbound->save();

        // 整理美元仓库
        $warehouse = Warehouse::query()->find(1);
        if (!$warehouse) {
            $warehouse = factory(Warehouse::class)->create([
                'id' => 1,
                'currency' => Warehouse::CURRENCY_USD,
            ]);
        }
        $warehouse->currency = Warehouse::CURRENCY_USD;
        $warehouse->save();
        // 绑定仓储渠道
        factory(WarehouseShippingChannel::class)->create([
            'warehouse_id' => $warehouse->id,
            'channel_key' => 'FedEx_GRD',
        ]);

        // 整理用户
        $user->default_warehouse = $warehouse->id;
        $user->save();

        // 整理商品
        $commodity = factory(Commodity::class)->create([
            'user_id' => $user->id,
            'category_id' => 201,
            "declareChineseName" => "测试商品一",
            "declareEnglishName" => "test produc 1",
            "declareValue" => "1000",
            "weight" => "80",
            "length" => "121",
            "width" => "15",
            "height" => "8",
            "image" => ""
        ]);

        $postData = [
            "consigneeAddress" => [
                "country" => "US",
                "contact_name" => "	Carsen Anderson",
                "state" => "TX",
                "city" => "Dallas",
                "street1" => "6303 Fox Trl",
                "postal_code" => '75248',
                "phone" => "(859) 492-7596"
            ],
            "warehouse_id" => $warehouse->id,
            "shipping_channel_key" => 'FedEx_GRD',
            "ref_no" => "234234",
            "shop_name" => "测试店铺",
            "remark" => "出库单备注",
            "is_sigcon" => true,
            "items" => [
                [
                    "count" => 1,
                    "key" => $commodity->id
                ]
            ],
            "orderType" => "outbound_order",
        ];

        $this->signIn($user)->postJson(route('home.outbound-orders.store'), $postData)->assertStatus(200);

        $outbound = OutboundOrder::query()->orderBy('id', 'desc')->first();

        $outbound->state = 'uncharged';
        $outbound->save();

        Redis::del(CalculateUserUncharged::CACHE_RUNNING_LOCK);
        $this->artisan('sys:calculate-user_uncharged');

        // 从缓存中验证结果
        $outboundUncharged = CalculateUserUncharged::getUserOutBoundUncharged($user->id);
        $this->assertGreaterThan(0, $outboundUncharged);
        $outboundCADUncharged = CalculateUserUncharged::getUserOutBoundCADUncharged($user->id);
        $this->assertGreaterThan(0, $outboundCADUncharged);
        // @codingStandardsIgnoreEnd
    }
    /**
     * 测试计算转运订单获取未扣费价格表
     * @group test-calculate-user-uncharged
     * @return void
     */
    public function testHandleWhenCalculateTransferOrderUserUncharged()
    {
        $user = User::first();

        $order = factory(OutboundOrder::class)->create([
            'user_id' => $user->id,
            'order_type' => OutboundOrder::TYPE_TRANSFER,
            'currency' => Warehouse::CURRENCY_USD,
            'shipping_channel_key' => 'FedEx_GRD',
        ]);

        $box = factory(OutboundOrderDeliveryBox::class)->create([
            'order_id' => $order->id,
        ]);
        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => $user->id,
        ]);
        factory(OutboundOrderDeliveryBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
        ]);
        $order->items()->create([
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
        ]);

        $order->shipTo()->create([
            'name' => 'test',
            'address' => 'test',
            'city' => 'test',
            'state' => 'test',
            'zip' => 'test',
            'country' => 'test',
        ]);

        $order->state = OutboundOrder::STATE_UNCHARGED;
        $order->save();
        $order = OutboundOrder::find($order->id);
        // 订单价格大于0
        $this->assertGreaterThan(0, $order->price_table['sum']);

        // 清除原本的缓存
        Redis::del(join('|', [CalculateUserUncharged::CACHE_KEY,CalculateUserUncharged::TYPE_OUTBOUND,$user->id]));
        Redis::del(CalculateUserUncharged::CACHE_RUNNING_LOCK);

        $this->artisan('sys:calculate-user_uncharged');

        // 从缓存中验证结果,比原本的值大
        $outboundUncharged = CalculateUserUncharged::getUserOutBoundUncharged($user->id);
        $this->assertGreaterThan(0, $outboundUncharged);
    }
    /**
     * 测试未扣费订单计算价格表有误
     * @group test-calculate-user-uncharged
     * @return void
     */
    public function testHandleWhenCalculateOrderUnchargedError()
    {
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs()->andReturn([
                'balance' => 1000,
                'credit' => 1000,
                'wallets' => [],
            ]);
            $mock->shouldReceive('charge')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getOneDiscount')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn($this->getChargeNamesMockData());
            $mock->shouldReceive('getChargePackages')->withAnyArgs()->andThrow(LogicException::class, 'test error');
        });
        $user = User::first();

        $order = factory(OutboundOrder::class)->create([
            'user_id' => $user->id,
            'order_type' => OutboundOrder::TYPE_OUTBOUND_ORDER,
        ]);
        $commodity = factory(Commodity::class)->create([
            'user_id' => $user->id,
        ]);
        $order->items()->create([
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
        ]);

        $order->state = OutboundOrder::STATE_UNCHARGED;
        $order->save();

        // 订单计算有误
        $this->assertArrayHasKey('error', $order->refresh()->price_table);
        // 清除原本的缓存
        Redis::del(CalculateUserUncharged::CACHE_NOTIFY_KEY);
        Redis::del(CalculateUserUncharged::CACHE_NOTIFY_TXT_KEY);
        Redis::del(join('|', [CalculateUserUncharged::CACHE_KEY,CalculateUserUncharged::TYPE_OUTBOUND,$user->id]));
        Redis::del(CalculateUserUncharged::CACHE_RUNNING_LOCK);

        $this->artisan('sys:calculate-user_uncharged');
        // 设置订单错误通知
        $this->assertNotEmpty(Redis::get(CalculateUserUncharged::CACHE_NOTIFY_TXT_KEY));
    }
    /**
     * 测试计算未扣费订单，没有未付账单
     * @group test-calculate-user-uncharged
     * @return void
     */
    public function testHandleWhenCalculateUserUnchargedWithNoOrder()
    {
        // 整理美元仓库
        $warehouse = Warehouse::query()->find(1);
        if (!$warehouse) {
            $warehouse = factory(Warehouse::class)->create([
                'id' => 1,
                'currency' => Warehouse::CURRENCY_USD,
            ]);
        }
        // 整理用户
        $user = factory(User::class)->create([
            'email_verify' => 1,
            'confirmed_clause' => true,
            'can_use_bulk_service' => true,
            'can_use_direct_order' => true,
            'can_use_return_plan' => true,
            'can_use_check_repair' => true,
            'can_use_truck_service' => true,
            'default_warehouse' => $warehouse->id,
        ]);

        // 预设置有未付账单
        Redis::set(join('|', [CalculateUserUncharged::CACHE_KEY,CalculateUserUncharged::TYPE_OUTBOUND,$user->id]), 100);
        $outboundUncharged = CalculateUserUncharged::getUserOutBoundUncharged($user->id);
        $this->assertEquals(100, $outboundUncharged);

        Redis::del(CalculateUserUncharged::CACHE_RUNNING_LOCK);
        // 执行未扣费计算
        $this->artisan('sys:calculate-user_uncharged');

        // 从缓存中验证结果
        $outboundUncharged = CalculateUserUncharged::getUserOutBoundUncharged($user->id);
        $this->assertEquals(0, $outboundUncharged);
        $outboundCADUncharged = CalculateUserUncharged::getUserOutBoundCADUncharged($user->id);
        $this->assertEquals(0, $outboundCADUncharged);
        // 已删除执行锁
        $this->assertNull(Redis::get(CalculateUserUncharged::CACHE_RUNNING_LOCK));
    }
    /**
     * 测试计算未扣费订单是否重复执行
     * @group test-calculate-user-uncharged
     * @return void
     */
    public function testHandleWhenCalculateUserUnchargedWithDuplicateRunning()
    {
        Queue::fake();
        Redis::del(CalculateUserUncharged::CACHE_RUNNING_LOCK);
        Redis::del(CalculateUserUncharged::CACHE_NOTIFY_KEY);
        Redis::set(CalculateUserUncharged::CACHE_NOTIFY_TXT_KEY, 'NOTIFY_TEXT');
        $this->assertNull(Redis::get(CalculateUserUncharged::CACHE_RUNNING_LOCK));
        $this->assertEmpty(Queue::size());
        // 执行未扣费计算
        $this->artisan('sys:calculate-user_uncharged');
        $this->assertEquals(1, Redis::get(CalculateUserUncharged::CACHE_NOTIFY_KEY));
        $this->assertEquals(1, Redis::get(CalculateUserUncharged::CACHE_RUNNING_LOCK));
        Queue::assertPushed(CalculateUnchargedJob::class);
        // 飞书推送错误也有一个队列
        $this->assertEquals(2, Queue::size());
        // 已删除旧的缓存文本
        $this->assertNull(Redis::get(CalculateUserUncharged::CACHE_NOTIFY_TXT_KEY));

        // 执行未扣费计算
        $this->artisan('sys:calculate-user_uncharged');
        // 未推送新的队列
        $this->assertEquals(2, Queue::size());
    }
    /**
     * 测试计算未扣费订单跳过未找到订单
     * @group test-calculate-user-uncharged
     * @return void
     */
    public function testHandleWhenCalculateUserUnchargedSkipUnfindedOrder()
    {
        Redis::set(CalculateUserUncharged::CACHE_RUNNING_LOCK, 1);
        $job = new CalculateUnchargedJob(collect(['760100907751968800']), [], 'JOBID');
        $job->handle();
        // 已删除执行锁
        $this->assertNull(Redis::get(CalculateUserUncharged::CACHE_RUNNING_LOCK));
    }
}
// @codingStandardsIgnoreEnd
