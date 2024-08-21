<?php

namespace Tests\Unit\Models;

use App\Models\OrderLogistics;
use App\OutboundOrder;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

class OrderLogisticsTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    /**
     * 根据订单 id 获取订单的完整物流轨迹信息
     * @test
     * @group Unit/Models
     */
    public function testGetFullOrderLogisticsByOrderIdSuccess()
    {
        $events = [
            [
                'channel'               => 'UPS',
                'city'                  => 'PARAMUS',
                'state'                 => 'NJ',
                'country'               => 'US',
                'country_code'          => 'US',
                'postal_code'           => '60632',
                'time_zone'             => 'America/New_York',
                'event_time'            => '2024-03-16 14:00:01',
                'event_code'            => 'DELIVERED',
                'event_description'     => 'delivered',
                'event_cn_description'  => '送达',
            ],
            [
                'channel'               => 'UPS',
                'city'                  => 'PARAMUS',
                'state'                 => 'NJ',
                'country'               => 'US',
                'country_code'          => 'US',
                'postal_code'           => '60632',
                'time_zone'             => 'America/New_York',
                'event_time'            => '2024-03-15 14:00:01',
                'event_code'            => 'ON THE WAY',
                'event_description'     => 'on the way',
                'event_cn_description'  => '在途',
            ],
            [
                'channel'               => 'UPS',
                'city'                  => 'PARAMUS',
                'state'                 => 'NJ',
                'country'               => 'US',
                'country_code'          => 'US',
                'postal_code'           => '60632',
                'time_zone'             => 'America/New_York',
                'event_time'            => '2024-03-14 14:00:01',
                'event_code'            => 'IN TRANSIT',
                'event_description'     => 'in transit',
                'event_cn_description'  => '转运中',
            ],
            [
                'channel'               => 'UPS',
                'city'                  => 'PARAMUS',
                'state'                 => 'NJ',
                'country'               => 'US',
                'country_code'          => 'US',
                'postal_code'           => '60632',
                'time_zone'             => 'America/New_York',
                'event_time'            => '2024-03-13 14:00:01',
                'event_code'            => 'OUT FOR DELIVERY',
                'event_description'     => 'out for delivery',
                'event_cn_description'  => '外出投递',
            ],
            [
                'channel'               => 'UPS',
                'city'                  => 'PARAMUS',
                'state'                 => 'NJ',
                'country'               => 'US',
                'country_code'          => 'US',
                'postal_code'           => '60632',
                'time_zone'             => 'America/New_York',
                'event_time'            => '2024-03-12 14:00:01',
                'event_code'            => 'PICKED UP',
                'event_description'     => 'picked up',
                'event_cn_description'  => '已取件',
            ],
            [
                'channel'               => 'UPS',
                'city'                  => 'PARAMUS',
                'state'                 => 'NJ',
                'country'               => 'US',
                'country_code'          => 'US',
                'postal_code'           => '60632',
                'time_zone'             => 'Asia/Shanghai',
                'event_time'            => '2024-03-11 14:00:01',
                'event_code'            => 'ACCEPTED',
                'event_description'     => 'accepted',
                'event_cn_description'  => '已接受',
            ]
        ];


        $outboundOrder = factory(OutboundOrder::class)->create();

        krsort($events);
        // 插入 events
        foreach ($events as $event) {
            OrderLogistics::firstOrCreate([
                'orderable_id'          => $outboundOrder->id,
                'orderable_type'        => OutboundOrder::class,
                'channel'               => 'fedex',
                'channel_key'           => $outboundOrder->shipping_channel_key,
                'city'                  => $event['city'],
                'state'                 => $event['state'],
                'country'               => $event['country'],
                'country_code'          => $event['country_code'],
                'postal_code'           => $event['postal_code'],
                'time_zone'             => $event['time_zone'],
                'event_time'            => $event['event_time'],
                'event_code'            => $event['event_code'],
                'event_description'     => $event['event_description'],
                'event_cn_description'  => $event['event_cn_description'],
            ]);
        }

        // 测试是否会重复插入
        foreach ($events as $event) {
            OrderLogistics::firstOrCreate([
                'orderable_id'          => $outboundOrder->id,
                'orderable_type'        => OutboundOrder::class,
                'channel'               => 'fedex',
                'channel_key'           => $outboundOrder->shipping_channel_key,
                'city'                  => $event['city'],
                'state'                 => $event['state'],
                'country'               => $event['country'],
                'country_code'          => $event['country_code'],
                'postal_code'           => $event['postal_code'],
                'time_zone'             => $event['time_zone'],
                'event_time'            => $event['event_time'],
                'event_code'            => $event['event_code'],
                'event_description'     => $event['event_description'],
                'event_cn_description'  => $event['event_cn_description'],
            ]);
        }

        $resultEvents = OrderLogistics::getFullOrderLogisticsByOrderId($outboundOrder->id);

        // 断言第一个 event 是不是送达
        $this->assertEquals(OrderLogistics::CODE_DELIVERED['cn'], $resultEvents[0]->event_cn_description);

        // 断言最后一个 event 是不是已接受
        $this->assertEquals(OrderLogistics::CODE_ACCEPTED['cn'], $resultEvents[5]->event_cn_description);
    }

    /**
     * 根据订单 id 获取订单的完整物流轨迹信息
     * @test
     * @group Unit/Models
     */
    public function testgetLatestStatusByOrderIdsSuccess()
    {
        $events = [
            [
                'channel'               => 'UPS',
                'city'                  => 'PARAMUS',
                'state'                 => 'NJ',
                'country'               => 'US',
                'country_code'          => 'US',
                'postal_code'           => '60632',
                'time_zone'             => 'America/New_York',
                'event_time'            => '2024-03-16 14:00:01',
                'event_code'            => 'DELIVERED',
                'event_description'     => 'delivered',
                'event_cn_description'  => '送达',
            ],
            [
                'channel'               => 'UPS',
                'city'                  => 'PARAMUS',
                'state'                 => 'NJ',
                'country'               => 'US',
                'country_code'          => 'US',
                'postal_code'           => '60632',
                'time_zone'             => 'America/New_York',
                'event_time'            => '2024-03-15 14:00:01',
                'event_code'            => 'ON THE WAY',
                'event_description'     => 'on the way',
                'event_cn_description'  => '在途',
            ],
            [
                'channel'               => 'UPS',
                'city'                  => 'PARAMUS',
                'state'                 => 'NJ',
                'country'               => 'US',
                'country_code'          => 'US',
                'postal_code'           => '60632',
                'time_zone'             => 'America/New_York',
                'event_time'            => '2024-03-14 14:00:01',
                'event_code'            => 'IN TRANSIT',
                'event_description'     => 'in transit',
                'event_cn_description'  => '转运中',
            ],
            [
                'channel'               => 'UPS',
                'city'                  => 'PARAMUS',
                'state'                 => 'NJ',
                'country'               => 'US',
                'country_code'          => 'US',
                'postal_code'           => '60632',
                'time_zone'             => 'America/New_York',
                'event_time'            => '2024-03-13 14:00:01',
                'event_code'            => 'OUT FOR DELIVERY',
                'event_description'     => 'out for delivery',
                'event_cn_description'  => '外出投递',
            ],
            [
                'channel'               => 'UPS',
                'city'                  => 'PARAMUS',
                'state'                 => 'NJ',
                'country'               => 'US',
                'country_code'          => 'US',
                'postal_code'           => '60632',
                'time_zone'             => 'America/New_York',
                'event_time'            => '2024-03-12 14:00:01',
                'event_code'            => 'PICKED UP',
                'event_description'     => 'picked up',
                'event_cn_description'  => '已取件',
            ],
            [
                'channel'               => 'UPS',
                'city'                  => 'PARAMUS',
                'state'                 => 'NJ',
                'country'               => 'US',
                'country_code'          => 'US',
                'postal_code'           => '60632',
                'time_zone'             => 'Asia/Shanghai',
                'event_time'            => '2024-03-11 14:00:01',
                'event_code'            => 'ACCEPTED',
                'event_description'     => 'accepted',
                'event_cn_description'  => '已接受',
            ]
        ];

        krsort($events);
        $orderIds = [];
        for ($i = 0; $i < 10; $i++) {
            $outboundOrder = factory(OutboundOrder::class)->create();
            // 插入 events
            foreach ($events as $event) {
                OrderLogistics::firstOrCreate([
                    'orderable_id'          => $outboundOrder->id,
                    'orderable_type'        => OutboundOrder::class,
                    'channel'               => 'fedex',
                    'channel_key'           => $outboundOrder->shipping_channel_key,
                    'city'                  => $event['city'],
                    'state'                 => $event['state'],
                    'country'               => $event['country'],
                    'country_code'          => $event['country_code'],
                    'postal_code'           => $event['postal_code'],
                    'time_zone'             => $event['time_zone'],
                    'event_time'            => $event['event_time'],
                    'event_code'            => $event['event_code'],
                    'event_description'     => $event['event_description'],
                    'event_cn_description'  => $event['event_cn_description'],
                ]);
            }
            $orderIds[] = $outboundOrder->id;
        }
        $resultEventsGroupByOrderId = OrderLogistics::getLatestStatusByOrderIds($orderIds);

        // 断言每个订单物流轨迹数量是否为 6
        foreach ($resultEventsGroupByOrderId as $orderIdEvents) {
            $this->assertEquals(6, count($orderIdEvents));
            // 断言第一个 event 是不是送达
            $this->assertEquals(OrderLogistics::CODE_DELIVERED['cn'], $orderIdEvents[0]->event_cn_description);

            // 断言最后一个 event 是不是已接受
            $this->assertEquals(OrderLogistics::CODE_ACCEPTED['cn'], $orderIdEvents[5]->event_cn_description);
        }
    }
}
