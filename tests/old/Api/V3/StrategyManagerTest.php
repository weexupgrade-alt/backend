<?php

namespace Tests\old\Api\V3;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Http\Controllers\Api\V3\Strategy\Strategies\V3ApiERPDXMStrategy;
use App\Http\Controllers\Api\V3\Strategy\Strategies\V3ApiUser80000Strategy;
use App\Http\Controllers\Api\V3\Strategy\StrategyManager;
use App\OutboundOrder;
use App\User;
use Database\Seeders\TestingSeeder;
use Database\Seeders\UsersERPNamesSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\old\FeatureTestCase;

// @codingStandardsIgnoreStart
class StrategyManagerTest extends FeatureTestCase
{
    use \phpmock\phpunit\PHPMock;
    use WithFaker;
    use DatabaseTransactions;

    protected StrategyManager $strategyManager;

    public function setUp(): void
    {
        parent::setUp();
        $this->strategyManager = new StrategyManager();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $this->user = User::find(80000);
        $this->user->api_token = str_random(10);
        $this->user->erp_names = UsersERPNamesSeeder::userERPList('testing')['80000'];
        $this->user->save();
    }

    /**
     * 验证策略链加载逻辑是否符合 userId > IP > Pattern 的优先级。
     *
     * @return void
     * @throws \Exception
     * @group v3
     */
    public function testGetStrategiesReturnsCorrectStrategies()
    {
        $userId = '123';
        $ip = '192.168.1.1';
        $pattern = '/User/';

        $strategies = $this->strategyManager->getStrategies($userId, $ip, $pattern);

        $this->assertInstanceOf(V3ApiUser80000Strategy::class, $strategies[0]);
    }

    /**
     * 验证DXM erpName 命中
     *
     * @return void
     * @throws \Exception
     * @group v3
     */
    public function testGetStrategiesReturnsDefaultWhenNoMatch()
    {
        $userId = '123';
        $ip = '0.0.0.0';
        $pattern = '/NONO/';

        $strategies = $this->strategyManager->getStrategies($userId, $ip, $pattern, 'DXM');
        $this->assertCount(1, $strategies);
        // 断言 $strategies 里面有 V3ApiERPDXMStrategy
        $this->assertInstanceOf(V3ApiERPDXMStrategy::class, $strategies[0]);
    }

