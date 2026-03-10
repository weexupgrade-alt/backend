<?php

// namespace Tests\Unit\Jobs;

// use App\Jobs\SyncOrderLogisticsStatusJob;
// use App\OutboundOrder;
// use App\User;
// use Carbon\Carbon;
// use Illuminate\Foundation\Testing\WithFaker;
// use Mockery;
// use Tests\UnitTestCase;

// class SyncOrderLogisticsStatusJobTest extends UnitTestCase
// {
//     use \phpmock\phpunit\PHPMock;
//     use WithFaker;


//     public function setUp(): void
//     {
//         parent::setUp();
//         $this->mockUserPanel([]);

//         $this->user = User::find(80000);
//         $this->user->api_token = str_random(10);
//         $this->user->save();
//     }


//     /**
//      * @runInSeparateProcess
//      * @preserveGlobalState disabled
//      * @group orders-logistics-status-v3
//      * @return void
//      */
//     public function testHandleSuccess()
//     {
//         $factoryOutboundOrder = function ($shippingChannelKey, $createdAt) {
//             $outboundOrder = factory(OutboundOrder::class)->create([
//                 'warehouse_id' => 1,
//                 'orderId' => $this->faker->unique()->randomNumber(8),
//                 "tracking_no" => rand(1, 10000),
//                 "shipping_channel_key" => $shippingChannelKey,
//                 "created_at" => $createdAt,
//             ]);
//             $outboundOrder->state = 'finished';
//             $outboundOrder->save();
//             return $outboundOrder;
//         };

//         $curlReturn = [
//             [
//                 'channel'               => 'UPS',
//                 'city'                  => 'PARAMUS',
//                 'state'                 => 'NJ',
//                 'country'               => 'US',
//                 'country_code'          => 'US',
//                 'postal_code'           => '60632',
//                 'time_zone'             => 'America/New_York',
//                 'event_time'            => '2024-03-16T14:00:01Z',
//                 'event_code'            => 'DELIVERED',
//                 'event_description'     => 'delivered',
//                 'event_cn_description'  => '送达',
//             ],
//             [
//                 'channel'               => 'UPS',
//                 'city'                  => 'PARAMUS',
//                 'state'                 => 'NJ',
//                 'country'               => 'US',
//                 'country_code'          => 'US',
//                 'postal_code'           => '60632',
//                 'time_zone'             => 'America/New_York',
//                 'event_time'            => '2024-03-15T14:00:01Z',
//                 'event_code'            => 'ON THE WAY',
//                 'event_description'     => 'on the way',
//                 'event_cn_description'  => '在途',
//             ],
//             [
//                 'channel'               => 'UPS',
//                 'city'                  => 'PARAMUS',
//                 'state'                 => 'NJ',
//                 'country'               => 'US',
//                 'country_code'          => 'US',
//                 'postal_code'           => '60632',
//                 'time_zone'             => 'America/New_York',
//                 'event_time'            => '2024-03-14T14:00:01Z',
//                 'event_code'            => 'IN TRANSIT',
//                 'event_description'     => 'in transit',
//                 'event_cn_description'  => '转运中',
//             ],
//             [
//                 'channel'               => 'UPS',
//                 'city'                  => 'PARAMUS',
//                 'state'                 => 'NJ',
//                 'country'               => 'US',
//                 'country_code'          => 'US',
//                 'postal_code'           => '60632',
//                 'time_zone'             => 'America/New_York',
//                 'event_time'            => '2024-03-13T14:00:01Z',
//                 'event_code'            => 'OUT FOR DELIVERY',
//                 'event_description'     => 'out for delivery',
//                 'event_cn_description'  => '外出投递',
//             ],
//             [
//                 'channel'               => 'UPS',
//                 'city'                  => 'PARAMUS',
//                 'state'                 => 'NJ',
//                 'country'               => 'US',
//                 'country_code'          => 'US',
//                 'postal_code'           => '60632',
//                 'time_zone'             => 'America/New_York',
//                 'event_time'            => '2024-03-12T14:00:01Z',
//                 'event_code'            => 'PICKED UP',
//                 'event_description'     => 'picked up',
//                 'event_cn_description'  => '已取件',
//             ],
//             [
//                 'channel'               => 'UPS',
//                 'city'                  => 'PARAMUS',
//                 'state'                 => 'NJ',
//                 'country'               => 'US',
//                 'country_code'          => 'US',
//                 'postal_code'           => '60632',
//                 'time_zone'             => 'Asia/Shanghai',
//                 'event_time'            => '2024-03-11T14:00:01Z',
//                 'event_code'            => 'ACCEPTED',
//                 'event_description'     => 'accepted',
//                 'event_cn_description'  => '已接受',
//             ]
//         ];

//         // $curl = $this->getFunctionMock('App\Services\Logistics', 'curl_exec');
//         // $curl->expects($this->any())->willReturn(json_encode($curlReturn));

//         $mock = Mockery::mock('overload:App\Services\Internal\Logistics\LogisticsService');
//         $mock->shouldReceive('getTrackingStatusV2')->andReturn($curlReturn);

//         //测试 处理
//         $outboundOrder = $factoryOutboundOrder("FedEx_GRD_LARGE", Carbon::now()->format("Y-m-d H:i:s"));

