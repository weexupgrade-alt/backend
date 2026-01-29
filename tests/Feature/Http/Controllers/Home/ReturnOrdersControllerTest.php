<?php

namespace Tests\Feature\Http\Controllers\Home;

use App\Commodity;
use App\OrderAddress;
use App\OrderItem;
use App\ReturnOrder;
use App\User;
use Carbon\Carbon;
use Tests\FeatureTestCase;
use Tests\old\Unit\Services\GeneralParameterValidationParamsTest;

class ReturnOrdersControllerTest extends FeatureTestCase
{
    public function testIndexSuccess()
    {
        $order = factory(ReturnOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => ReturnOrder::class
        ]);
        $response = $this->signIn($order->user)->get(
            route(
                'home.return-orders.index',
                [
                    'warehouseId' => 1,
                ]
            )
        );
        $response->assertStatus(200);
        $responseOrder = $response->json('data.data.0');
        $this->assertEquals($responseOrder['id'], $order->id);
        $this->assertArrayHasKey('put_on_at', $responseOrder);
    }


    /**
     * 各种筛选项
     */
    public function testIndexWhenFilter()
    {
        $hiddenOrder = factory(ReturnOrder::class)->create([
            'created_at' => Carbon::now()->subDays(8)
        ]);
        $showOrder = factory(ReturnOrder::class)->create([
            'user_id' => $hiddenOrder->user->id,
            'warehouse_id' => $hiddenOrder->warehouse_id,
            'created_at' => Carbon::now()->subDays(4)
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $showOrder->id,
            'orderable_type' => ReturnOrder::class
        ]);
        $startDate = Carbon::now()->subDays(7);
        $endDate = Carbon::now();
        $this->signIn($hiddenOrder->user)->get(
            route(
                'home.return-orders.index',
                ['queryDateRange' => "{$startDate->format('Y-m-d')} - {$endDate->format('Y-m-d')}"]
            )
        )->assertStatus(200)->assertDontSee($hiddenOrder->id)->assertSee($showOrder->id);

        //验证queryOrderId搜索
        $response = $this->signIn($hiddenOrder->user)->get(
            route(
                'home.return-orders.index',
                ['queryOrderId' => $showOrder->orderId]
            )
        );
        $response->assertStatus(200);
        $data = $response->json("data");
        $this->assertEquals(1, $data['total']);


        // 状态筛选
        $showOrder->state = ReturnOrder::STATE_CONFIRMED;
        $response = $this->signIn($this->user)->get(
            route(
                'home.return-orders.index',
                ['state' => $showOrder->state]
            )
        );
        $response->assertStatus(200)->assertSee($showOrder->state);
    }

    public function testIndexRequest()
    {
        $order = factory(ReturnOrder::class)->create([
            'user_id' => $this->user->id,
        ]);

        $response = $this->signIn($this->user)->get(route('home.return-orders.index'));
        $response->assertOk();

        $response = $this->signIn($this->user)->get(
            route('home.return-orders.index', [
                'exportExcel' => 'asd',
            ])
        );
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('选定的 export excel 是无效的', $content['message']);

        // 验证一下日期范围的验证规则
        foreach (GeneralParameterValidationParamsTest::validateRangeDateErrorCondition() as $key => $message) {
            $response = $this->signIn($this->user)->get(
                route('home.return-orders.index', [
                    'queryDateRange' => $key,
                ])
            );
            $response->assertStatus(400);
            $content = json_decode($response->content(), true);
            $this->assertEquals($message, $content['message']);
        }
        $response = $this->signIn($this->user)->get(
            route('home.return-orders.index', [
                'queryDateRange' => GeneralParameterValidationParamsTest::validateRangeDateSuccessCondition(),
            ])
        );
        $response->assertOk();
    }

    /**
     * client 端退件订单默认只能看到近三个月的数据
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

        $response = $this->signIn($this->user)->get(route('home.return-orders.index', [
            'warehouseId' => 1,
        ]));

        $response->assertSee((string)$recent->id)
            ->assertDontSee((string)$ago->id);
    }

    /**
     * client 端退件订单 SKU 筛选不受三个月限制
     */
    public function testIndexWhenSkuFilterNotLimited3Months()
    {
        $commodity = factory(Commodity::class)->create([
            'SKU' => 'SKU-HOME-RETURN-001',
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

        $response = $this->signIn($this->user)->get(route('home.return-orders.index', [
            'warehouseId' => 1,
            'SKU' => $commodity->SKU,
        ]));

        $response->assertSee((string)$recentOrder->id)
            ->assertSee((string)$agoOrder->id);
    }
}