    /**
     * test ECang 不允许访问 入库单接口
     * @group v32
     * 'api.v3.inbound-order.store',
     * 'api.v3.inbound-order.show',
     * 'api.v3.inbound-order.index',
     * 'api.v3.inbound-order.update',
     * 'api.v3.inbound-order.destroy',
     */
    public function testGetStrategiesBlocksDisabledRoutes()
    {
        $erpName = 'ECang';
        $endpoints = [
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders', 'data' => ['orderType' => 'bill_to_third']],
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders', 'data' => ['orderType' => 'customer_label']],
        ];

        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], array_merge(['erpName' => $erpName], $endpoint['data']));

            if ($endpoint['data']['orderType'] === 'bill_to_third') {
                $response->assertStatus(422);
                $response->assertJson(['message' => '该接口暂未开放']);
            } else {
                // 不传其他参数 这里会显性错误某某字段没有传，不会是 422 肯定是 400
                $response->assertStatus(400);
            }
        }
        $endpoints = [
            ['method' => 'POST', 'uri' => 'api/v3/inbound-orders'],
            ['method' => 'GET', 'uri' => 'api/v3/inbound-orders/1'],
            ['method' => 'GET', 'uri' => 'api/v3/inbound-orders'],
            ['method' => 'PUT', 'uri' => 'api/v3/inbound-orders/1'],
            ['method' => 'DELETE', 'uri' => 'api/v3/inbound-orders/1'],
        ];
        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], ['erpName' => $erpName]);

            $response->assertStatus(422);
            $response->assertJson(['message' => '该接口暂未开放']);
        }

        // 测试一个正常没有封禁的接口
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/warehouses', ['erpName' => $erpName]);
        $response->assertStatus(200);
    }

    /**
     *  DXM - 指定接口 限制
     *  出库单(三方直连)
     * // 入库单
     * 'api.v3.inbound-order.store',
     * 'api.v3.inbound-order.show',
     * 'api.v3.inbound-order.index',
     * 'api.v3.inbound-order.update',
     * 'api.v3.inbound-order.destroy',
     * // 产品
     * 'api.v3.commodities.index',
     * 'api.v3.commodities.show',
     * // 运费计算
     * 'api.v3.shipping-channels.charge-calculate'
     * @group v32
     */
    public function testGetStrategiesBlocksDisabledRoutesWithField()
    {
        $erpName = 'DXM';

        $endpoints = [
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders', 'data' => ['orderType' => 'bill_to_third']],
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders', 'data' => ['orderType' => 'customer_label']],
        ];

        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], array_merge(['erpName' => $erpName], $endpoint['data']));

            if ($endpoint['data']['orderType'] === 'bill_to_third') {
                $response->assertStatus(422);
                $response->assertJson(['message' => '该接口暂未开放']);
            } else {
                // 不传其他参数 这里会显性错误某某字段没有传，不会是 422 肯定是 400
                $response->assertStatus(400);
            }
        }

        // 常规黑名单
        $endpoints = [
            ['method' => 'POST', 'uri' => 'api/v3/inbound-orders'],
            ['method' => 'GET', 'uri' => 'api/v3/inbound-orders/1'],
            ['method' => 'GET', 'uri' => 'api/v3/inbound-orders'],
            ['method' => 'PUT', 'uri' => 'api/v3/inbound-orders/1'],
            ['method' => 'DELETE', 'uri' => 'api/v3/inbound-orders/1'],
        ];
        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], ['erpName' => $erpName]);
            $response->assertStatus(422);
            $response->assertJson(['message' => '该接口暂未开放']);
        }

        // 测试一个正常没有封禁的接口
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/warehouses', ['erpName' => $erpName]);
        $response->assertStatus(200);
    }

    /**
     *   Mabang - 指定接口 限制
     *   出库单(三方直连)
     * @group v32
     */
    public function testGetStrategiesBlocksDisabledRoutesWithField2()
    {
        $erpName = ' Mabang';//马帮

        $endpoints = [
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders', 'data' => ['orderType' => 'bill_to_third']],
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders', 'data' => ['orderType' => 'customer_label']],
        ];

        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], array_merge(['erpName' => $erpName], $endpoint['data']));

            if ($endpoint['data']['orderType'] === 'bill_to_third') {
                $response->assertStatus(422);
                $response->assertJson(['message' => '该接口暂未开放']);
            } else {
                // 不传其他参数 这里会显性错误某某字段没有传，不会是 422 肯定是 400
                $response->assertStatus(400);
            }
        }

        // 测试一个正常没有封禁的接口
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/warehouses', ['erpName' => $erpName]);
        $response->assertStatus(200);
    }

    /**
     * test 赛狐 受限接口
     * // 入库单
     * 'api.v3.inbound-order.store',
     * 'api.v3.inbound-order.show',
     * 'api.v3.inbound-order.index',
     * 'api.v3.inbound-order.update',
     * 'api.v3.inbound-order.destroy',
     * // 出库单限制 批量确认 批量确认查询
     * 'api.v3.outboundOrders.batchConfirm',
     * 'api.v3.outboundOrders.batchConfirmTask',
     * // 运费计算
     * 'api.v3.shipping-channels.charge-calculate'
     *
     * @group v32
     */
    public function testGetStrategiesBlocksDisabledRoutesWithField3()
    {
        $erpName = 'SELLFOX';// 赛狐

        $endpoints = [
            ['method' => 'POST', 'uri' => 'api/v3/inbound-orders'],
            ['method' => 'GET', 'uri' => 'api/v3/inbound-orders/1'],
            ['method' => 'GET', 'uri' => 'api/v3/inbound-orders'],
            ['method' => 'PUT', 'uri' => 'api/v3/inbound-orders/1'],
            ['method' => 'DELETE', 'uri' => 'api/v3/inbound-orders/1'],
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders/batch-confirm'],
            ['method' => 'GET', 'uri' => 'api/v3/outbound-orders/batch-confirm-task/1'],
        ];

        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], ['erpName' => $erpName]);
            $response->assertJson(['message' => '该接口暂未开放']);
        }

        // 测试一个正常没有封禁的接口
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/warehouses', ['erpName' => $erpName]);
        $response->assertStatus(200);
    }

    /**
     *  ShopElf - 指定接口 限制 网店精灵
     *  出库单(三方直连)
     * // 入库单
     * 'api.v3.inbound-order.store',
     * 'api.v3.inbound-order.show',
     * 'api.v3.inbound-order.index',
     * 'api.v3.inbound-order.update',
     * 'api.v3.inbound-order.destroy',
     * // 产品
     * 'api.v3.commodities.index',
     * 'api.v3.commodities.show',
     * // 运费计算
     * 'api.v3.shipping-channels.charge-calculate'
     * @group v32
     */
    public function testGetStrategiesBlocksDisabledRoutesWithField4()
    {
        $erpName = 'ShopElf';

        $endpoints = [
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders', 'data' => ['orderType' => 'bill_to_third']],
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders', 'data' => ['orderType' => 'customer_label']],
        ];

        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], array_merge(['erpName' => $erpName], $endpoint['data']));

            if ($endpoint['data']['orderType'] === 'bill_to_third') {
                $response->assertStatus(422);
                $response->assertJson(['message' => '该接口暂未开放']);
            } else {
                // 不传其他参数 这里会显性错误某某字段没有传，不会是 422 肯定是 400
                $response->assertStatus(400);
            }
        }

        // 常规黑名单
        $endpoints = [
            ['method' => 'POST', 'uri' => 'api/v3/inbound-orders'],
            ['method' => 'GET', 'uri' => 'api/v3/inbound-orders/1'],
            ['method' => 'GET', 'uri' => 'api/v3/inbound-orders'],
            ['method' => 'PUT', 'uri' => 'api/v3/inbound-orders/1'],
            ['method' => 'DELETE', 'uri' => 'api/v3/inbound-orders/1'],
        ];
        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], ['erpName' => $erpName]);
            $response->assertStatus(422);
            $response->assertJson(['message' => '该接口暂未开放']);
        }

        // 测试一个正常没有封禁的接口
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/warehouses', ['erpName' => $erpName]);
        $response->assertStatus(200);
    }

    /**
     * 通途（ERP_TTOOL）接口范围
     * 仓库接口
     * 库存接口
     * 出库单（一件代发、平台自提（上传））
     * 物流渠道
     * @group v32
     */
    public function testGetStrategiesBlocksDisabledRoutesWithField5()
    {
        $erpName = 'TTool';

        $endpoints = [
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders', 'data' => ['orderType' => 'bill_to_third']],
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders', 'data' => ['orderType' => 'customer_label']],
        ];

        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], array_merge(['erpName' => $erpName], $endpoint['data']));

            if ($endpoint['data']['orderType'] === 'bill_to_third') {
                $response->assertStatus(422);
                $response->assertJson(['message' => '该接口暂未开放']);
            } else {
                // 不传其他参数 这里会显性错误某某字段没有传，不会是 422 肯定是 400
                $response->assertStatus(400);
            }
        }

        // 常规黑名单
        // 'api.v3.inbound-order.store',
        //        'api.v3.inbound-order.show',
        //        'api.v3.inbound-order.index',
        //        'api.v3.inbound-order.update',
        //        'api.v3.inbound-order.destroy',
        //        // 产品
        //        'api.v3.commodities.index',
        //        'api.v3.commodities.show',
        //        // 出库单不需要批量确认
        //        'api.v3.outboundOrders.batchConfirm',
        //        'api.v3.outboundOrders.batchConfirmTask',
        //        // 运费计算
        //        'api.v3.shipping-channels.charge-calculate'
        $endpoints = [
            ['method' => 'POST', 'uri' => 'api/v3/inbound-orders'],
            ['method' => 'GET', 'uri' => 'api/v3/inbound-orders/1'],
            ['method' => 'GET', 'uri' => 'api/v3/inbound-orders'],
            ['method' => 'PUT', 'uri' => 'api/v3/inbound-orders/1'],
            ['method' => 'DELETE', 'uri' => 'api/v3/inbound-orders/1'],
            ['method' => 'GET', 'uri' => 'api/v3/commodities'],
            ['method' => 'GET', 'uri' => 'api/v3/commodities/1'],
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders/batch-confirm'],
            ['method' => 'GET', 'uri' => 'api/v3/outbound-orders/batch-confirm-task/1'],
            ['method' => 'POST', 'uri' => 'api/v3/shipping-channels/charge-calculate'],
        ];
        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], ['erpName' => $erpName]);
            $response->assertStatus(422);
            $response->assertJson(['message' => '该接口暂未开放']);
        }

        // 测试一个正常没有封禁的接口
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/warehouses', ['erpName' => $erpName]);
        $response->assertStatus(200);
    }

    /**
     * 限制 白名单 可访问名单
     * 鲸会ERP
     *  指定接口 限制 白名单 可访问名单
     *  出库单(三方直连)
     *  出库单列表 /api/v3/outbound-orders api.v3.outboundOrders.index
     *  仓库列表 /api/v3/warehouses api.v3.warehouses.index
     *  产品列表 /api/v3/commodities api.v3.commodities.index
     *  库存列表 api.v3.warehouse-storages.stocks
     * @group v331
     */
    public function testGetStrategiesBlocksDisabledRoutesWithField6()
    {
        $erpName = User::ERP_JHERP;
        $endpoints = [
            ['method' => 'GET', 'uri' => 'api/v3/outbound-orders'],// 出库单列表
            ['method' => 'GET', 'uri' => 'api/v3/warehouses'],// 仓库列表
            ['method' => 'GET', 'uri' => 'api/v3/commodities'], // 产品列表
            ['method' => 'GET', 'uri' => 'api/v3/warehouse-storages/stocks'],
        ];
        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], ['erpName' => $erpName]);
            $response->assertStatus(200);
        }

        // 验证没有在白名单中的接口会被拒绝访问
        $endpoints = [
            ['method' => 'POST', 'uri' => 'api/v3/inbound-orders'],
            ['method' => 'GET', 'uri' => 'api/v3/inbound-orders/1'],
            ['method' => 'GET', 'uri' => 'api/v3/inbound-orders'],
            ['method' => 'PUT', 'uri' => 'api/v3/inbound-orders/1'],
            ['method' => 'DELETE', 'uri' => 'api/v3/inbound-orders/1'],
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders/batch-confirm'],
            ['method' => 'GET', 'uri' => 'api/v3/outbound-orders/batch-confirm-task/1'],
        ];
        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], ['erpName' => $erpName]);
            $response->assertStatus(422);
            $response->assertJson(['message' => '该接口暂未开放']);
        }
    }

    /**
     * 限制 白名单 可访问名单
     * 领星 WMS
     *  指定接口 限制 白名单 可访问名单
     * // 仓库列表
     * 'api.v3.warehouses.index',
     * // 物流渠道列表
     * 'api.v3.shipping-channels',
     * // 创建出库单(一件代发、平台自提（上传））
     * 'api.v3.outboundOrders.store',
     * // 作废出库单
     * 'api.v3.outboundOrders.destroy',
     * // 出库单详情
     * 'api.v3.outboundOrders.show',
     * 'api.v3.outboundOrders.erpShow',
     * // 出库单限制 批量确认 批量确认查询
     * 'api.v3.outboundOrders.batchConfirm',
     * 'api.v3.outboundOrders.batchConfirmTask',
     * @group v3312
     */
    public function testGetStrategiesBlocksDisabledRoutesWithField7()
    {
        $erpName = User::ERP_LINGXING_WMS;
        // 创建一个产品
        $commodity =  factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $endpoints = [
            ['method' => 'GET', 'uri' => 'api/v3/warehouses'],// 仓库列表
            ['method' => 'GET', 'uri' => 'api/v3/shipping-channels'],// 物流渠道列表
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders/batch-confirm'],
            ['method' => 'GET', 'uri' => 'api/v3/commodities/' . $commodity->id],
        ];
        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], ['erpName' => $erpName]);
            $response->assertStatus(200);
        }
        $endpoints = [
            ['method' => 'DELETE', 'uri' => 'api/v3/outbound-orders/1', 'message' => '订单不存在: 1'],
            ['method' => 'GET', 'uri' => 'api/v3/outbound-orders/1', 'message' => '找不到订单1'],
            ['method' => 'GET', 'uri' => 'api/v3/outbound-orders/batch-confirm-task/1', 'message' => '找不到该任务'],
        ];
        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], ['erpName' => $erpName]);
            $response->assertStatus(422);
            $response->assertJson(['message' => $endpoint['message']]);
        }


        $endpoints = [
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders', 'data' => ['orderType' => 'bill_to_third']],
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders', 'data' => ['orderType' => 'customer_label']],
        ];

        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], array_merge(['erpName' => $erpName], $endpoint['data']));

            if ($endpoint['data']['orderType'] === 'bill_to_third') {
                $response->assertStatus(422);
                $response->assertJson(['message' => '该接口暂未开放']);
            } else {
                // 不传其他参数 这里会显性错误某某字段没有传，不会是 422 肯定是 400
                $response->assertStatus(400);
            }
        }

        // 验证没有在白名单中的接口会被拒绝访问
        $endpoints = [
            ['method' => 'POST', 'uri' => 'api/v3/inbound-orders'],
            ['method' => 'GET', 'uri' => 'api/v3/inbound-orders/1'],
            ['method' => 'GET', 'uri' => 'api/v3/inbound-orders'],
            ['method' => 'PUT', 'uri' => 'api/v3/inbound-orders/1'],
            ['method' => 'DELETE', 'uri' => 'api/v3/inbound-orders/1'],
        ];
        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], ['erpName' => $erpName]);
            $response->assertStatus(422);
            $response->assertJson(['message' => '该接口暂未开放']);
        }
    }

    /**
     *  ODOO - 指定接口 限制
     * // 物流渠道列表
     * 'api.v3.shipping-channels',
     * // 产品详情
     * 'api.v3.commodities.show',
     * // 创建出库单(一件代发）
     * 'api.v3.outboundOrders.store',
     * // 出库单详情
     * 'api.v3.outboundOrders.show',
     * // 创建入库单
     * 'api.v3.inbound-order.store',
     * // 入库单详情
     * 'api.v3.inbound-order.show',
     * // 物流信息
     * 'api.v3.shipping-channels.tracking-info'
     * @group v3212
     */
    public function testGetStrategiesBlocksDisabledRoutesWithField8()
    {
        $erpName = 'ODOO';

        $endpoints = [
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders', 'data' => ['orderType' => 'bill_to_third']],
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders', 'data' => ['orderType' => 'customer_label']],
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders', 'data' => ['orderType' => 'outbound_order']],
        ];

        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], array_merge(['erpName' => $erpName], $endpoint['data']));

            if ($endpoint['data']['orderType'] === 'bill_to_third' || $endpoint['data']['orderType'] === 'customer_label') {
                $response->assertStatus(422);
                $response->assertJson(['message' => '该接口暂未开放']);
            } else {
                // 不传其他参数 这里会显性错误某某字段没有传，不会是 422 肯定是 400
                $response->assertStatus(400);
            }
        }

        // 常规白名单
        $endpoints = [
            ['method' => 'GET', 'uri' => 'api/v3/shipping-channels'],//物流渠道列表
            ['method' => 'GET', 'uri' => 'api/v3/commodities/1'],//产品详情
            ['method' => 'GET', 'uri' => 'api/v3/outbound-orders/1'],//出库单详情
            ['method' => 'GET', 'uri' => 'api/v3/shipping-channels/tracking-info'],//物流信息详情
            ['method' => 'POST', 'uri' => 'api/v3/inbound-orders'],//创建入库单
            ['method' => 'GET', 'uri' => 'api/v3/inbound-orders/1'],//入库单详情
        ];
        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], ['erpName' => $erpName]);
            $response->assertStatus(400);
        }

        // 来一个不在白名单的接口
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/warehouses', ['erpName' => $erpName]);
        $response->assertStatus(422);
    }

    /**
     *  JSTERP - 指定接口 限制
     * 1.仓库列表
     * 2.物流渠道列表
     * 3.创建出库单 （一件代发、平台自提（上传））
     * 4.出库单详情
     * 5.作废出库单
     * 6.库存列表
     * @group v3212
     */
    public function testGetStrategiesBlocksDisabledRoutesWithField9()
    {
        $erpName = 'JSTERP';

        $endpoints = [
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders', 'data' => ['orderType' => 'bill_to_third']],
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders', 'data' => ['orderType' => 'customer_label']],
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders', 'data' => ['orderType' => 'outbound_order']],
        ];

        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], array_merge(['erpName' => $erpName], $endpoint['data']));

            if ($endpoint['data']['orderType'] === 'bill_to_third') {
                $response->assertStatus(422);
                $response->assertJson(['message' => '该接口暂未开放']);
            } else {
                // 不传其他参数 这里会显性错误某某字段没有传，不会是 422 肯定是 400
                $response->assertStatus(400);
            }
        }

        // 常规白名单
        $endpoints = [
            ['method' => 'GET', 'uri' => 'api/v3/warehouses'],// 仓库列表
            ['method' => 'GET', 'uri' => 'api/v3/shipping-channels'],//物流渠道列表
            ['method' => 'GET', 'uri' => 'api/v3/outbound-orders/1'],//出库单详情
            ['method' => 'DELETE', 'uri' => 'api/v3/outbound-orders/1'],//作废出库单
            ['method' => 'GET', 'uri' => 'api/v3/warehouse-storages/stocks'],
        ];
        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], ['erpName' => $erpName]);
            $response->assertStatus(400);
        }

        // 来一个不在白名单的接口
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/inbound-orders', ['erpName' => $erpName]);
        $response->assertStatus(422);
    }

    /**
     *  JACKYUN - 指定接口 限制
     * 1.查询产品
     * 2.查询库存
     * 3.仓库列表
     * 4.出库单创建
     * 5.作废出库单
     * 6.出库单详情
     * 7.批量确认订单
     * 8.物流渠道列表查询
     * @group v3212
     */
    public function testGetStrategiesBlocksDisabledRoutesWithField10()
    {
        $erpName = 'JACKYUN';

        // 常规白名单
        $endpoints = [
            ['method' => 'GET', 'uri' => 'api/v3/commodities'],// 查询产品
            ['method' => 'GET', 'uri' => 'api/v3/commodities/1'],// 查询产品详情
            ['method' => 'GET', 'uri' => 'api/v3/warehouse-storages/stocks'],//查询库存
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders'],// 出库单创建
            ['method' => 'DELETE', 'uri' => 'api/v3/outbound-orders/1'],//作废出库单
            ['method' => 'GET', 'uri' => 'api/v3/outbound-orders/1'],//出库单详情
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders/batch-confirm'],//批量确认订单
            ['method' => 'GET', 'uri' => 'api/v3/shipping-channels'],//物流渠道列表
        ];
        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], ['erpName' => $erpName]);
            $response->assertStatus(400);
        }

        // 来一个不在白名单的接口
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/inbound-orders', ['erpName' => $erpName]);
        $response->assertStatus(422);
    }

    /**
     *  WDT - 指定接口 限制
     * 1.物流渠道列表
     * 2.库存列表
     * 3.创建出库单（一件代发、平台自提（上传））
     * 4.出库单详情
     * 5.作废出库单
     * @group v3test
     */
    public function testGetStrategiesBlocksDisabledRoutesWithField11()
    {
        $erpName = 'WDT';

        $endpoints = [
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders', 'data' => ['orderType' => 'bill_to_third']],
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders', 'data' => ['orderType' => 'customer_label']],
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders', 'data' => ['orderType' => 'outbound_order']],
        ];

        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], array_merge(['erpName' => $erpName], $endpoint['data']));

            if ($endpoint['data']['orderType'] === 'bill_to_third') {
                $response->assertStatus(422);
                $response->assertJson(['message' => '该接口暂未开放']);
            } else {
                // 不传其他参数 这里会显性错误某某字段没有传，不会是 422 肯定是 400
                $response->assertStatus(400);
            }
        }

        // 常规白名单
        $endpoints = [
            ['method' => 'GET', 'uri' => 'api/v3/shipping-channels'],//物流渠道列表
            ['method' => 'GET', 'uri' => 'api/v3/warehouse-storages/stocks'],//查询库存
            ['method' => 'GET', 'uri' => 'api/v3/outbound-orders/1'],//出库单详情
            ['method' => 'DELETE', 'uri' => 'api/v3/outbound-orders/1'],//作废出库单
        ];
        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], ['erpName' => $erpName]);
            $response->assertStatus(400);
        }

        // 来一个不在白名单的接口
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/inbound-orders', ['erpName' => $erpName]);
        $response->assertStatus(422);
    }

    /**
     *  WDT - 指定接口 限制
     * 1. 库存列表
     * 2. 创建出库单（一件代发）
     * 3. 出库单详情
     * @group v3test22
     */
    public function testGetStrategiesBlocksDisabledRoutesWithField12()
    {
        $erpName = User::ERP_YARBO;

        $endpoints = [
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders', 'data' => ['orderType' => 'bill_to_third']],
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders', 'data' => ['orderType' => 'customer_label']],
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders', 'data' => ['orderType' => 'outbound_order']],
        ];

        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], array_merge(['erpName' => $erpName], $endpoint['data']));

            if ($endpoint['data']['orderType'] === 'bill_to_third' || $endpoint['data']['orderType'] === 'customer_label') {
                $response->assertStatus(422);
                $response->assertJson(['message' => '该接口暂未开放']);
            } else {
                // 不传其他参数 这里会显性错误某某字段没有传，不会是 422 肯定是 400
                $response->assertStatus(400);
            }
        }
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1
        ]);
        // 常规白名单
        $endpoints = [
            ['method' => 'GET', 'uri' => 'api/v3/outbound-orders/'. $order->id],//出库单详情
        ];
        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], ['erpName' => $erpName]);
            //断言找不到订单
            $response->assertStatus(422);
            $response->assertJson([
                'message' => '找不到订单' . $order->id
            ]);
        }

        // 来一个不在白名单的接口
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', 'api/v3/inbound-orders', ['erpName' => $erpName]);
        $response->assertStatus(422);
    }

    /**
     * 限制 白名单 可访问名单
     * 领星
     * 1.仓库列表
     * 2.产品列表
     * 3.库存列表
     * 4.创建出库单（一件代发、平台自提（上传））
     * 5.出库单详情
     * 6.作废出库单
     * 7.物流渠道列表
     * @group v3test2
     */
    public function testGetStrategiesBlocksDisabledRoutesWithField13()
    {
        // 创建一个出库单
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1
        ]);
        $erpName = User::ERP_LINGXING;
        $endpoints = [
            ['method' => 'GET', 'uri' => 'api/v3/warehouses'],// 仓库列表
            ['method' => 'GET', 'uri' => 'api/v3/commodities'], // 产品列表
            ['method' => 'GET', 'uri' => 'api/v3/warehouse-storages/stocks'],
            ['method' => 'GET', 'uri' => 'api/v3/shipping-channels'],// 物流渠道列表
        ];
        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], ['erpName' => $erpName]);
            $response->assertStatus(200);
        }
        $endpoints = [
            ['method' => 'DELETE', 'uri' => 'api/v3/outbound-orders/1', 'message' => '订单不存在: 1'],
            ['method' => 'GET', 'uri' => 'api/v3/outbound-orders/1', 'message' => '找不到订单1'],
        ];
        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], ['erpName' => $erpName]);
            $response->assertStatus(422);
            $response->assertJson(['message' => $endpoint['message']]);
        }


        $endpoints = [
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders', 'data' => ['orderType' => 'bill_to_third']],
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders', 'data' => ['orderType' => 'customer_label']],
        ];

        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], array_merge(['erpName' => $erpName], $endpoint['data']));

            if ($endpoint['data']['orderType'] === 'bill_to_third') {
                $response->assertStatus(422);
                $response->assertJson(['message' => '该接口暂未开放']);
            } else {
                // 不传其他参数 这里会显性错误某某字段没有传，不会是 422 肯定是 400
                $response->assertStatus(400);
            }
        }

        // 验证没有在白名单中的接口会被拒绝访问
        $endpoints = [
            ['method' => 'POST', 'uri' => 'api/v3/inbound-orders'],
            ['method' => 'GET', 'uri' => 'api/v3/inbound-orders/1'],
            ['method' => 'GET', 'uri' => 'api/v3/inbound-orders'],
            ['method' => 'PUT', 'uri' => 'api/v3/inbound-orders/1'],
            ['method' => 'DELETE', 'uri' => 'api/v3/inbound-orders/1'],
        ];
        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], ['erpName' => $erpName]);
            $response->assertStatus(422);
            $response->assertJson(['message' => '该接口暂未开放']);
        }
    }

    /**
     * 限制 白名单 可访问名单
     * Netsuite
     * 1.仓库列表
     * 2.物流渠道列表
     * 3.产品列表
     * 4.库存列表
     * 5.创建入库单
     * 6.入库单详情
     * 7.创建出库单
     * 8.出库单详情
     * 9.废作出库单
     * 10.出库单列表
     * 11.入库单列表
     * @group v3test23
     */
    public function testGetStrategiesBlocksDisabledRoutesWithField14()
    {
        $erpName = User::ERP_NETSUITE;
        $endpoints = [
            ['method' => 'GET', 'uri' => 'api/v3/warehouses'],// 仓库列表
            ['method' => 'GET', 'uri' => 'api/v3/commodities'], // 产品列表
            ['method' => 'GET', 'uri' => 'api/v3/warehouse-storages/stocks'],
            ['method' => 'GET', 'uri' => 'api/v3/shipping-channels'],// 物流渠道列表
            ['method' => 'GET', 'uri' => 'api/v3/inbound-orders'],// 入库单列表
            ['method' => 'GET', 'uri' => 'api/v3/outbound-orders'],// 出库单列表
        ];
        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], ['erpName' => $erpName]);
            $response->assertStatus(200);
        }
        $endpoints = [
            ['method' => 'DELETE', 'uri' => 'api/v3/outbound-orders/1', 'message' => '订单不存在: 1'],
            ['method' => 'GET', 'uri' => 'api/v3/outbound-orders/1', 'message' => '找不到订单1'],
            ['method' => 'POST', 'uri' => 'api/v3/inbound-orders', 'message' => '是否至美通承运必需填写'],//创建入库单
            ['method' => 'GET', 'uri' => 'api/v3/inbound-orders/1', 'message' => '入库单不存在'],//入库单详情
        ];
        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], ['erpName' => $erpName]);
            $response->assertJson(['message' => $endpoint['message']]);
        }


        $endpoints = [
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders', 'data' => ['orderType' => 'bill_to_third']],
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders', 'data' => ['orderType' => 'customer_label']],
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders', 'data' => ['orderType' => 'outbound_order']],
        ];

        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], array_merge(['erpName' => $erpName], $endpoint['data']));

            if ($endpoint['data']['orderType'] === 'bill_to_third' || $endpoint['data']['orderType'] === 'customer_label') {
                $response->assertStatus(422);
                $response->assertJson(['message' => '该接口暂未开放']);
            } else {
                // 不传其他参数 这里会显性错误某某字段没有传，不会是 422 肯定是 400
                $response->assertStatus(400);
            }
        }

        // 验证没有在白名单中的接口会被拒绝访问
        $endpoints = [
            ['method' => 'DELETE', 'uri' => 'api/v3/inbound-orders/1'],
        ];
        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], ['erpName' => $erpName]);
            $response->assertStatus(422);
            $response->assertJson(['message' => '该接口暂未开放']);
        }
    }

    /**
     * 限制 白名单 可访问名单
     * HTYWMS
     * 1.查询产品
     * 2.创建入库单
     * 3.查询入库单详情
     * 4.创建出库单
     * 5.创建出库单(一件代发、平台自提（上传）
     * 6.作废出库单
     * @group v3test3
     */
    public function testGetStrategiesBlocksDisabledRoutesWithField15()
    {
        $erpName = User::ERP_HTYWMS;
        $endpoints = [
            ['method' => 'GET', 'uri' => 'api/v3/commodities'], // 产品列表
        ];
        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], ['erpName' => $erpName]);
            $response->assertStatus(200);
        }
        $endpoints = [
            ['method' => 'DELETE', 'uri' => 'api/v3/outbound-orders/1', 'message' => '订单不存在: 1'],
            ['method' => 'POST', 'uri' => 'api/v3/inbound-orders', 'message' => '是否至美通承运必需填写'],//创建入库单
            ['method' => 'GET', 'uri' => 'api/v3/inbound-orders/1', 'message' => '入库单不存在'],//入库单详情
        ];
        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], ['erpName' => $erpName]);
            $response->assertJson(['message' => $endpoint['message']]);
        }


        $endpoints = [
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders', 'data' => ['orderType' => 'bill_to_third']],
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders', 'data' => ['orderType' => 'customer_label']],
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders', 'data' => ['orderType' => 'outbound_order']],
        ];

        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], array_merge(['erpName' => $erpName], $endpoint['data']));

            if ($endpoint['data']['orderType'] === 'bill_to_third') {
                $response->assertStatus(422);
                $response->assertJson(['message' => '该接口暂未开放']);
            } else {
                // 不传其他参数 这里会显性错误某某字段没有传，不会是 422 肯定是 400
                $response->assertStatus(400);
            }
        }

        // 验证没有在白名单中的接口会被拒绝访问
        $endpoints = [
            ['method' => 'DELETE', 'uri' => 'api/v3/inbound-orders/1'],
        ];
        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], ['erpName' => $erpName]);
            $response->assertStatus(422);
            $response->assertJson(['message' => '该接口暂未开放']);
        }
    }

    /**
     * 限制 白名单 可访问名单
     * jijiaERP
     * 1.查询仓库 /api/v3/warehouses api.v3.warehouses.index
     * 2.查询物流渠道列表 /api/v3/shipping-channels
     * 3.查询库存 /api.v3.warehouse-storages.stocks
     * 4.查询产品 /api/v3/commodities api.v3.commodities.index
     * 5.推送订单(一件代发、平台自提（上传））/api/v3/outbound-orders
     * 6.查询订单 /api/v3/outbound-orders/1
     * 7.取消订单 /api/v3/outbound-orders/{id}
     * @group v3test312
     */
    public function testGetStrategiesBlocksDisabledRoutesWithField16()
    {
        $erpName = User::ERP_JIJIA;
        $endpoints = [
            ['method' => 'GET', 'uri' => 'api/v3/warehouses'],// 仓库列表
            ['method' => 'GET', 'uri' => 'api/v3/commodities'], // 产品列表
            ['method' => 'GET', 'uri' => 'api/v3/warehouse-storages/stocks'],// 库存
            ['method' => 'GET', 'uri' => 'api/v3/shipping-channels'],// 查询物流渠道列表
        ];
        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], ['erpName' => $erpName]);
            $response->assertStatus(200);
        }
        $endpoints = [
            ['method' => 'DELETE', 'uri' => 'api/v3/outbound-orders/1', 'message' => '订单不存在: 1'],
            ['method' => 'GET', 'uri' => 'api/v3/outbound-orders/1', 'message' => '找不到订单1'],//入库单详情
        ];
        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], ['erpName' => $erpName]);
            $response->assertJson(['message' => $endpoint['message']]);
        }


        $endpoints = [
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders', 'data' => ['orderType' => 'bill_to_third']],
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders', 'data' => ['orderType' => 'customer_label']],
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders', 'data' => ['orderType' => 'outbound_order']],
        ];

        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], array_merge(['erpName' => $erpName], $endpoint['data']));

            if ($endpoint['data']['orderType'] === 'bill_to_third') {
                $response->assertStatus(422);
                $response->assertJson(['message' => '该接口暂未开放']);
            } else {
                // 不传其他参数 这里会显性错误某某字段没有传，不会是 422 肯定是 400
                $response->assertStatus(400);
            }
        }

        // 验证没有在白名单中的接口会被拒绝访问
        $endpoints = [
            ['method' => 'DELETE', 'uri' => 'api/v3/inbound-orders/1'],
        ];
        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], ['erpName' => $erpName]);
            $response->assertStatus(422);
            $response->assertJson(['message' => '该接口暂未开放']);
        }
    }

    /**
     * 限制 白名单 可访问名单
     * DataCaciques
     * // 1. 仓库列表
     * 'api.v3.warehouses.index',
     * // 2. 物流渠道列表
     * 'api.v3.shipping-channels',
     * // 3. 库存列表
     * 'api.v3.warehouse-storages.stocks',
     * // 4. 库存详情
     * 'api.v3.warehouse-storages.stocks.stockInfo',
     * // 5. 创建出库单（一件代发）
     * 'api.v3.outboundOrders.store',
     * // 6. 出库单详情
     * 'api.v3.outboundOrders.show',
     * // 7. 运输费用试算
     * 'api.v3.shipping-channels.charge-calculate',
     * // 8. 产品列表
     * 'api.v3.commodities.index',
     * // 9. 作废出库单
     * 'api.v3.outboundOrders.destroy',
     * @group v3test4
     */
    public function testGetStrategiesBlocksDisabledRoutesWithField17()
    {
        $erpName = User::ERP_DATACACIQUES;
        $endpoints = [
            ['method' => 'GET', 'uri' => 'api/v3/warehouses'],// 仓库列表
            ['method' => 'GET', 'uri' => 'api/v3/shipping-channels'],// 查询物流渠道列表
            ['method' => 'GET', 'uri' => 'api/v3/commodities'], // 产品列表
            ['method' => 'GET', 'uri' => 'api/v3/warehouse-storages/stocks'],// 库存
        ];
        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], ['erpName' => $erpName]);
            $response->assertStatus(200);
        }
        $endpoints = [
            ['method' => 'DELETE', 'uri' => 'api/v3/outbound-orders/1', 'message' => '订单不存在: 1'],
            ['method' => 'GET', 'uri' => 'api/v3/outbound-orders/1', 'message' => '找不到订单1'],//入库单详情
            ['method' => 'GET', 'uri' => 'api/v3/warehouse-storages/stocks/1', 'message' => '未找到产品'],// 库存详情
            ['method' => 'POST', 'uri' => 'api/v3/shipping-channels/charge-calculate', 'message' => '国家代码为必填项'],// 运费计算
        ];
        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], ['erpName' => $erpName]);
            $response->assertJson(['message' => $endpoint['message']]);
        }


        $endpoints = [
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders', 'data' => ['orderType' => 'bill_to_third']],
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders', 'data' => ['orderType' => 'customer_label']],
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders', 'data' => ['orderType' => 'outbound_order']],
        ];

        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], array_merge(['erpName' => $erpName], $endpoint['data']));

            if ($endpoint['data']['orderType'] === 'bill_to_third' || $endpoint['data']['orderType'] === 'customer_label') {
                $response->assertStatus(422);
                $response->assertJson(['message' => '该接口暂未开放']);
            } else {
                // 不传其他参数 这里会显性错误某某字段没有传，不会是 422 肯定是 400
                $response->assertStatus(400);
            }
        }

        // 验证没有在白名单中的接口会被拒绝访问
        $endpoints = [
            ['method' => 'DELETE', 'uri' => 'api/v3/inbound-orders/1'],
        ];
        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], ['erpName' => $erpName]);
            $response->assertStatus(422);
            $response->assertJson(['message' => '该接口暂未开放']);
        }
    }
    /**
     *  ODOO - 指定接口 限制
     * 1.仓库列表
     * 2.物流渠道列表
     * 3.产品列表
     * 4.库存列表
     * 5.创建入库单
     * 6.入库单详情
     * @group v32123
     *
     * 'STCT-Erp' // 街猫ERP
     */
    public function testGetStrategiesBlocksDisabledRoutesWithField18()
    {
        $erpName = User::ERP_STCTERP;

        // 常规白名单
        $endpoints = [
            ['method' => 'GET', 'uri' => 'api/v3/warehouses'],//仓库列表
            ['method' => 'GET', 'uri' => 'api/v3/shipping-channels'],//物流渠道列表
            ['method' => 'GET', 'uri' => 'api/v3/commodities'],//产品列表
            ['method' => 'GET', 'uri' => 'api/v3/warehouse-storages/stocks'],//库存列表
        ];
        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], ['erpName' => $erpName]);
            $response->assertStatus(200);
        }
        $endpoints = [
            ['method' => 'POST', 'uri' => 'api/v3/inbound-orders', 'message' => '是否至美通承运必需填写'],//创建入库单
            ['method' => 'GET', 'uri' => 'api/v3/inbound-orders/1', 'message' => '入库单不存在'],//入库单详情
        ];
        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], ['erpName' => $erpName]);
            $response->assertJson(['message' => $endpoint['message']]);
        }

        // 来一个不在白名单的接口
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/outbound-orders/1', ['erpName' => $erpName]);
        $response->assertStatus(422);
    }
    /**
     * 验证 ERP 映射 UserId 是否正确
     * @group v231
     */
    public function testERPUserMapping()
    {
        // 获取用户的 ERP 映射
        $userERPList = UsersERPNamesSeeder::userERPList('production');

        // 现在生产正确使用的 ERP 映射 参考：https://github.com/zipto/backend-app/issues/4091#issuecomment-2879982820
        $userERPListIn =
            [
                User::ERP_DIANXIAOMI =>
                [
                    80000, 82705, 83514, 83147, 81505,
                    83177, 83191, 83304, 82368, 81028,
                    83523, 81476, 82946, 83192, 83085,
                    83356, 83163, 83384, 83084, 83296,
                    82924, 83442, 83246, 82967, 82870,
                    83350, 82601, 82911, 83153, 83047,
                    83375, 83525, 83183, 82872, 82236,
                    83140, 82227, 81716, 83200, 83158,
                    82968, 83298, 82121, 83365, 83370,
                    82285, 83235, 82945, 83269, 83219,
                    82914, 83146, 83232, 83033, 83215,
                    83165, 81615, 83174, 83441, 83237,
                    84152, 83618, 83740, 83773, 83587,
                    83717, 83733, 84358, 83276, 83782,
                    84404, 84166, 83633, 84414, 84353,
                    83754, 83712, 83658, 83534, 83518,
                    83614, 83732, 82922, 83636, 83673,
                    83578, 83598, 83622
                ],
                User::ERP_YICANG =>
                [
                    80000, 81197, 83424, 83422, 83406,
                    83621, 83566, 83682, 83369, 83229,
                    82428, 82866, 83578
                ],
                User::ERP_MABANG =>
                [
                    82670, 83193, 82490, 80050, 82818,
                    82247, 82978, 83058, 83228, 83284,
                    83444, 82405, 83076, 82981, 83013,
                    83692, 83575
                ],
                User::ERP_LINGXING =>
                [
                    82607, 82612, 82597, 82601, 83388,
                    83227, 83154, 83034, 83995, 83596,
                    83668, 83782, 81716, 83658, 82978,
                    81672, 82780, 83549, 83228, 83693,
                    83557, 83740, 84310, 82967, 84232,
                    83689, 83478, 83652, 82982, 83508,
                    83573, 83681, 83461, 83564, 83226,
                    83635, 83431, 82735, 82277, 83269,
                    83470, 83375, 82705, 83514, 83147,
                    81505, 83191, 83304, 82368, 81028,
                    83523, 81476, 82946, 83192, 83085,
                    83356, 83163, 83384, 83084, 83296,
                    82924, 83442, 83246, 82870, 83350,
                    82911, 83153, 83047, 83525, 83183,
                    82872, 82236, 83140, 82227, 83200,
                    83158, 82968, 83298, 82121, 83365,
                    83370, 82285, 83235, 82945, 83219,
                    82914, 83146, 83232, 83033, 83215,
                    83165, 81615, 83174, 83441, 83237,
                    84152, 83618, 83773, 83587, 83717,
                    83733, 84358, 83276, 84404, 83766,
                    83247, 82294, 83642, 83281, 84386,
                    82667, 83185
                ],
                User::ERP_SELLFOX =>
                [
                    83648, 83593, 83483, 83143, 83340
                ],
                User::ERP_SHOPELF =>
                [
                    82299
                ],
                User::ERP_TONGTU =>
                [
                    83346, 82199, 82436, 83645
                ],
                User::ERP_JHERP =>
                [
                    83538, 83410, 81904, 82848, 82124,
                    82229, 83109, 83434, 83199, 82612,
                    83248, 83056, 83471
                ],
                User::ERP_LINGXING_WMS =>
                [
                    81672, 83533
                ],
                User::ERP_SOGOODSELLER =>
                [
                    81904
                ],
                User::ERP_ODOO =>
                [
                    82285
                ],
                User::ERP_JSTERP =>
                [
                    83156, 83279, 83742
                ],
                User::ERP_JACKYUN =>
                [
                    83689, 84278, 83589, 83779
                ],
                User::ERP_WDT =>
                [
                    83116, 83236, 83196, 83191, 83360,
                    81764, 83215, 83537
                ],
                User::ERP_YARBO =>
                [
                    82949
                ],
                User::ERP_NETSUITE =>
                [
                    84418
                ]
            ];
        // 验证映射关系
        foreach ($userERPListIn as $erpName => $userIds) {
            foreach ($userIds as $userId) {
                if (in_array('DXM', $userERPList[$userId])){
                    $this->assertTrue(in_array($erpName, $userERPList[$userId]), "用户 {$userId} 未开通该ERP: {$erpName}");
                }
            }
        }
        // 验证测试环境 isUserERP 方法 Other 是否通过
        $this->assertTrue(User::isUserERP($this->user->id, 'Other'), '测试环境 isUserERP 方法 Other 未通过');
    }

    /**
     * test 客户{:userId}未开通该ERP, 请联系客服
     * @group v3test3
     */
    public function testUserNotSupportERP(){
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/warehouses', ['erpName' => 'test']);
        $response->assertStatus(400);
        $response->assertJson([
            'message' => '客户 80000 未开通该ERP, 请联系客服'
        ]);
    }

    /**
     * 测试命令运行正常并输出“检查完成”。
     */
    public function testCommandRunsSuccessfullyWhenErpNamesMatch()
    {
        $this->artisan('check:users-erp-names')
            ->expectsOutput('检查完成');
    }

    /**
     * 测试当 isUserERP 返回 false 时，能正确报告错误 ERP。
     */
    public function testCommandDetectsInvalidErpInIsUserErpMethod()
    {
        // 插入一个含错误 ERP 的用户
        User::query()->updateOrCreate(
            ['id' => 80000],
            ['erp_names' => ['FakeERP']]
        );

        $this->artisan('check:users-erp-names')
            ->expectsOutput('用户 80000 的 erp_names 字段不符合预期，请检查');
    }


    /**
     * 测试 错误的app.env 环境
     * @group 2133
     */
    public function testCommandDetectsInvalidErpInIsUserErpMethod2()
    {
        $this->app['env'] = 'local222';
        $this->artisan('check:users-erp-names')
            ->expectsOutput('获取用户 ERP 映射关系失败: 错误环境：local222');
    }

    /**
     * 测试 testing 环境的用户 ERP 映射是否返回正确结构
     */
    public function testUserErpListReturnsCorrectStructureForTesting()
    {
        $result = UsersERPNamesSeeder::userERPList('testing');

        // 应返回数组
        $this->assertIsArray($result);

        // 应该包含用户 80000
        $this->assertArrayHasKey(80000, $result);

        // ERP 名称数组
        $erpList = $result[80000];

        $this->assertIsArray($erpList);
        $this->assertContains('Other', $erpList);
        $this->assertContains('DXM', $erpList);
    }

    /**
     * 测试 develop 环境返回的格式是否符合预期
     */
    public function testUserErpListReturnsCorrectStructureForDevelop()
    {
        $result = UsersERPNamesSeeder::userERPList('develop');

        $this->assertIsArray($result);

        // 至少应该包含一个用户 ID
        $this->assertNotEmpty($result);

        foreach ($result as $erp) {
            $this->assertIsArray($erp);
        }
    }

    /**
     * 测试非法环境抛出异常
     */
    public function testUserErpListThrowsExceptionForInvalidEnv()
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('错误环境');

        UsersERPNamesSeeder::userERPList('invalid_env');
    }
}
// @codingStandardsIgnoreEnd