//         $job = new SyncOrderLogisticsStatusJob($outboundOrder, 'ups', 'ups');
//         $code = $job->handle();
//         $this->assertEquals(0, $code);
//         $outboundOrder = OutboundOrder::query()->where("id", $outboundOrder->id)->first();
//         $this->assertEquals($outboundOrder->refresh()->delivery_info, $curlReturn[0]['event_cn_description']);
//         $this->assertEquals($outboundOrder->refresh()->delivered_time, $curlReturn[0]['event_time']);


//         // //测试 OSM 处理
//         $outboundOrder = $factoryOutboundOrder("ZIPTO_EXP", Carbon::now()->format("Y-m-d H:i:s"));
//         $job = new SyncOrderLogisticsStatusJob($outboundOrder, 'ups', 'ups');
//         $code = $job->handle();
//         $this->assertEquals(0, $code);

//         $outboundOrder = OutboundOrder::query()->where("id", $outboundOrder->id)->first();
//         $this->assertEquals($outboundOrder->refresh()->delivery_info, $curlReturn[0]['event_cn_description']);
//         $this->assertEquals($outboundOrder->refresh()->delivered_time, $curlReturn[0]['event_time']);
//     }

//     /**
//      *@runInSeparateProcess
//      *@preserveGlobalState disabled
//      * 当状态不是送达时，应当只更新 delivery_info ; 不更新 delivered_time
//      */
//     public function testHandleNotFinished()
//     {
//         $outboundOrder = factory(OutboundOrder::class)->create([
//             'warehouse_id' => 1,
//             "tracking_no" => rand(1, 10000),
//             "shipping_channel_key" => "FedEx_GRD_LARGE",
//             "created_at" => now(),
//         ]);
//         $outboundOrder->state = 'finished';
//         $outboundOrder->save();
//         $curlReturn = [
//             [
//                 'channel'               => 'UPS',
//                 'city'                  => 'PARAMUS',
//                 'state'                 => 'NJ',
//                 'country'               => 'US',
//                 'country_code'          => 'US',
//                 'postal_code'           => '60632',
//                 'time_zone'             => 'Asia/Shanghai',
//                 'event_time'            => '2024-03-11T14:00:01Z',
//                 'event_code'            => 'ACCEPTED',
//                 'event_description'     => 'accepted',
//                 'event_cn_description'  => '已接受',
//             ]
//         ];

//         // $curl = $this->getFunctionMock('App\Services\Logistics', 'curl_exec');
//         // $curl->expects($this->any())->willReturn(json_encode($curlReturn));
//          $mock = Mockery::mock('overload:App\Services\Internal\Logistics\LogisticsService');
//         $mock->shouldReceive('getTrackingStatusV2')->andReturn($curlReturn);

//         $job = new SyncOrderLogisticsStatusJob($outboundOrder, 'ups', 'ups');
//         $code = $job->handle();
//         $this->assertEquals(0, $code);
//         $outboundOrder = OutboundOrder::query()->where("id", $outboundOrder->id)->first();
//         $this->assertEquals($outboundOrder->refresh()->delivery_info, $curlReturn[0]['event_cn_description']);
//         $this->assertEquals($outboundOrder->refresh()->delivered_time, null);
//     }

//     /**
//      *@runInSeparateProcess
//      *@preserveGlobalState disabled
//      * 测试物流信息为空
//      */
//     public function testHandleEmpty()
//     {
//         $outboundOrder = factory(OutboundOrder::class)->create([
//             'warehouse_id' => 1,
//             "tracking_no" => rand(1, 10000),
//             "shipping_channel_key" => "FedEx_GRD_LARGE",
//             "created_at" => now(),
//         ]);
//         $outboundOrder->state = 'finished';
//         $outboundOrder->save();
//         $curlReturn = [
//         ];

//         $mock = Mockery::mock('overload:App\Services\Internal\Logistics\LogisticsService');
//         $mock->shouldReceive('getTrackingStatusV2')->andReturn($curlReturn);

//         $job = new SyncOrderLogisticsStatusJob($outboundOrder, 'ups', 'ups');
//         $code = $job->handle();
//         $this->assertEquals(0, $code);
//         $outboundOrder = OutboundOrder::query()->where("id", $outboundOrder->id)->first();
//         $this->assertEquals($outboundOrder->refresh()->delivery_info, null);
//         $this->assertEquals($outboundOrder->refresh()->delivered_time, null);
//     }

//      /**
//      *@runInSeparateProcess
//      *@preserveGlobalState disabled
//      * 测试物流信息为空
//      */
//     public function testHandleExpired()
//     {
//         $outboundOrder = factory(OutboundOrder::class)->create([
//             'warehouse_id' => 1,
//             "tracking_no" => rand(1, 10000),
//             "shipping_channel_key" => "FedEx_GRD_LARGE",
//             "created_at" => now()->subDays(61),
//         ]);
//         $outboundOrder->state = 'finished';
//         $outboundOrder->save();
//         $curlReturn = [
//         ];

//         $mock = Mockery::mock('overload:App\Services\Internal\Logistics\LogisticsService');
//         $mock->shouldReceive('getTrackingStatusV2')->andReturn($curlReturn);

//         $job = new SyncOrderLogisticsStatusJob($outboundOrder, 'ups', 'ups');
//         $code = $job->handle();
//         $this->assertEquals(0, $code);
//         $outboundOrder = OutboundOrder::query()->where("id", $outboundOrder->id)->first();
//         $this->assertEquals($outboundOrder->refresh()->delivery_info, null);
//         $this->assertEquals($outboundOrder->refresh()->delivered_time, null);
//         $this->assertEquals($outboundOrder->refresh()->delivery_expired, true);
//     }
// }
