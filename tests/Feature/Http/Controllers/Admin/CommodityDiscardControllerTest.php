<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Commodity;
use App\CommodityDiscard;
use Carbon\Carbon;
use Tests\FeatureTestCase;

class CommodityDiscardControllerTest extends FeatureTestCase
{
    public function testIndexRequest()
    {
        // 测试参数 state 为字符串
        $response = $this->adminSignIn()->getJson(route('admin.commodity-discard.index', [
            'state' => "dddddd",
        ]));
        $response->assertJsonPath('message', '状态 必须是个整数');

        // 测试参数 userId 为 1
        $response = $this->adminSignIn()->getJson(route('admin.commodity-discard.index', [
            'userId' => 1,
        ]));
        $response->assertJsonPath('message', '客户ID 的最小长度为 80000 位');

        // 测试参数 warehouseId 为 0
        $response = $this->adminSignIn()->getJson(route('admin.commodity-discard.index', [
            'warehouseId' => 0,
        ]));
        $response->assertJsonPath('message', 'warehouse id 的最小长度为 1 位');

        $response = $this->adminSignIn()->getJson(route('admin.commodity-discard.index', [
            'queryDateRange' => '2024-01-01,2024-01-02',
        ]));
        $response->assertJsonPath('message', '日期范围格式错误');
    }


    public function testIndexSuccess()
    {
        // 普通查询
        $response = $this->adminSignIn()->getJson(
            route('admin.commodity-discard.index', [
                'multiSkuOrBarCode' => $this->faker()->randomNumber(),
                'userId' => 80000,
                'warehouseId' => 1,
            ])
        );
        $response->assertStatus(200);

        // 多个 barCode
        $response = $this->adminSignIn()->getJson(
            route('admin.commodity-discard.index', [
                'multiSkuOrBarCode' => $this->faker()->randomNumber() . ',' . $this->faker()->randomNumber(),
            ])
        );
        $response->assertStatus(200);

        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $discard = factory(CommodityDiscard::class)->create([
            'commodity_id' => $commodity->id,
            'user_id' => $commodity->user->id,
            'warehouse_id' => 1,
            'count' => 1,
            'state' => CommodityDiscard::STATE_CONFIRM
        ]);
        $discard2 = factory(CommodityDiscard::class)->create([
            'commodity_id' => $commodity->id,
            'user_id' => $commodity->user->id,
            'warehouse_id' => 1,
            'count' => 1,
            'state' => CommodityDiscard::STATE_CONFIRM
        ]);
        $discard->cancel();

        // 已作废
        $response = $this->adminSignIn()->getJson(
            route('admin.commodity-discard.index', ['state' => CommodityDiscard::STATE_DELETED])
        );
        $response->assertStatus(200);
        $response->assertSee($discard->id);
        $response->assertSee('deleted');

        // 已确认
        $response = $this->adminSignIn()->getJson(
            route('admin.commodity-discard.index', ['state' => CommodityDiscard::STATE_CONFIRM])
        );
        $response->assertStatus(200);
        $response->assertSee($discard2->id);
        $response->assertSee('confirmed');
    }

    /**
     * host 端默认只能看到近三个月的弃置单
     */
    public function testIndexWhenNoFilterLimited3Months()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        $discardRecent = factory(CommodityDiscard::class)->create([
            'commodity_id' => $commodity->id,
            'user_id' => $commodity->user_id,
            'warehouse_id' => 1,
            'state' => CommodityDiscard::STATE_CONFIRM,
        ]);

        $discardAgo = factory(CommodityDiscard::class)->create([
            'commodity_id' => $commodity->id,
            'user_id' => $commodity->user_id,
            'warehouse_id' => 1,
            'state' => CommodityDiscard::STATE_CONFIRM,
            'created_at' => now()->subMonths(4),
        ]);

        $response = $this->adminSignIn()->get(route('admin.commodity-discard.index', [
            'warehouseId' => 1,
        ]));

        $response->assertSee((string)$discardRecent->id)
            ->assertDontSee((string)$discardAgo->id);
    }

    /**
     * host 端 SKU 筛选不再只看三个月
     */
    public function testIndexWhenSkuFilterNotLimited3Months()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'SKU' => 'SKU-TEST-123',
        ]);

        $discardRecent = factory(CommodityDiscard::class)->create([
            'commodity_id' => $commodity->id,
            'user_id' => $commodity->user_id,
            'warehouse_id' => 1,
            'state' => CommodityDiscard::STATE_CONFIRM,
        ]);

        $discardAgo = factory(CommodityDiscard::class)->create([
            'commodity_id' => $commodity->id,
            'user_id' => $commodity->user_id,
            'warehouse_id' => 1,
            'state' => CommodityDiscard::STATE_CONFIRM,
            'created_at' => now()->subMonths(4),
        ]);

        $response = $this->adminSignIn()->get(route('admin.commodity-discard.index', [
            'warehouseId' => 1,
            'multiSkuOrBarCode' => $commodity->SKU,
        ]));

        $response->assertSee((string)$discardRecent->id)
            ->assertSee((string)$discardAgo->id);
    }
}
