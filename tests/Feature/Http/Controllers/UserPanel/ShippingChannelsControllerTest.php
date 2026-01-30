<?php

namespace Tests\Feature\Http\Controllers\UserPanel;

use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/UserPanel/ShippingChannelsController.php
 */
class ShippingChannelsControllerTest extends FeatureTestCase
{
    /**
     * 测试用户面板查询渠道JSON
     */
    public function testWhenShippingChannelsController()
    {
        $header = ['Authorization' => 'Bearer ' . config('user_panel_api.api_token')];
        $this->postJson(route('shipping-channels.query'), ['shipping_channel_key' => 'UPS_GRD', 'warehouse_id' => 1, 'user_id' => 80000], $header)
            ->assertOk()
            ->assertJsonFragment(['name' => 'UPS_GRD']);

        $this->postJson(route('shipping-channels.query'), ['shipping_channel_key' => 'NOT_EXIST', 'warehouse_id' => 1, 'user_id' => 80000], $header)
            ->assertStatus(422);
    }

    public function testWhenFedexLargeShippingChannelsController()
    {
        $header = ['Authorization' => 'Bearer ' . config('user_panel_api.api_token')];
        $res = $this->postJson(route('shipping-channels.query'), ['shipping_channel_key' => 'FedEx_GRD_LARGE', 'warehouse_id' => 1, 'user_id' => 80000], $header);
        $res->assertJsonFragment([
            'name' => 'FedEx_GRD_LARGE',
            'vol_weight_parameter' => 8000,
            'return_order_vol_weight_parameter' => 7500, //退件体积重参数
        ]);
        $content = $res->json();
        //验证退件价格表
        $lines = preg_split("/\r\n|\n|\r/", trim($content['return_order_price_table']));
        $returnOrderPriceTables = array_map('str_getcsv', $lines);
        $this->assertCount(10, $returnOrderPriceTables[1]);//有z1~z9,有10列
        $this->assertEquals(16.19, $returnOrderPriceTables[1][1]);

        //验证出库单价格表
        $lines = preg_split("/\r\n|\n|\r/", trim($content['price_table']));
        $returnOrderPriceTables = array_map('str_getcsv', $lines);
        $this->assertCount(9, $returnOrderPriceTables[1]);//有z1~z8,有9列
        $this->assertEquals(13.26, $returnOrderPriceTables[1][1]);
    }
}
