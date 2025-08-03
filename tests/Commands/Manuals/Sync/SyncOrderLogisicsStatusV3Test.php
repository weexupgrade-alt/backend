<?php

namespace Tests\Commands\Manuals\Sync;

use App\Console\Commands\Manuals\Sync\SyncOrdersLogisticsStatusV3;
use App\OrderAddress;
use App\OutboundOrder;
use App\User;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use App\Jobs\SyncOrderLogisticsStatusJob;
use Tests\FeatureTestCase;

class SyncOrderLogisicsStatusV3Test extends FeatureTestCase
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
     * @group orders-logistics-status-v3
     * @return void
     * @throws \ReflectionException
     */
    public function testGetChannelKeys()
    {
        $targetChannel = [
            "DHL_EC_EXP" => "dhl",
            "DHL_EC_EXP_PLUS" => "dhl",
            "DHL_EC_MAX" => "dhl",
            // "FedEx_GRD" => "fedex", // 渠道已禁用
            "FedEx_GRD_LARGE" => "fedex-large",
            "UPS_GRD" => "ups",
            // "UPS_2_DAY_AIR" => "ups", // 渠道已禁用
            "E-PAQ-SELECT" => "asendia",
            "E-PAQ-STANDARD" => "asendia",
            "E-PAQ-PLUS" => "asendia",
            'DHL_PARCEL_INT_DIRECT_PLT' => 'dhl',
            'DHL_PARCEL_INT_STANDARD_PLY' => 'dhl',
            'DHL_PACKET_INT_PKY' => 'dhl',
            'ZIPTO_EXP' => 'osm',
            'ZIPTO_EXP_PLUS' => 'osm',
            'UNIUNI' => 'UniUni',
        ];
        $syncModel = new SyncOrdersLogisticsStatusV3();
        $channels = $this->invokePrivateMethod($syncModel, 'getChannelKeys');
        $this->assertEquals($targetChannel, $channels);
    }

    /**
     * @group orders-logistics-status-v3
     * @return void
     */
    public function testJobDispatchedSuccess()
    {
        Queue::fake();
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

        //模拟订单
        $outboundOrder = $factoryOutboundOrder("DHL_EC_EXP", Carbon::now()->format("Y-m-d H:i:s"));
        $this->artisan("manuals:sync:orders-logistics-status-v3");

        Queue::assertPushed(SyncOrderLogisticsStatusJob::class, function ($job) use ($outboundOrder) {
            $order = $this->getPrivateValue($job, 'order');
            return $order->id == $outboundOrder->id;
        });
    }
}
