<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\AdminUser;
use App\OrderAddress;
use App\ReturnOrder;
use App\Warehouse;
use App\Commodity;
use App\InboundOrderStocktake;
use App\OrderItem;
use Tests\Traits\SignIn;
use Tests\old\Unit\Services\GeneralParameterValidationParamsTest;
use Tests\FeatureTestCase;

class ReturnOrdersControllerTest extends FeatureTestCase
{
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
    }

    /**
     * 批量订单id查询
     * @test
     * @group zpc-0604
     * @return void
     */
    public function testIndexWhenBatchOrderIdQuery()
    {
        $warehouse = factory(Warehouse::class)->create();

        $adminuser = AdminUser::query()->first();
        $adminuser->default_warehouse = $warehouse->id;
        $adminuser->save();

        $orderLists = [
            'order1' => factory(ReturnOrder::class)->create([
                'warehouse_id' => $warehouse->id,
            ]),
            'order2' => factory(ReturnOrder::class)->create([
                'warehouse_id' => $warehouse->id,
            ]),
        ];
        foreach ($orderLists as $key => $value) {
            factory(OrderAddress::class)->create([
                'orderable_id' => $value->id,
                'orderable_type' => ReturnOrder::class
            ]);
        }

        $this->adminSignIn();
        // 查询单个
        $response = $this->get('/admin/return-orders?' . http_build_query([
                'queryOrderId' => $orderLists['order1']->orderId
            ]));

        $response->assertOk();
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);

        // 查询两个
        $response = $this->get('/admin/return-orders?' . http_build_query([
                'queryOrderId' => $orderLists['order1']->orderId . ',' . $orderLists['order2']->orderId
            ]));

        $response->assertOk();
        $content = json_decode($response->content(), true);
        $this->assertEquals(2, $content['data']['total']);
    }

    /**
     * host 端退货单列表默认只能看到近三个月的数据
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
        ]);

        $response = $this->adminSignIn()->get(route('admin.return-orders.index', [
            'warehouseId' => 1,
        ]));

        $response->assertSee((string)$recent->id)
            ->assertDontSee((string)$ago->id);
    }

    /**
     * host 端退货单 SKU 筛选不受三个月限制
     */
    public function testIndexWhenSkuFilterNotLimited3Months()
    {
        $commodity = factory(Commodity::class)->create([
            'SKU' => 'SKU-TIMELESS-001',
            'user_id' => $this->user->id,
        ]);

        $recent = factory(ReturnOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
        ]);

        $ago = factory(ReturnOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
            'created_at' => now()->subMonths(4),
        ]);

        factory(OrderItem::class)->create([
            'orderable_id' => $recent->id,
            'orderable_type' => ReturnOrder::class,
            'commodity_id' => $commodity->id,
        ]);

        factory(OrderItem::class)->create([
            'orderable_id' => $ago->id,
            'orderable_type' => ReturnOrder::class,
            'commodity_id' => $commodity->id,
        ]);

        $response = $this->adminSignIn()->get(route('admin.return-orders.index', [
            'warehouseId' => 1,
            'SKU' => $commodity->SKU,
        ]));

        $response->assertSee((string)$recent->id)
            ->assertSee((string)$ago->id);
    }

    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testIndex()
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
     * @group ReturnOrdersControllerTest-testPutAway
     * @return void
     */
    public function testPutAway()
    {
        $this->adminSignIn();

        $baseUrl = 'admin.return-orders.put-away';
        $url = route($baseUrl);
        $response = $this->get($url);
        $response->assertStatus(400);

        // queryOrderId1 缺失 - 验证必填字段
        $response = $this->adminSignIn()->json('GET', 'admin/return-orders/put-away', []);
        $response->assertStatus(400)
            ->assertExactJson([
                // @codingStandardsIgnoreLine
                'message' => 'query order id1 字段必须填写',
                'code' => 400,
            ]);

        // commit 为空时，返回 queryOrderId1 和空 items
        $response = $this->adminSignIn()->json('GET', 'admin/return-orders/put-away', ['queryOrderId1' => 'R826932303240001']);
        $response->assertStatus(200);
        $resData = json_decode($response->getContent(), true);
        $this->assertArrayHasKey('queryOrderId1', $resData['data']);
        $this->assertArrayHasKey('items', $resData['data']);
        $this->assertEmpty($resData['data']['items']);

        // tracking 无效
        $response = $this->adminSignIn()->json('GET', 'admin/return-orders/put-away', ['queryOrderId1' => 'xxxw432432lkjlksjdfsd']);
        $response->assertStatus(422)
            ->assertExactJson([
                // @codingStandardsIgnoreLine
                'message' => "Tracking 格式无效，仅支持: 'PAGM' 开头, 'GF' 开头, 'UUS' 开头, '1Z' 开头(18位), '420' 开头(30位), 或长度为 34, 22, 12 的纯数字。",
                'code' => 422,
            ]);

        // 构造一条存在清点的退件，验证是否存在返回 stocktake
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $returnOrder = factory(ReturnOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $returnOrder->id,
            'orderable_type' => ReturnOrder::class
        ]);
        $orderItem = factory(OrderItem::class)->create([
            'orderable_id' => $returnOrder->id,
            'orderable_type' => ReturnOrder::class,
            'commodity_id' => $commodity->id,
            'count' => 10,
        ]);
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'source' => InboundOrderStocktake::SOURCE_TYPE_RETURN_ORDER,
            'source_id' => $orderItem->id,
        ]);
        $body = [
            'queryOrderId1' => $returnOrder->orderId,
            'commit' => 'commit',
        ];
        $response = $this->adminSignIn()->json('GET', 'admin/return-orders/put-away', $body);
        $response->assertStatus(200);
        $resData = json_decode($response->getContent(), true);
        $stockTakeData = $resData['data'][0]['stocktake'] ?? null;
        $stockTakeItemData = $resData['data'][0]['orderable']['items'][0]['stocktake'] ?? null;
        $this->assertNotNull($stockTakeData);
        $this->assertNotNull($stockTakeItemData);
        $this->assertEquals($stockTake->id, $stockTakeData['id']);
        $this->assertEquals($stockTake->id, $stockTakeItemData['id']);

        // 订单所属仓库与当前登录仓库不一致
        $returnOrder->warehouse_id = $returnOrder->warehouse_id + 1;
        $returnOrder->save();

        $response = $this->adminSignIn()->json('GET', 'admin/return-orders/put-away', $body);
        $response->assertStatus(422)
            ->assertExactJson([
                // @codingStandardsIgnoreLine
                'message' => '订单所属仓库与当前登录管理员的仓库不一致，禁止操作',
                'code' => 422,
            ]);
    }

    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testShow()
    {
        $this->adminSignIn();

        $baseUrl = 'admin.return-orders.show';
        $url = route($baseUrl, [
            'return_order' => 'zxc'
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 必须是个整数', $content['message']);// @codingStandardsIgnoreLine

        $order = factory(ReturnOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => ReturnOrder::class
        ]);
        $url = route($baseUrl, [
            'return_order' => $order->id
        ]);
        $response = $this->get($url);
        $response->assertOk();
    }

    /**
     * @test
     * @group admin-filter-return-order-stocking-test
     * @return void
     */
    public function testIndexWhenFilterReturnOrderStocking()
    {
        $returnOrder1 = factory(ReturnOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        $returnOrder1->state = ReturnOrder::STATE_CONFIRMED;
        $returnOrder1->save();
        factory(OrderAddress::class)->create([
            'orderable_id' => $returnOrder1->id,
            'orderable_type' => ReturnOrder::class
        ]);

        // 普通查询看下效果
        $url = '/admin/return-orders';

        $response = $this->adminSignIn()->get($url);
        $content = json_decode($response->content(), true);
        $response->assertOk();
        // 数据能够正常地查找出来
        $this->assertEquals(1, $content['data']['total']);
        // 看下数据状态
        $this->assertEquals(ReturnOrder::STATE_CONFIRMED, $content['data']['data'][0]['show_state']);

        // 接下来加入参数筛选，筛选一个清点中的单，看看返回结果
        $query = [
            'state' => ReturnOrder::SHOW_STATE_STOCKING,
        ];
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($query));
        $response->assertOk();

        $content = json_decode($response->content(), true);
        // 这个时候查询 出来0个数据是正常的
        $this->assertEquals(0, $content['data']['total']);

        // 接下来构建一个有清点状态的订单，看看能否查询的到。
        $commodity1 = factory(Commodity::class)->create();
        /** @var ReturnOrder $returnOrder */
        $returnOrder2 = factory(ReturnOrder::class)->create([
            'warehouse_id' => 1,
            'orderId' => '123456789',
            'shipping_channel_key' => 'UPS_GRD',
        ]);
        $orderItem = factory(OrderItem::class)->create([
            'orderable_id' => $returnOrder2->id,
            'orderable_type' => ReturnOrder::class,
            'commodity_id' => $commodity1->id,
            'count' => 10,
        ]);
        $returnOrder2->items()->save($orderItem);
        // 确认订单
        $returnOrder2->state = ReturnOrder::STATE_CONFIRMED;
        $returnOrder2->save();
        factory(OrderAddress::class)->create([
            'orderable_id' => $returnOrder2->id,
            'orderable_type' => ReturnOrder::class
        ]);

        // 走清点流程
        $requestData = [
            'source_id' => $orderItem->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_RETURN_ORDER,
            'container_standard' => '规格数据', // @codingStandardsIgnoreLine
            'has_live_unloading_charge' => false,
            'commodities' => [
                [
                    'id' => $commodity1->id,
                    'count' => 10,
                    'unqualified_count' => 2,
                    'length' => 1,
                    'width' => 2,
                    'height' => 3,
                    'weight' => 10,
                ]
            ],
        ];
        $stockTakeUrl = route('admin.warehouse-storage.stock-take');
        $response = $this->adminSignIn()->post($stockTakeUrl, $requestData);
        $response->assertOk();

        // 进行一次 普通查询看看是否能查出来两单
        $response = $this->adminSignIn()->get($url);
        $content = json_decode($response->content(), true);
        $response->assertOk();
        $this->assertEquals(2, $content['data']['total']);

        // 这个时候加上状态筛选,看能否查询到以清点的订单
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($query));
        $response->assertOk();
        $content = json_decode($response->content(), true);
        // 检查一下数据是否正常
        $data = $content['data'];
        // 首先现在查出来的这一单肯定是刚才构造出来的这一单
        $this->assertEquals(1, $data['total']);
        $count = collect($data['data'])->filter(function ($row) use ($returnOrder2) {
            return $row['id'] == $returnOrder2->id;
        })->count();

        $this->assertEquals(1, $count);

        // 查看返回回来的状态
        $this->assertEquals(ReturnOrder::SHOW_STATE_STOCKING, $data['data'][0]['show_state']);

        // 测试查询 已删除的订单
        $returnOrder3 = factory(ReturnOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        $returnOrder3->deleted_at = now();
        $returnOrder3->save();
        factory(OrderAddress::class)->create([
            'orderable_id' => $returnOrder3->id,
            'orderable_type' => ReturnOrder::class
        ]);

        // 查询已删除的订单
        $query = [
            'state' => ReturnOrder::SHOW_STATE_DELETED,
        ];
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($query));
        $response->assertOk();
        $content = json_decode($response->content(), true);
        // 检查一下数据是否正常
        $data = $content['data'];
        $this->assertEquals(1, $data['total']);
        $this->assertEquals(ReturnOrder::SHOW_STATE_DELETED, $data['data'][0]['show_state']);
    }
}
