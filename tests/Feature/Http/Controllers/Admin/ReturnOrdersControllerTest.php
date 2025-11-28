<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\AdminUser;
use App\Commodity;
use App\OrderAddress;
use App\OrderItem;
use App\ReturnOrder;
use Carbon\Carbon;
use Tests\FeatureTestCase;
use Tests\old\Unit\Services\GeneralParameterValidationParamsTest;

class ReturnOrdersControllerTest extends FeatureTestCase
{
    public function testIndexRequest()
    {
        $this->adminSignIn();

        $baseUrl = 'admin.return-orders.index';
        $url = route($baseUrl);
        $response = $this->get($url);
        $response->assertOk();

        $url = route($baseUrl, [
            'queryUserId' => 'zxc'
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('客户ID 必须是个整数', $content['message']);

        $url = route($baseUrl, [
            'exportExcel' => 'zxc',
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('选定的 export excel 是无效的', $content['message']);

        $url = route($baseUrl, [
            'warehouseId' => 'zxc',
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('warehouse id 必须是个整数', $content['message']);

        // 验证一下时间范围
        foreach (GeneralParameterValidationParamsTest::validateRangeDateErrorCondition() as $key => $message) {
            $resposne = $this->get(route($baseUrl, [
                'queryDateRange' => $key
            ]));
            $resposne->assertStatus(400);
            $content = json_decode($resposne->content(), true);
            $this->assertEquals($message, $content['message']);
        }

        $resposne = $this->get(route($baseUrl, [
            'queryDateRange' => GeneralParameterValidationParamsTest::validateRangeDateSuccessCondition()
        ]));
        $resposne->assertOk();
    }

    /**
     * 筛选项测试
     */
    public function testIndexWhenFilter()
    {
        $hiddenOrder = factory(ReturnOrder::class)->create([
            'warehouse_id' => 1,
            'created_at' => Carbon::now()->subDays(8)
        ]);
        $showOrder = factory(ReturnOrder::class)->create([
            'warehouse_id' => 1,
            'created_at' => Carbon::now()->subDays(4)
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $showOrder->id,
            'orderable_type' => ReturnOrder::class
        ]);
        $startDate = Carbon::now()->subDays(7);
        $endDate = Carbon::now();
        $this->adminSignIn()->get(
            route(
                'admin.return-orders.index',
                ['queryDateRange' => "{$startDate->format('Y-m-d')} - {$endDate->format('Y-m-d')}"]
            )
        )->assertStatus(200)->assertDontSee($hiddenOrder->id)->assertSee($showOrder->id);
    }

    /**
     * host 端退件列表默认只能看到近三个月的数据
     */
    public function testIndexWhenNoFilterLimited3Months()
    {
        $recent = factory(ReturnOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
        ]);

        $ago = factory(ReturnOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
            'created_at' => now()->subMonths(4),
            'updated_at' => now()->subMonths(4),
        ]);

        $response = $this->adminSignIn()->get(route('admin.return-orders.index', [
            'warehouseId' => 1,
        ]));

        $response->assertSee((string)$recent->id)
            ->assertDontSee((string)$ago->id);
    }

    /**
     * host 端退件列表 SKU 筛选不受三个月限制
     */
    public function testIndexWhenSkuFilterNotLimited3Months()
    {
        $commodity = factory(Commodity::class)->create([
            'SKU' => 'SKU-RETURN-ORDER-001',
            'user_id' => $this->user->id,
        ]);

        $recentOrder = factory(ReturnOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $recentOrder->id,
            'orderable_type' => ReturnOrder::class,
            'commodity_id' => $commodity->id,
        ]);

        $agoOrder = factory(ReturnOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
            'created_at' => now()->subMonths(4),
            'updated_at' => now()->subMonths(4),
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $agoOrder->id,
            'orderable_type' => ReturnOrder::class,
            'commodity_id' => $commodity->id,
            'created_at' => now()->subMonths(4),
            'updated_at' => now()->subMonths(4),
        ]);

        $response = $this->adminSignIn()->get(route('admin.return-orders.index', [
            'warehouseId' => 1,
            'SKU' => $commodity->SKU,
        ]));

        $response->assertSee((string)$recentOrder->id)
            ->assertSee((string)$agoOrder->id);
    }
}
