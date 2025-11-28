<?php

namespace Tests\Feature\Http\Controllers\ReturnPlan;

use App\BackendTask;
use App\Commodity;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryBoxItem;
use Illuminate\Support\Carbon;
use Tests\FeatureTestCase;

class ReturnPlanEntriesControllerTest extends FeatureTestCase
{
    public function testIndexRequest()
    {
        $data = [
            'state' => 1,
        ];
        $response = $this->signIn($this->user)->getJson(route('return-plan.return-plan-entries.index', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', '选定的 状态 是无效的');
        // 成功
        $data = [
            'state' => 'draft',
        ];
        $response = $this->signIn($this->user)->getJson(route('return-plan.return-plan-entries.index', $data));
        $response->assertStatus(200);


        $data = [
            'entryId' => 1,
        ];
        $response = $this->signIn($this->user)->getJson(route('return-plan.return-plan-entries.index', $data));
        $response->assertStatus(200);


        $data = [
            'warehouseId' => 'string'
        ];
        $response = $this->signIn($this->user)->getJson(route('return-plan.return-plan-entries.index', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', 'warehouse id 必须是个整数');
        // 成功
        $data = [
            'warehouseId' => 1,
        ];
        $response = $this->signIn($this->user)->getJson(route('return-plan.return-plan-entries.index', $data));
        $response->assertStatus(200);


        $data = [
            'queryDateRange' => 'string'
        ];
        $response = $this->signIn($this->user)->getJson(route('return-plan.return-plan-entries.index', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', '日期范围格式错误');
        // 成功
        $data = [
            'queryDateRange' => '2021-01-01 - 2021-01-02',
        ];
        $response = $this->signIn($this->user)->getJson(route('return-plan.return-plan-entries.index', $data));
        $response->assertStatus(200);


        $data = [
            'exportExcel' => 'string'
        ];
        $response = $this->signIn($this->user)->getJson(route('return-plan.return-plan-entries.index', $data));
        $response->assertStatus(400);
        // 断言返回的json中message
        $response->assertJsonPath('message', '选定的 export excel 是无效的');
        // 成功
        $data = [
            'exportExcel' => true,
        ];
        $response = $this->signIn($this->user)->getJson(route('return-plan.return-plan-entries.index', $data));
        $response->assertStatus(200);
    }

    /**
     * 测试导出
     * @group ExcelExport
     */
    public function testIndexWhenExport()
    {
        $returnPlanEntry = factory(ReturnPlanEntry::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'scan_order_at' => Carbon::now()->subYears(rand(1, 5))->addYears(rand(1, 5))
        ]);
        $returnPlanEntryBox = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $returnPlanEntry->id,
        ]);
        factory(ReturnPlanEntryBoxItem::class)->create([
            'box_id' => $returnPlanEntryBox->id,
            'commodity_id' => factory(Commodity::class)->create([
                'user_id' => $this->user->id,
            ])->id,
            'count' => 1
        ]);
        $returnPlanEntryBox = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $returnPlanEntry->id,
        ]);
        factory(ReturnPlanEntryBoxItem::class)->create([
            'box_id' => $returnPlanEntryBox->id,
            'commodity_id' => factory(Commodity::class)->create([
                'user_id' => $this->user->id,
            ])->id,
            'count' => 1
        ]);

        $response = $this->signIn($this->user)->get(
            route(
                'return-plan.return-plan-entries.index',
                [
                    'exportExcel' => true,
                    'warehouseId' => 1,
                ]
            ),
        );
        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);
    }

    /**
     * client 端退仓计划默认只能看到近三个月的数据
     */
    public function testIndexWhenNoFilterLimited3Months()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        $recentEntry = factory(ReturnPlanEntry::class)->create([
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
        ]);
        $recentBox = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $recentEntry->id,
        ]);
        factory(ReturnPlanEntryBoxItem::class)->create([
            'box_id' => $recentBox->id,
            'commodity_id' => $commodity->id,
        ]);

        $agoEntry = factory(ReturnPlanEntry::class)->create([
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
            'created_at' => now()->subMonths(4),
            'updated_at' => now()->subMonths(4),
        ]);
        $agoBox = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $agoEntry->id,
            'created_at' => now()->subMonths(4),
            'updated_at' => now()->subMonths(4),
        ]);
        factory(ReturnPlanEntryBoxItem::class)->create([
            'box_id' => $agoBox->id,
            'commodity_id' => $commodity->id,
            'created_at' => now()->subMonths(4),
            'updated_at' => now()->subMonths(4),
        ]);

        $response = $this->signIn($this->user)->get(route('return-plan.return-plan-entries.index', [
            'warehouseId' => 1,
        ]));

        $response->assertSee((string)$recentEntry->id)
            ->assertDontSee((string)$agoEntry->id);
    }

    /**
     * client 端退仓计划 SKU 筛选不受三个月限制
     */
    public function testIndexWhenSkuFilterNotLimited3Months()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'SKU' => 'SKU-RETURN-PLAN-001',
        ]);

        $recentEntry = factory(ReturnPlanEntry::class)->create([
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
        ]);
        $recentBox = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $recentEntry->id,
        ]);
        factory(ReturnPlanEntryBoxItem::class)->create([
            'box_id' => $recentBox->id,
            'commodity_id' => $commodity->id,
        ]);

        $agoEntry = factory(ReturnPlanEntry::class)->create([
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
            'created_at' => now()->subMonths(4),
            'updated_at' => now()->subMonths(4),
        ]);
        $agoBox = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $agoEntry->id,
            'created_at' => now()->subMonths(4),
            'updated_at' => now()->subMonths(4),
        ]);
        factory(ReturnPlanEntryBoxItem::class)->create([
            'box_id' => $agoBox->id,
            'commodity_id' => $commodity->id,
            'created_at' => now()->subMonths(4),
            'updated_at' => now()->subMonths(4),
        ]);

        $response = $this->signIn($this->user)->get(route('return-plan.return-plan-entries.index', [
            'warehouseId' => 1,
            'SKU' => $commodity->SKU,
        ]));

        $response->assertSee((string)$recentEntry->id)
            ->assertSee((string)$agoEntry->id);
    }
}
