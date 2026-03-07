<?php

namespace Tests\Feature\Http\Controllers\Home;

use App\Commodity;
use App\Models\WarehouseShippingChannel;
use App\User;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Home/ShippingChannelsController.php
 */
class ShippingChannelsControllerTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $userInfo = User::where(['id' => 80000])->first();
        $this->signIn($userInfo);
    }
    /**
     * @return void
     */
    public function testAll()
    {
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/shipping-channels
             * method = GET
             * body = [[]]
             */
            $response = $this->json('GET', 'home/shipping-channels', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testIndex()
    {
        $bodyList = array(
            0 =>
                array(
                    'items' =>
                        array(
                            0 =>
                                array(
                                    'id' => factory(Commodity::class)->create(['user_id' => 80000])->id,
                                    'count' => 1,
                                ),
                        ),
                    'country' => 'US',
                    'isReturnForm' => false,
                    'orderType' => 'outbound_order',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/shipping-channels
             * method = POST
             */
            $response = $this->json('POST', 'home/shipping-channels', $body);
            $response->assertStatus(200);
        }
    }


    public function testWhenFedexLargeIndex()
    {
        //WarehouseShippingChannel 表还原 清空
        WarehouseShippingChannel::query()->delete();

        factory(WarehouseShippingChannel::class)->create(['warehouse_id' => 1, 'channel_key' => 'FedEx_GRD_LARGE']);
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'weight' => 300,
            'length' => 5,
            'width' => 5,
            'height' => 1,
        ]);
        factory(WarehouseShippingChannel::class)->create(['warehouse_id' => 1, 'channel_key' => 'FedEx_GRD_LARGE']);
        $response = $this->json('POST', 'home/shipping-channels', [
            'items' => [
                [
                    'id' => $commodity->id,
                    'count' => 1,
                ],
            ],
            'country' => 'US',
            'isReturnForm' => true,
            'orderType' => '',
        ]);

        //退件有返回渠道数据
        $response->assertStatus(200);
        $responseData = $response->json('data');
        $chinaShippingChannel = array_shift($responseData);
        $this->assertEquals('FedEx_GRD_LARGE', $chinaShippingChannel['key']);

        $response = $this->json('POST', 'home/shipping-channels', [
            'items' => [
                [
                    'id' => $commodity->id,
                    'count' => 1,
                ],
            ],
            'country' => 'US',
            'isReturnForm' => false,
            'orderType' => 'outbound_order',
        ]);
        //出库单有返回渠道数据
        $response->assertStatus(200);
        $responseData = $response->json('data');
        $this->assertCount(1, $responseData);
        $chinaShippingChannel = array_shift($responseData);
        $this->assertEquals('FedEx_GRD_LARGE', $chinaShippingChannel['key']);

        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'weight' => 4500,
            'length' => 200,
            'width' => 51,
            'height' => 51,
        ]);
        //退件，体积重参数=7500，符合要求
        $response = $this->json('POST', 'home/shipping-channels', [
            'items' => [
                [
                    'id' => $commodity->id,
                    'count' => 1,
                ],
            ],
            'country' => 'US',
            'isReturnForm' => true,
            'orderType' => '',
        ]);
        $response->assertStatus(200);
        $responseData = $response->json('data');
        $chinaShippingChannel = array_shift($responseData);
        $errors = $chinaShippingChannel['errors'];
        $this->assertEquals('重量限制', $errors[0]['attribute']);


        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'weight' => 4500,
            'length' => 211,
            'width' => 49,
            'height' => 49,
        ]);
        //退件，体积重参数=7500，不符合要求
        $response = $this->json('POST', 'home/shipping-channels', [
            'items' => [
                [
                    'id' => $commodity->id,
                    'count' => 1,
                ],
            ],
            'country' => 'US',
            'isReturnForm' => true,
            'orderType' => '',
        ]);
        $response->assertStatus(200);
        $responseData = $response->json('data');
        $chinaShippingChannel = array_shift($responseData);
        $errors = $chinaShippingChannel['errors'];
        $this->assertEquals('重量限制', $errors[0]['attribute']);

        //出库单，体积重参数=8000不同，符合要求
        $response = $this->json('POST', 'home/shipping-channels', [
            'items' => [
                [
                    'id' => $commodity->id,
                    'count' => 1,
                ],
            ],
            'country' => 'US',
            'isReturnForm' => false,
            'orderType' => 'outbound_order',
        ]);
        $response->assertStatus(200);
        $responseData = $response->json('data');
        $chinaShippingChannel = array_shift($responseData);
        $errors = $chinaShippingChannel['errors'];
        $this->assertCount(0, $errors);
    }
}
