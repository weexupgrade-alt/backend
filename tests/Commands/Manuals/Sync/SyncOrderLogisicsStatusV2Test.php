<?php

namespace Tests\Commands\Manuals\Sync;

use App\Console\Commands\Manuals\Sync\SyncOrdersLogisticsStatusV2;
use App\OutboundOrder;
use App\User;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

class SyncOrderLogisicsStatusV2Test extends FeatureTestCase
{
    use DatabaseTransactions;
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
     * @group orders-logistics-status-v2
     * @return void
     * @throws \ReflectionException
     */
    public function testGetChannelKeys()
    {
        $targetChannel = [
            "DHL_EC_EXP" => "dhl",
            "DHL_EC_EXP_PLUS" => "dhl",
            "DHL_EC_MAX" => "dhl",
            "FedEx_GRD" => "fedex",
            "FedEx_GRD_LARGE" => "fedex-large",
            "UPS_GRD" => "ups",
            "UPS_2_DAY_AIR" => "ups",
            "E-PAQ-SELECT" => "asendia",
            "E-PAQ-STANDARD" => "asendia",
            "E-PAQ-PLUS" => "asendia",
            'DHL_PARCEL_INT_DIRECT_PLT' => 'dhl',
            'DHL_PARCEL_INT_STANDARD_PLY' => 'dhl',
            'DHL_PACKET_INT_PKY' => 'dhl',
        ];
        $syncModel = new SyncOrdersLogisticsStatusV2();
        $channels = $this->invokePrivateMethod($syncModel, 'getChannelKeys');
        $this->assertEquals($targetChannel, $channels);
    }


    /**
     * @group orders-logistics-status-v2
     * @return void
     */
    public function testHandleShippingChannel()
    {
        $factoryOutboundOrder = function ($shippingChannelKey, $createdAt) {
            $outboundOrder = factory(OutboundOrder::class)->create([
                'warehouse_id' => 1,
                'orderId' => $this->faker->unique()->randomNumber(8),
                "tracking_no" => rand(1, 10000),
                "shipping_channel_key" => $shippingChannelKey,
                "created_at" => $createdAt,
            ]);
            $outboundOrder->state = 'finished';
            $outboundOrder->save();
            return $outboundOrder;
        };
        $curlReturn = ['status' => "送达", 'status_time' => Carbon::now()->format("Y-m-d H:i:s")];
        $curl = $this->getFunctionMock('App\Services\Logistics', 'curl_exec');
        $curl->expects($this->any())->willReturn(json_encode($curlReturn));

        //不指定参数 正常更新送达
        $outboundOrder = $factoryOutboundOrder("DHL_EC_EXP", Carbon::now()->format("Y-m-d H:i:s"));
        $this->artisan("manuals:sync:orders-logistics-status-v2");
        $outboundOrder = OutboundOrder::query()->where("id", $outboundOrder->id)->first();
        $this->assertEquals($outboundOrder->delivery_info, $curlReturn['status']);
        $this->assertEquals($outboundOrder->delivered_time, $curlReturn['status_time']);

        //指定shipping_channel ZIPTO_EXP 正常更新送达
        $outboundOrder = $factoryOutboundOrder("ZIPTO_EXP", Carbon::now()->format("Y-m-d H:i:s"));
        $this->artisan("manuals:sync:orders-logistics-status-v2 --shipping_channel=us_exp");
        $outboundOrder = OutboundOrder::query()->where("id", $outboundOrder->id)->first();
        $this->assertEquals($outboundOrder->delivery_info, $curlReturn['status']);
        $this->assertEquals($outboundOrder->delivered_time, $curlReturn['status_time']);

        //指定shipping_channel ZIPTO_EXP_PLUS 正常更新送达
        $outboundOrder = $factoryOutboundOrder("ZIPTO_EXP_PLUS", Carbon::now()->format("Y-m-d H:i:s"));
        $this->artisan("manuals:sync:orders-logistics-status-v2 --shipping_channel=us_exp");
        $outboundOrder = OutboundOrder::query()->where("id", $outboundOrder->id)->first();
        $this->assertEquals($outboundOrder->delivery_info, $curlReturn['status']);
        $this->assertEquals($outboundOrder->delivered_time, $curlReturn['status_time']);

        //指定shipping_channel ZIPTO_EXP_PLUS 4个月以前单也会跳过不更新
        $outboundOrder = $factoryOutboundOrder("ZIPTO_EXP_PLUS", Carbon::now()->subMonths(5));
        $this->artisan("manuals:sync:orders-logistics-status-v2 --shipping_channel=us_exp");
        $outboundOrder = OutboundOrder::query()->where("id", $outboundOrder->id)->first();
        $this->assertEquals($outboundOrder->delivery_info, null);
        $this->assertEquals($outboundOrder->delivered_time, null);

        //DHL_EC_EXP 不会更新
        $outboundOrder = $factoryOutboundOrder("DHL_EC_EXP", Carbon::now()->format("Y-m-d H:i:s"));
        $this->artisan("manuals:sync:orders-logistics-status-v2 --shipping_channel=us_exp");
        $outboundOrder = OutboundOrder::query()->where("id", $outboundOrder->id)->first();
        $this->assertEquals($outboundOrder->delivery_info, null);
        $this->assertEquals($outboundOrder->delivered_time, null);
    }

    /**
     * 当状态不是送达时，应当只更新 delivery_info ; 不更新 delivered_time
     */
    public function testHandleShippingChannelWhenNotFinished()
    {
        $outboundOrder = factory(OutboundOrder::class)->create([
            'warehouse_id' => 1,
            "tracking_no" => rand(1, 10000),
            "shipping_channel_key" => "DHL_EC_MAX",
            "created_at" => now(),
        ]);
        $outboundOrder->state = 'finished';
        $outboundOrder->save();
        $curlReturn = ['status' => "外出投递", 'status_time' => Carbon::now()->format("Y-m-d H:i:s")];
        $curl = $this->getFunctionMock('App\Services\Logistics', 'curl_exec');
        $curl->expects($this->any())->willReturn(json_encode($curlReturn));
        $this->artisan("manuals:sync:orders-logistics-status-v2");
        $outboundOrder = OutboundOrder::query()->where("id", $outboundOrder->id)->first();
        $this->assertEquals($outboundOrder->delivery_info, $curlReturn['status']);
        $this->assertEquals($outboundOrder->delivered_time, null);
    }
}
