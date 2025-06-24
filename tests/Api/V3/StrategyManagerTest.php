<?php

namespace Tests\Api\V3;

use App\Http\Controllers\Api\V3\Strategy\Strategies\V3ApiDefaultStrategy;
use App\Http\Controllers\Api\V3\Strategy\Strategies\V3ApiERPDXMStrategy;
use App\Http\Controllers\Api\V3\Strategy\Strategies\V3ApiUser80000Strategy;
use App\Http\Controllers\Api\V3\Strategy\StrategyManager;
use App\ShippingChannel;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;
use Tests\TestCase;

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
     * 'api.v3.outboundDirectOrders.destroy',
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
        $endpoints = [
            ['method' => 'GET', 'uri' => 'api/v3/warehouses'],// 仓库列表
            ['method' => 'GET', 'uri' => 'api/v3/shipping-channels'],// 物流渠道列表
            ['method' => 'POST', 'uri' => 'api/v3/outbound-orders/batch-confirm'],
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
}
// @codingStandardsIgnoreEnd
