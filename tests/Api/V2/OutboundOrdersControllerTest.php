<?php

namespace Tests\Api\V2;

use App\OutboundOrder;
use App\User;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;

class OutboundOrdersControllerTest extends FeatureTestCase
{
    use \phpmock\phpunit\PHPMock;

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
}
