<?php

namespace Tests\Api\V2;

use App\Commodity;
use App\OutboundOrder;
use App\User;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

class OutboundOrdersControllerTest extends FeatureTestCase
{
    use \phpmock\phpunit\PHPMock;
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $this->user = User::find(80000);
        $this->user->api_token = str_random(10);
        $this->user->save();
    }

    /**
     * @group osm
     */
    public function testGetTrackStatus()
    {
        $channelKeys = ['DHL_EC_EXP', 'DHL_EC_MAX', 'ZIPTO_EXP', 'ZIPTO_EXP_PLUS'];
        $trackId = "9274890240789715724706";
        factory(OutboundOrder::class)->create([
            "tracking_no" => $trackId
        ]);
        $curlReturn = ['status' => "送达", 'status_time' => Carbon::now()->format("Y-m-d H:i:s")];
        $curl = $this->getFunctionMock('App\Services\Logistics', 'curl_exec');
        $curl->expects($this->any())->willReturn(json_encode($curlReturn));

        foreach ($channelKeys as $val) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->postJson(
                "api/v2/outbound-orders/get-tracking-status",
                [
                    'shipping_channel_key' => $val,
                    'track_id' => $trackId
                ]
            );
            $this->assertEquals(json_encode($response->json()), json_encode(['delivery_description' => $curlReturn['status_time'], 'delivery_status' => $curlReturn['status']]));
        }
    }

    public function testOutboundOrdersStoreWithPackageType()
    {
        $commodity = factory(Commodity::class)->create(['user_id' => $this->user->id]);
        $orderData = [
            'warehouse_id' => 1,
            'erp_name' => User::ERP_SISHUN,
            'erp_order_id' => $this->faker->randomNumber(),
            'ref_no' => $this->faker->word(),
            'shop_name' => $this->faker->word(),
            'shipping_channel_key' => 'FedEx_GRD',
            'is_sigcon' => false,
            'sku_info' => $this->faker->word(),
            'remark' => $this->faker->sentence(),
            'is_package' => false,
            'orderType' => 'outbound_order',
            'consigneeAddress' => [
                'country' => 'US',
                'contact_name' => 'TEST NAME',
                'street1' => '4101 W 42nd Pl, Chicago',
                'city' => 'Chicago',
                'state' => 'IL',
                'postal_code' => '60632',
            ],
            'items' => [
                [
                    'key' => $commodity->id,
                    'count' => $this->faker->numberBetween(1, 100)
                ],
            ],
        ];
        //post wrong package type
        $orderData['package_type'] = 'wrong_package_type';
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(
            route('api.v2.outboundOrders.store'),
            $orderData
        );
        $response->assertStatus(400);

        //post with package type is null
        $orderData['package_type'] = null;
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(
            route('api.v2.outboundOrders.store'),
            $orderData
        );
        $response->assertStatus(200);
        $order = OutboundOrder::latest()->first();
        $this->assertEquals($order->is_package, false);
        $this->assertEquals($order->package_type, null);

        // post right package type
        $orderData['package_type'] = OutboundOrder::PACKAGE_TYPE_BUBBLE;
        $orderData['erp_order_id'] = $this->faker->numberBetween(1, 10000);
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->postJson(
            route('api.v2.outboundOrders.store'),
            $orderData
        );
        $response->assertStatus(200);
        $order = OutboundOrder::latest('id')->first();
        $this->assertEquals($order->is_package, true);
        $this->assertEquals($order->package_type, OutboundOrder::PACKAGE_TYPE_BUBBLE);
    }
}
