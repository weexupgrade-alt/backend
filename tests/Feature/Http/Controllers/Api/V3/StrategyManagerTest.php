<?php

namespace Tests\Feature\Http\Controllers\Api\V3;

use App\User;
use Tests\FeatureTestCase;

// @codingStandardsIgnoreStart
class StrategyManagerTest extends FeatureTestCase
{
    /**
     *  MiaoShou - 指定接口 限制
     * // 仓库列表
     * 'api.v3.warehouses.index',
     * // 物流渠道列表
     * 'api.v3.shipping-channels',
     * // 产品列表
     * 'api.v3.commodities.index',
     * // 创建产品
     * 'api.v3.commodities.store',
     * // 库存列表
     * 'api.v3.warehouse-storages.stocks',
     * // 创建出库单(一件代发、平台自提（上传））
     * 'api.v3.outboundOrders.store',
     * // 出库单详情
     * 'api.v3.outboundOrders.show',
     * @group v3-miaoshou1
     *
     * 'Miaoshou' // 妙手
     */
    public function testGetStrategiesBlocksDisabledRoutesWithFieldMiaoShou()
    {
        $erpName = User::ERP_MIAOSHOW;
        // 常规白名单
        $endpoints = [
            ['method' => 'GET', 'uri' => route('api.v3.warehouses.index')],
            ['method' => 'GET', 'uri' => route('api.v3.shipping-channels')],
            ['method' => 'GET', 'uri' => route('api.v3.commodities.index')],
            ['method' => 'GET', 'uri' => route('api.v3.warehouse-storages.stocks')],
        ];
        $this->user->api_token = 'test';
        $this->user->erp_names = [$erpName];
        $this->user->save();
        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                    'Authorization' => 'Bearer ' . $this->user->api_token
                ])
                ->json('GET', $endpoint['uri'], ['erpName' => $erpName]);
            $response->assertStatus(200);
        }
        $endpoints = [
            ['method' => 'POST', 'uri' => route('api.v3.commodities.store'), 'message' => 'SKU 字段必须填写'],
            ['method' => 'POST', 'uri' => route('api.v3.outboundOrders.store'), 'message' => '订单类型必填'],
            ['method' => 'GET', 'uri' => route('api.v3.outboundOrders.show', ['orderId' => 1]), 'message' => '找不到订单1'],
            ['method' => 'GET', 'uri' => route('api.v3.outboundOrders.destroy', ['orderId' => 1]), 'message' => '找不到订单1'],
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
     * @return void
     * JSTERP - 指定接口 限制
     * 指定接口 限制 白名单 可访问名单
     * * 出库单(三方直连)
     * * 1.仓库列表
     * * 2.物流渠道列表
     * * 3.创建出库单 （一件代发、平台自提（上传）
     * * 4.出库单详情
     * * 5.作废出库单
     * * 6.库存列表
     * * 7.创建入库单
     * * 8.入库单详情
     * * 9.运费试算
     */
    public function testGetStrategiesBlocksDisabledRoutesWithField9()
    {
        $erpName = User::ERP_JSTERP;
        $this->user->api_token = 'test';
        $this->user->erp_names = [$erpName];
        $this->user->save();

        $endpoints = [
            ['method' => 'POST', 'uri' => route('api.v3.outboundOrders.store'), 'data' => ['orderType' => 'bill_to_third']],
            ['method' => 'POST', 'uri' => route('api.v3.outboundOrders.store'), 'data' => ['orderType' => 'customer_label']],
            ['method' => 'POST', 'uri' => route('api.v3.outboundOrders.store'), 'data' => ['orderType' => 'outbound_order']],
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
            ['method' => 'POST', 'uri' => route('api.v3.outboundOrders.store'), 'message' => '订单类型必填'],
            ['method' => 'GET', 'uri' => route('api.v3.outboundOrders.show', ['orderId' => 1]), 'message' => '找不到订单1'],
            ['method' => 'GET', 'uri' => route('api.v3.outboundOrders.destroy', ['orderId' => 1]), 'message' => '找不到订单1'],
        ];

        foreach ($endpoints as $endpoint) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json($endpoint['method'], $endpoint['uri'], ['erpName' => $erpName]);
            $response->assertJson(['message' => $endpoint['message']]);
        }
    }
}
// @codingStandardsIgnoreEnd
