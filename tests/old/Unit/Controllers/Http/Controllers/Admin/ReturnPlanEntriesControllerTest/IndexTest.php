<?php

namespace Tests\old\Unit\Controllers\Http\Controllers\Admin\ReturnPlanEntriesControllerTest;

use App\BackendTask;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\TestCase;
use Tests\old\Traits\SignIn;

class IndexTest extends TestCase
{
    // 重置数据
    use DatabaseTransactions;

    // 方便登陆
    use SignIn;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('pay')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs([
                'balance' => 10,
                'credit' => 10,
                'wallets' => [],
            ]);
            $mock->shouldReceive('getUsers')->withAnyArgs()->andReturn([
                'balance' => 10,
                'credit' => 10,
                'wallets' => [],
            ]);
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getOneDiscount')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => 'CHARGE_NAME_SHIPPING',
                    'name' => 'CHARGE_NAME_SHIPPING',
                ],
                [
                    'key' => 'CHARGE_NAME_HANDLE',
                    'chinese_name' => 'CHARGE_NAME_HANDLE',
                    'name' => 'CHARGE_NAME_HANDLE',
                ],
                [
                    'key' => 'CHARGE_NAME_CATEGORY',
                    'chinese_name' => 'CHARGE_NAME_CATEGORY',
                    'name' => 'CHARGE_NAME_CATEGORY',
                ],
                [
                    'key' => 'CHARGE_NAME_INBOUND_FIRST',
                    'chinese_name' => 'CHARGE_NAME_INBOUND_FIRST',
                    'name' => 'CHARGE_NAME_INBOUND_FIRST',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_LONG',
                    'chinese_name' => 'CHARGE_NAME_OVER_LONG',
                    'name' => 'CHARGE_NAME_OVER_LONG',
                ],
                [
                    'key' => 'CHARGE_NAME_CHECK',
                    'chinese_name' => 'CHARGE_NAME_CHECK',
                    'name' => 'CHARGE_NAME_CHECK',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_WEIGHT',
                    'chinese_name' => 'CHARGE_NAME_OVER_WEIGHT',
                    'name' => 'CHARGE_NAME_OVER_WEIGHT',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_LARGE',
                    'chinese_name' => 'CHARGE_NAME_OVER_LARGE',
                    'name' => 'CHARGE_NAME_OVER_LARGE',
                ],
                [
                    'key' => 'CHARGE_NAME_BUSY_SEASON',
                    'chinese_name' => 'CHARGE_NAME_BUSY_SEASON',
                    'name' => 'CHARGE_NAME_BUSY_SEASON',
                ]
            ]);
        });
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
    }

    /**
     * 推荐计划查询参数由queryState 修改为 state, 返回状态 由 state 改为 show_state
     * @test
     * @group  test-return-plan-entries-query-return-state-ok
     * @return void
     */
    public function testIndexQueryStateReturnOK()
    {
        // 创建一个草稿单
        $returnPlan1 = factory(ReturnPlanEntry::class)->create([
            'warehouse_id' => 1,
        ]);
        $returnPlan1->state = ReturnPlanEntry::STATE_DRAFT;
        $returnPlan1->save();

        // 创建一个已删除的订单
        $returnPlan2 = factory(ReturnPlanEntry::class)->create([
            'warehouse_id' => 1,
        ]);
        $returnPlan2->state = ReturnPlanEntry::STATE_DRAFT;
        $returnPlan2->deleted_at = now();
        $returnPlan2->save();

        // 不带查询条件 查询一下
        $url = '/admin/return-plan-entries/list';

        $response = $this->adminSignIn()->get($url);
        $content = json_decode($response->content(), true);
        $response->assertOk();

        // 不带查询条件的应该只能查到一个没有删除的单
        $this->assertEquals(1, $content['data']['total']);
        $order = $content['data']['data'][0];
        $this->assertEquals(ReturnPlanEntry::STATE_DRAFT, $order['show_state']);
        $this->assertTrue(empty($order['deleted_at']));

        // 接下来查询下 已删除的订单
        $requestData = [
            'state' => 'deleted',
        ];

        $response = $this->adminSignIn()->get($url . '?' . http_build_query($requestData));
        $content = json_decode($response->content(), true);
        $response->assertOk();
        // 应该是正常查询，查到了一个已删除的订单， 验证下 show_state 返回的是否正确
        $this->assertEquals(1, $content['data']['total']);
        $order = $content['data']['data'][0];
        $this->assertEquals(ReturnPlanEntry::SHOW_STATE_DELETED, $order['show_state']);
        $this->assertTrue(!empty($order['deleted_at']));
    }

    /**
     * 退仓入库清单 - 导出 - 成功
     * @group ReturnPlanEntries
     * @group ExcelExport
     */
    public function testReturnPlanEntriesListExportSuccess()
    {
        // 创建一个草稿单
        $returnPlan = factory(ReturnPlanEntry::class)->create([
            'warehouse_id' => 1,
        ]);
        $returnPlan->state = ReturnPlanEntry::STATE_DRAFT;
        $returnPlan->save();
        factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $returnPlan->id
        ]);
        $response = $this->adminSignIn()->get(
            route('admin.return-plan-entries.list', ['exportExcel' => true])
        );
        $response->assertStatus(200);//异步导出只会返回状态码200，无法断言具体内容
        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);
//        $response->assertDownload();
//        $expectedFileName = '退仓入库清单.csv';
//        $response->assertHeader('Content-Disposition', 'attachment; filename="' . $expectedFileName . '"');
//        $response->assertSee($returnPlan->entryId);
    }
}
