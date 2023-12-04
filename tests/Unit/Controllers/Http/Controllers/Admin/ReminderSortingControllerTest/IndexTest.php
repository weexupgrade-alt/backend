<?php

namespace Http\Controllers\Admin\ReminderSortingControllerTest;

use App\AdminRole;
use App\AdminUser;
use App\BulkOutboundOrder;
use App\OutboundOrder;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Mockery\MockInterface;
use Tests\TestCase;
use Tests\Traits\SignIn;

class IndexTest extends TestCase
{
    // 重置数据
    use DatabaseTransactions;

    // 方便登陆
    use SignIn;

    protected $url;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('pay')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => 'CHARGE_NAME_SHIPPING',
                    'name' => 'CHARGE_NAME_SHIPPING',
                ],
                [
                    'key' => 'CHARGE_NAME_CHANGE_BARCODE',
                    'chinese_name' => 'CHARGE_NAME_CHANGE_BARCODE',
                    'name' => 'CHARGE_NAME_CHANGE_BARCODE',
                ],
            ]);
        });
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
        $this->mock('message_server', function (MockInterface $mock) {
            $mock->shouldReceive('createMessage')->withAnyArgs()->andReturn([]);
        });

        $this->url = route('admin.reminder-sorting.index');
        // 设置当前时区
        Carbon::setTestNow(Carbon::parse(date('Y-m-d') . ' 14:00:00', 'Etc/GMT+6'));
    }

    /**
     * 提醒管理员进行未完成分拣的测试，情景1
     * @test
     * @group test-reminder-sorting-controller-index1-ok
     * @group test-reminder-sorting-controller-index-ok
     * @return void
     */
    public function testIndex1()
    {
        // 默认登陆超级管理员
        $this->adminSignIn();
        // 创建一个小包订单， 待分拣状态，并且库存充足，看看能查出来不能
        $order1 = factory(OutboundOrder::class)->create([
            'state' => OutboundOrder::STATE_WAITING_FOR_SORT,
            'warehouse_id' => 1,
            'stock_sufficiency' => true,
            'created_at' => Carbon::parse(date('Y-m-d') . ' 10:00:00', 'Etc/GMT+6')->setTimezone('Etc/GMT-8'),
        ]);
        $order1->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $order1->save();

        // 创建个 其他状态的小包出库单，看看能查出来不能
        $order2 = factory(OutboundOrder::class)->create([
            'state' => OutboundOrder::STATE_WAITING_FOR_SORT,
            'warehouse_id' => 1,
            'stock_sufficiency' => false,
            'created_at' => Carbon::parse(date('Y-m-d') . ' 10:00:00', 'Etc/GMT+6')->setTimezone('Etc/GMT-8'),
        ]);
        $order2->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $order2->save();

        $order3 = factory(OutboundOrder::class)->create([
            'state' => OutboundOrder::STATE_SORTING,
            'warehouse_id' => 1,
            'stock_sufficiency' => true,
            'created_at' => Carbon::parse(date('Y-m-d') . ' 10:00:00', 'Etc/GMT+6')->setTimezone('Etc/GMT-8'),
        ]);
        $order3->state = OutboundOrder::STATE_SORTING;
        $order3->save();

        // 再查一次，应该还是只能查出来一条
        $response = $this->get($this->url);
        $content = json_decode($response->content(), true);
        $response->assertOk();
        $this->assertEquals(1, $content['data']['outboundCount']);
    }

    /**
     * 提醒管理员进行未完成分拣的测试，情景2
     * @test
     * @group test-reminder-sorting-controller-index2-ok
     * @group test-reminder-sorting-controller-index-ok
     * @return void
     */
    public function testIndex2()
    {
        // 默认登陆超级管理员
        $this->adminSignIn();
        // 试试大宗订单
        // 这一单可以查出来
        $bulkOrder1 = factory(BulkOutboundOrder::class)->create([
            'state' => BulkOutboundOrder::STATE_WAITING_FOR_SORT,
            'warehouse_id' => 1,
            'stock_sufficiency' => true,
            'created_at' => Carbon::parse(date('Y-m-d') . ' 10:00:00', 'Etc/GMT+6')->setTimezone('Etc/GMT-8'),
        ]);
        $bulkOrder1->state = BulkOutboundOrder::STATE_WAITING_FOR_SORT;
        $bulkOrder1->save();

        // 创建两个其他状态的大宗订单，看看能查出来不能
        $bulkOrder2 = factory(BulkOutboundOrder::class)->create([
            'state' => BulkOutboundOrder::STATE_WAITING_FOR_SORT,
            'warehouse_id' => 1,
            'stock_sufficiency' => false,
            'created_at' => Carbon::parse(date('Y-m-d') . ' 10:00:00', 'Etc/GMT+6')->setTimezone('Etc/GMT-8'),
        ]);
        $bulkOrder2->state = BulkOutboundOrder::STATE_WAITING_FOR_SORT;
        $bulkOrder2->save();

        $bulkOrder3 = factory(BulkOutboundOrder::class)->create([
            'state' => BulkOutboundOrder::STATE_SORTING,
            'warehouse_id' => 1,
            'stock_sufficiency' => true,
            'created_at' => Carbon::parse(date('Y-m-d') . ' 10:00:00', 'Etc/GMT+6')->setTimezone('Etc/GMT-8'),
        ]);
        $bulkOrder3->state = BulkOutboundOrder::STATE_SORTING;
        $bulkOrder3->save();

        $response = $this->get($this->url);
        $content = json_decode($response->content(), true);
        $response->assertOk();
        $this->assertEquals(1, $content['data']['bulkOutboundCount']);
    }

    /**
     * 情景3， 订单数据都有，仓库不对
     * @test
     * @group test-reminder-sorting-controller-index3-ok
     * @group test-reminder-sorting-controller-index-ok
     * @return void
     */
    public function testIndex3()
    {
        // 测试不同的仓库
        $adminUser = AdminUser::query()->first();
        $adminUser->default_warehouse = 1100;
        $adminUser->save();

        $this->adminSignIn($adminUser);

        // 这一单正常查可以查出来
        $bulkOrder1 = factory(BulkOutboundOrder::class)->create([
            'state' => BulkOutboundOrder::STATE_WAITING_FOR_SORT,
            'warehouse_id' => 1,
            'stock_sufficiency' => true,
            'created_at' => Carbon::parse(date('Y-m-d') . ' 10:00:00', 'Etc/GMT+6')->setTimezone('Etc/GMT-8'),
        ]);
        $bulkOrder1->state = BulkOutboundOrder::STATE_WAITING_FOR_SORT;
        $bulkOrder1->save();

        // 创建一个小包订单， 正常查可以查出来
        $order1 = factory(OutboundOrder::class)->create([
            'state' => OutboundOrder::STATE_WAITING_FOR_SORT,
            'warehouse_id' => 1,
            'stock_sufficiency' => true,
            'created_at' => Carbon::parse(date('Y-m-d') . ' 10:00:00', 'Etc/GMT+6')->setTimezone('Etc/GMT-8'),
        ]);
        $order1->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $order1->save();

        $response = $this->get($this->url);
        $content = json_decode($response->content(), true);
        $response->assertOk();
        $this->assertEquals(0, $content['data']['outboundCount']);
        $this->assertEquals(0, $content['data']['bulkOutboundCount']);
    }

    /**
     * 情景4， 订单数据都有，管理员角色不对
     * @test
     * @group test-reminder-sorting-controller-index4-ok
     * @group test-reminder-sorting-controller-index-ok
     * @return void
     */
    public function testIndex4()
    {
        // 测试不同的角色
        $adminUser = AdminUser::query()->first();
        $role = AdminRole::query()->find($adminUser->role_id);
        $newRole = $role->replicate();
        $newRole->name = '单元测试角色名称';

        $permissions = $newRole->permissions;
        $permissions['IL1']['messages'][] = 'admin.reminder-sorting.index';
        $newRole->permissions = $permissions;
        $newRole->save();

        $adminRole = AdminRole::query()->where(['name' => '单元测试角色名称'])->first();
        $adminUser->role_id = $adminRole->id;
        $adminUser->save();

        $this->adminSignIn($adminUser);

        // 这一单正常查可以查出来
        $bulkOrder1 = factory(BulkOutboundOrder::class)->create([
            'state' => BulkOutboundOrder::STATE_WAITING_FOR_SORT,
            'warehouse_id' => 1,
            'stock_sufficiency' => true,
            'created_at' => Carbon::parse(date('Y-m-d') . ' 10:00:00', 'Etc/GMT+6')->setTimezone('Etc/GMT-8'),
        ]);
        $bulkOrder1->state = BulkOutboundOrder::STATE_WAITING_FOR_SORT;
        $bulkOrder1->save();

        // 创建一个小包订单， 正常查可以查出来
        $order1 = factory(OutboundOrder::class)->create([
            'state' => OutboundOrder::STATE_WAITING_FOR_SORT,
            'warehouse_id' => 1,
            'stock_sufficiency' => true,
            'created_at' => Carbon::parse(date('Y-m-d') . ' 10:00:00', 'Etc/GMT+6')->setTimezone('Etc/GMT-8'),
        ]);
        $order1->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $order1->save();

        $response = $this->get($this->url);
        $content = json_decode($response->content(), true);
        $this->assertEquals(0, $content['data']['outboundCount']);
        $this->assertEquals(0, $content['data']['bulkOutboundCount']);
    }

    /**
     * 情景5， 订单数据都有，时间不对，不是对应时区的下午
     * @test
     * @group test-reminder-sorting-controller-index5-ok
     * @group test-reminder-sorting-controller-index-ok
     * @return void
     */
    public function testIndex5()
    {
        // 设置当前时区
        Carbon::setTestNow(Carbon::parse(date('Y-m-d') . ' 10:00:00', 'Etc/GMT+6'));
        $this->adminSignIn();

        // 这一单正常查可以查出来
        $bulkOrder1 = factory(BulkOutboundOrder::class)->create([
            'state' => BulkOutboundOrder::STATE_WAITING_FOR_SORT,
            'warehouse_id' => 1,
            'stock_sufficiency' => true,
            'created_at' => Carbon::parse(date('Y-m-d') . ' 10:00:00', 'Etc/GMT+6')->setTimezone('Etc/GMT-8'),
        ]);
        $bulkOrder1->state = BulkOutboundOrder::STATE_WAITING_FOR_SORT;
        $bulkOrder1->save();

        // 创建一个小包订单， 正常查可以查出来
        $order1 = factory(OutboundOrder::class)->create([
            'state' => OutboundOrder::STATE_WAITING_FOR_SORT,
            'warehouse_id' => 1,
            'stock_sufficiency' => true,
            'created_at' => Carbon::parse(date('Y-m-d') . ' 10:00:00', 'Etc/GMT+6')->setTimezone('Etc/GMT-8'),
        ]);
        $order1->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $order1->save();

        $response = $this->get($this->url);
        $content = json_decode($response->content(), true);
        $response->assertOk();
        $this->assertEquals(0, $content['data']['outboundCount']);
        $this->assertEquals(0, $content['data']['bulkOutboundCount']);
    }

    /**
     * 情景6， 订单数据都有，时间也对，但是其中有单不是12点前创建的
     * @test
     * @group test-reminder-sorting-controller-index6-ok
     * @group test-reminder-sorting-controller-index-ok
     * @return void
     */
    public function testIndex6()
    {
        $this->adminSignIn();

        // 这一单正常查可以查出来
        $bulkOrder1 = factory(BulkOutboundOrder::class)->create([
            'state' => BulkOutboundOrder::STATE_WAITING_FOR_SORT,
            'warehouse_id' => 1,
            'stock_sufficiency' => true,
            'created_at' => Carbon::parse(date('Y-m-d') . ' 10:00:00', 'Etc/GMT+6')->setTimezone('Etc/GMT-8'),
        ]);
        $bulkOrder1->state = BulkOutboundOrder::STATE_WAITING_FOR_SORT;
        $bulkOrder1->save();

        // // 这个单数据都正常，但是 不是 12点前创建的
        $bulkOrder2 = factory(BulkOutboundOrder::class)->create([
            'state' => BulkOutboundOrder::STATE_WAITING_FOR_SORT,
            'warehouse_id' => 1,
            'stock_sufficiency' => true,
            'created_at' => Carbon::parse(date('Y-m-d') . ' 13:00:00', 'Etc/GMT+6')->setTimezone('Etc/GMT-8'),
        ]);
        $bulkOrder2->state = BulkOutboundOrder::STATE_WAITING_FOR_SORT;
        $bulkOrder2->save();

        // 创建一个小包订单， 正常查可以查出来
        $order1 = factory(OutboundOrder::class)->create([
            'state' => OutboundOrder::STATE_WAITING_FOR_SORT,
            'warehouse_id' => 1,
            'stock_sufficiency' => true,
            'created_at' => Carbon::parse(date('Y-m-d') . ' 10:00:00', 'Etc/GMT+6')->setTimezone('Etc/GMT-8'),
        ]);
        $order1->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $order1->save();

        // 这个单数据都正常，但是不是 12点前创建的
        $order2 = factory(OutboundOrder::class)->create([
            'state' => OutboundOrder::STATE_WAITING_FOR_SORT,
            'warehouse_id' => 1,
            'stock_sufficiency' => true,
            'created_at' => Carbon::parse(date('Y-m-d') . ' 13:00:00', 'Etc/GMT+6')->setTimezone('Etc/GMT-8'),
        ]);
        $order2->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $order2->save();

        $response = $this->get($this->url);
        $content = json_decode($response->content(), true);
        $response->assertOk();
        $this->assertEquals(1, $content['data']['outboundCount']);
        $this->assertEquals(1, $content['data']['bulkOutboundCount']);
    }

    /**
     * 情景7：没权限，但是在静默列表中，不报错，不返回任何数据
     * @test
     * @group test-reminder-sorting-controller-index7-ok
     * @group test-reminder-sorting-controller-index-ok
     */
    public function testIndex7()
    {
        $adminUser = AdminUser::create([
            'username' => '测试管理员',
            'name' => '张三',
            'password' => bcrypt('secret'),
            'remember_token' => str_random(10),
            'role_id' => 88888,
        ]);

        $this->adminSignIn($adminUser);

        $response = $this->get($this->url);
        $response->assertStatus(409);
        $content = json_decode($response->content(), true);
        $this->assertEmpty($content['message']);
    }

    /**
     * 清除下测试的时间
     * @return void
     */
    public function tearDown(): void
    {
        parent::tearDown();
        Carbon::setTestNow();
    }
}
