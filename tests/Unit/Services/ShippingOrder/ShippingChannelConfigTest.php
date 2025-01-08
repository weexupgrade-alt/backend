<?php

namespace Tests\Unit\Services\ShippingOrder;

use App\BulkOutboundOrder;
use App\Commodity;
use App\Models\WarehouseShippingChannel;
use App\OrderAddress;
use App\OutboundOrder;
use App\OutboundOrderDelivery;
use App\ReturnOrder;
use App\ShippingChannel;
use App\User;
use App\Warehouse;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Config;
use Tests\Traits\SignIn;

class ShippingChannelConfigTest extends \Tests\TestCase
{
    // 回滚测试数据
    use DatabaseTransactions;

    // 方便生成fake数据
    use WithFaker;

    // 方便登录
    use SignIn;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs()->andReturn([
                'balance' => 1000,
                'credit' => 1000,
                'wallets' => [],
            ]);
            $mock->shouldReceive('charge')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getOneDiscount')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => '测试渠道费用',
                ],
                [
                    'key' => 'CHARGE_NAME_SIGCON',
                    'chinese_name' => '测试SIGCON费用',
                ],
                [
                    'key' => 'CHARGE_NAME_HANDLE',
                    'chinese_name' => '测试处理费用',
                ],
                [
                    'key' => 'CHARGE_NAME_PACKING',
                    'chinese_name' => '测试包材费用',
                ],
                [
                    'key' => 'CHARGE_NAME_RESIDENCE',
                    'chinese_name' => '测试旺季住宅地址附加费费用',
                ],
                [
                    'key' => 'CHARGE_NAME_SERVICE',
                    'chinese_name' => '测试服务费用',
                ],
                [
                    'key' => 'CHARGE_NAME_FUEL',
                    'chinese_name' => '测试燃油费用',
                ],
                [
                    'key' => 'CHARGE_NAME_ADDRESS_REMOTE',
                    'chinese_name' => '测试便宜地区附加费用',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_LONG',
                    'chinese_name' => '超长附加费',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_WEIGHT',
                    'chinese_name' => '超重附加费',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_LARGE',
                    'chinese_name' => '超大件附加费',
                ],
                [
                    'key' => 'CHARGE_NAME_BUSY_SEASON',
                    'chinese_name' => '旺季附加费',
                ],
                [
                    'key' => 'CHARGE_NAME_CALSUR',
                    'chinese_name' => '加州地区附加费',
                ]
            ]);
        });
    }

    /**
     * 测试住宅地址旺季附加费收取情况是否正确
     * @test
     * @group test-busy-season-test
     * @group test-residential-extra-price
     */
    public function testResidentialExtraPrice(): void
    {
        // 设置下系统时间，如果时间处在之前的住宅地址旺季附加费收取时间段的话，查看金额是否准确
        $channels = [
            'UPS_GRD' => [
                'file_name' => 'channel_us_ups',
                'residential_extra_time' => '2023-01-01 00:00:00',
                'residential_extra_price' => 2.2,
            ],
            'FedEx_GRD' => [
                'file_name' => 'channel_us_fedex',
                'residential_extra_time' => '2023-01-01 00:00:00',
                'residential_extra_price' => 2.2,
            ],
            'FedEx_GRD_LARGE' => [
                'file_name' => 'channel_us_fedex',
                'residential_extra_time' => '2023-01-01 00:00:00',
                'residential_extra_price' => 0.6,
            ],
            'UPS_CAD_GRD' => [
                'file_name' => 'channel_ca_ups',
                'residential_extra_time' => '2023-01-01 00:00:00',
                'residential_extra_price' => 0,
            ],
        ];

        foreach ($channels as $channelName => $channel) {
            $outbound = factory(OutboundOrder::class)->create([
                'shipping_channel_key' => $channelName,
            ]);
            factory(OrderAddress::class)->create([
                'is_residence' => 1,
                'orderable_id' => $outbound->id,
                'orderable_type' => OutboundOrder::class,
            ]);
            // 获取chargeManager
            $chargeManager = $outbound->getChargeManager();
            // 设置当前系统时间
            Carbon::setTestNow($channel['residential_extra_time']);
            // 获取旺季住宅地址附加费
            $residentialExtraPrice = $chargeManager->getResidentialExtraPrice();
            $this->assertEquals($channel['residential_extra_price'], $residentialExtraPrice->base());
            // 清除当前系统时间
            Carbon::setTestNow();
        }

        // 测试一个没有渠道的出库单，捕获一下报错信息
        $outbound = factory(OutboundOrder::class)->create();
        $outbound->shipping_channel_key = null;
        $outbound->save();
        factory(OrderAddress::class)->create([
            'is_residence' => 1,
            'orderable_id' => $outbound->id,
            'orderable_type' => OutboundOrder::class,
        ]);
        // 获取chargeManager
        $chargeManager = $outbound->getChargeManager();
        // 设置当前系统时间
        Carbon::setTestNow('2023-01-01 00:00:00');
        try {
            $residentialExtraPrice = $chargeManager->getResidentialExtraPrice();
        } catch (\Exception $e) {
            $this->assertEquals('住宅地址附加费：找不到物流渠道', $e->getMessage());
        }
        try {
            $residentialExtraTime = $chargeManager->isResidentialExtraTime();
        } catch (\Exception $e) {
            $this->assertEquals('住宅地址附加费：找不到物流渠道', $e->getMessage());
        }
        Carbon::setTestNow();

        // 测试一个 UPS，FEDEX 渠道之外的渠道，看下能否获取 住宅地址附加费
        $outbound = factory(OutboundOrder::class)->create([
            'shipping_channel_key' => 'ZIPTO_EXP_PLUS',
        ]);
        factory(OrderAddress::class)->create([
            'is_residence' => 1,
            'orderable_id' => $outbound->id,
            'orderable_type' => OutboundOrder::class,
        ]);
        // 获取chargeManager
        $chargeManager = $outbound->getChargeManager();
        // 设置当前系统时间
        Carbon::setTestNow('2023-01-01 00:00:00');
        try {
            $residentialExtraPrice = $chargeManager->getResidentialExtraPrice();
        } catch (\Exception $e) {
            $this->assertEquals('住宅地址附加费：该渠道不支持 - ZIPTO_EXP_PLUS', $e->getMessage());
        }
        Carbon::setTestNow();

        // 如果没有住宅地址，不收费
        $outbound = factory(OutboundOrder::class)->create([
            'shipping_channel_key' => 'ZIPTO_EXP_PLUS',
        ]);
        factory(OrderAddress::class)->create([
            'is_residence' => 0,
            'orderable_id' => $outbound->id,
            'orderable_type' => OutboundOrder::class,
        ]);
        // 获取chargeManager
        $chargeManager = $outbound->getChargeManager();
        // 设置当前系统时间
        Carbon::setTestNow('2023-01-01 00:00:00');
        $residentialExtraPrice = $chargeManager->getResidentialExtraPrice();
        $this->assertNull($residentialExtraPrice);
        Carbon::setTestNow();
    }

    /**
     * 测试所有渠道的旺季附加费收取是否正确
     * 从几个方面来测试，
     * 首先是收费时间，查看当前的收费时间是否准确，
     * 其次看下当前的金额是否准确
     * 其次看下住宅地址旺季附加费收取时间是否准确
     * 以上测试都是从配置层面来测试
     * @test
     * @group test-busy-season-config
     * @group test-busy-season-test
     */
    public function testBusySeasonConfig(): void
    {
        // 构建测试数据
        $channels = [
            'channel_us_ups' => [
                'UPS_GRD' => [
                    'time_slot' => [
                        'start_at' => '2024-01-01 00:00:00',
                        'end_at' => '2025-01-19 23:59:59',
                    ],
                    'busy_season_price' => [
                        // 时间必须完全衔接，注意 >= 和 <
                        'stages' => [
                            [
                                // 2024-09-30 ~ 2024-11-24
                                '>=' => '2024-09-30 00:00:00',
                                '<' => '2024-11-25 00:00:00',
                                'large' => 100,  //超大旺季附加费
                                'long_weight' => 9.15, //超长超重旺季附加费
                            ],
                            [
                                // 2024-11-25 ~ 2024-12-29
                                '>=' => '2024-11-25 00:00:00',
                                '<' => '2024-12-30 00:00:00',
                                'large' => 117,  //超大旺季附加费
                                'long_weight' => 11.74, //超长超重旺季附加费
                            ],
                            [
                                // 2024-12-29 ~ 2025-01-19
                                '>=' => '2024-12-30 00:00:00',
                                '<' => '2025-01-20 00:00:00',
                                'large' => 100,  //超大旺季附加费
                                'long_weight' => 9.15, //超长超重旺季附加费
                            ],
                        ],
                        // 旺季用这个
                        // 'large' => 117,
                        // 'long_weight' => 11.74
                        // 非旺季用这个
                        'large' => 100,
                        'long_weight' => 9.15
                    ],
                    'residential_extra_time' => [
                        'start_at' => '2022-10-31 00:00:00',
                        'end_at' => '2023-01-15 23:59:59',
                    ],
                    'residential_extra_price' => 2.2,
                ],
                'UPS_2_DAY_AIR' => [
                    'time_slot' => [
                        'start_at' => '2024-01-01 00:00:00',
                        'end_at' => '2024-01-13 23:59:59',
                    ],
                    'busy_season_price' => [
                        'large' => 0,
                        'long_weight' => 0
                    ],
                    'residential_extra_time' => [
                        'start_at' => '2022-10-31 00:00:00',
                        'end_at' => '2023-01-15 23:59:59',
                    ],
                    'residential_extra_price' => 2.2,
                ],
                'UPS_Mail_Innovations_Return' => [
                    'time_slot' => [
                        'start_at' => '2024-01-01 00:00:00',
                        'end_at' => '2024-01-13 23:59:59',
                    ],
                    'busy_season_price' => [
                        'large' => 0,
                        'long_weight' => 0
                    ],
                    'residential_extra_time' => [
                        'start_at' => '2022-10-31 00:00:00',
                        'end_at' => '2023-01-15 23:59:59',
                    ],
                    'residential_extra_price' => 2.2,
                ],
            ],
            'channel_us_usps' => [
                'USPS_FC_PACKAGE' => [
                    'time_slot' => [
                        'start_at' => date('Y') . '-01-01 00:00:00',
                        'end_at' => date('Y') . '-12-31 23:59:59',
                    ],
                    'busy_season_price' => [
                        'large' => 0,
                        'long_weight' => 0
                    ],
                    'residential_extra_time' => [
                        'start_at' => '2022-10-31 00:00:00',
                        'end_at' => '2023-01-15 23:59:59',
                    ],
                    'residential_extra_price' => 0,
                ],
                'USPS_PM' => [
                    'time_slot' => [
                        'start_at' => date('Y') . '-01-01 00:00:00',
                        'end_at' => date('Y') . '-12-31 23:59:59',
                    ],
                    'busy_season_price' => [
                        'large' => 0,
                        'long_weight' => 0
                    ],
                    'residential_extra_time' => [
                        'start_at' => '2022-10-31 00:00:00',
                        'end_at' => '2023-01-15 23:59:59',
                    ],
                    'residential_extra_price' => 0,
                ],
                'USPS_PM_FR_LB' => [
                    'time_slot' => [
                        'start_at' => date('Y') . '-01-01 00:00:00',
                        'end_at' => date('Y') . '-12-31 23:59:59',
                    ],
                    'busy_season_price' => [
                        'large' => 0,
                        'long_weight' => 0
                    ],
                    'residential_extra_time' => [
                        'start_at' => '2022-10-31 00:00:00',
                        'end_at' => '2023-01-15 23:59:59',
                    ],
                    'residential_extra_price' => 0,
                ],
            ],
            'channel_us_asendia' => [
                'E-PAQ-SELECT' => [
                    'time_slot' => [
                        'start_at' => date('Y') . '-01-01 00:00:00',
                        'end_at' => date('Y') . '-12-31 23:59:59',
                    ],
                    'busy_season_price' => [
                        'large' => 0,
                        'long_weight' => 0
                    ],
                    'residential_extra_time' => [
                        'start_at' => '2022-10-31 00:00:00',
                        'end_at' => '2023-01-15 23:59:59',
                    ],
                    'residential_extra_price' => 0,
                ],
                'E-PAQ-STANDARD' => [
                    'time_slot' => [
                        'start_at' => date('Y') . '-01-01 00:00:00',
                        'end_at' => date('Y') . '-12-31 23:59:59',
                    ],
                    'busy_season_price' => [
                        'large' => 0,
                        'long_weight' => 0
                    ],
                    'residential_extra_time' => [
                        'start_at' => '2022-10-31 00:00:00',
                        'end_at' => '2023-01-15 23:59:59',
                    ],
                    'residential_extra_price' => 0,
                ],
                'E-PAQ-PLUS' => [
                    'time_slot' => [
                        'start_at' => date('Y') . '-01-01 00:00:00',
                        'end_at' => date('Y') . '-12-31 23:59:59',
                    ],
                    'busy_season_price' => [
                        'large' => 0,
                        'long_weight' => 0
                    ],
                    'residential_extra_time' => [
                        'start_at' => '2022-10-31 00:00:00',
                        'end_at' => '2023-01-15 23:59:59',
                    ],
                    'residential_extra_price' => 0,
                ],
            ],
            'channel_us_dhl' => [
                'DHL_EC_EXP' => [
                    'time_slot' => [
                        'start_at' => date('Y') . '-01-01 00:00:00',
                        'end_at' => date('Y') . '-12-31 23:59:59',
                    ],
                    'busy_season_price' => [
                        'large' => 0,
                        'long_weight' => 0
                    ],
                    'residential_extra_time' => [
                        'start_at' => '2022-10-31 00:00:00',
                        'end_at' => '2023-01-15 23:59:59',
                    ],
                    'residential_extra_price' => 0,
                ],
                'DHL_EC_EXP_PLUS' => [
                    'time_slot' => [
                        'start_at' => date('Y') . '-01-01 00:00:00',
                        'end_at' => date('Y') . '-12-31 23:59:59',
                    ],
                    'busy_season_price' => [
                        'large' => 0,
                        'long_weight' => 0
                    ],
                    'residential_extra_time' => [
                        'start_at' => '2022-10-31 00:00:00',
                        'end_at' => '2023-01-15 23:59:59',
                    ],
                    'residential_extra_price' => 0,
                ],
                'DHL_EC_MAX' => [
                    'time_slot' => [
                        'start_at' => date('Y') . '-01-01 00:00:00',
                        'end_at' => date('Y') . '-12-31 23:59:59',
                    ],
                    'busy_season_price' => [
                        'large' => 0,
                        'long_weight' => 0
                    ],
                    'residential_extra_time' => [
                        'start_at' => '2022-10-31 00:00:00',
                        'end_at' => '2023-01-15 23:59:59',
                    ],
                    'residential_extra_price' => 0,
                ],
            ],
            'channel_us_fedex' => [
                'FedEx_GRD' => [
                    'time_slot' => [
                        'start_at' => '2024-01-01 00:00:00',
                        'end_at' => '2025-01-19 23:59:59',
                    ],
                    'busy_season_price' => [
                        'stages' => [
                            [
                                // 2024-09-30 ~ 2024-11-24
                                '>=' => '2024-09-30 00:00:00',
                                '<' => '2024-11-25 00:00:00',
                                'large' => 99.71,  //超大旺季附加费
                                'long_weight' => 9.15, //超长超重旺季附加费
                            ],
                            [
                                // 2024-11-25 ~ 2024-12-29
                                '>=' => '2024-11-25 00:00:00',
                                '<' => '2024-12-30 00:00:00',
                                'large' => 118,  //超大旺季附加费
                                'long_weight' => 11.8, //超长超重旺季附加费
                            ],
                            [
                                // 2024-12-29 ~ 2025-01-19
                                '>=' => '2024-12-30 00:00:00',
                                '<' => '2025-01-20 00:00:00',
                                'large' => 99.71,  //超大旺季附加费
                                'long_weight' => 9.15, //超长超重旺季附加费
                            ],
                        ],
                        // 旺季用这个
                        // 'large' => 118,
                        // 'long_weight' => 11.8
                        // 非旺季用这个
                        'large' => 99.71,
                        'long_weight' => 9.15
                    ],
                    'residential_extra_time' => [
                        'start_at' => '2022-10-31 00:00:00',
                        'end_at' => '2023-01-15 23:59:59',
                    ],
                    'residential_extra_price' => 2.2,
                ],
                'FedEx_GRD_LARGE' => [
                    'time_slot' => [
                        'start_at' => '2024-01-01 00:00:00',
                        'end_at' => '2025-01-19 23:59:59',
                    ],
                    'busy_season_price' => [
                        'stages' => [
                            [
                                // 2024-09-30 ~ 2024-11-24
                                '>=' => '2024-09-30 00:00:00',
                                '<' => '2024-11-25 00:00:00',
                                'large' => 50,  //超大旺季附加费
                                'long_weight' => 4.6, //超长超重旺季附加费
                            ],
                            [
                                // 2024-11-25 ~ 2024-12-29
                                '>=' => '2024-11-25 00:00:00',
                                '<' => '2024-12-30 00:00:00',
                                'large' => 59,  //超大旺季附加费
                                'long_weight' => 5.9, //超长超重旺季附加费
                            ],
                            [
                                // 2024-12-29 ~ 2025-01-19
                                '>=' => '2024-12-30 00:00:00',
                                '<' => '2025-01-20 00:00:00',
                                'large' => 50,  //超大旺季附加费
                                'long_weight' => 4.6, //超长超重旺季附加费
                            ],
                        ],
                        // 旺季用这个
                        // 'large' => 59,
                        // 'long_weight' => 5.9
                        // 非旺季用这个
                        'large' => 50,
                        'long_weight' => 4.6
                    ],
                    'residential_extra_time' => [
                        'start_at' => '2022-10-31 00:00:00',
                        'end_at' => '2023-01-15 23:59:59',
                    ],
                    'residential_extra_price' => 0.6,
                ],
            ],
            'channel_us_osm' => [
                'ZIPTO_PS' => [
                    'time_slot' => [
                        'start_at' => date('Y') . '-01-01 00:00:00',
                        'end_at' => date('Y') . '-12-31 23:59:59',
                    ],
                    'busy_season_price' => [
                        'large' => 0,
                        'long_weight' => 0
                    ],
                    'residential_extra_time' => [
                        'start_at' => '2022-10-31 00:00:00',
                        'end_at' => '2023-01-15 23:59:59',
                    ],
                    'residential_extra_price' => 0,
                ],
                'ZIPTO_LTWT' => [
                    'time_slot' => [
                        'start_at' => date('Y') . '-01-01 00:00:00',
                        'end_at' => date('Y') . '-12-31 23:59:59',
                    ],
                    'busy_season_price' => [
                        'large' => 0,
                        'long_weight' => 0
                    ],
                    'residential_extra_time' => [
                        'start_at' => '2022-10-31 00:00:00',
                        'end_at' => '2023-01-15 23:59:59',
                    ],
                    'residential_extra_price' => 0,
                ],
            ],
            'channel_us_exp' => [
                'ZIPTO_EXP' => [
                    'time_slot' => [
                        'start_at' => date('Y') . '-01-01 00:00:00',
                        'end_at' => date('Y') . '-12-31 23:59:59',
                    ],
                    'busy_season_price' => [
                        'large' => 0,
                        'long_weight' => 0
                    ],
                    'residential_extra_time' => [
                        'start_at' => '2022-10-31 00:00:00',
                        'end_at' => '2023-01-15 23:59:59',
                    ],
                    'residential_extra_price' => 0,
                ],
                'ZIPTO_EXP_PLUS' => [
                    'time_slot' => [
                        'start_at' => date('Y') . '-01-01 00:00:00',
                        'end_at' => date('Y') . '-12-31 23:59:59',
                    ],
                    'busy_season_price' => [
                        'large' => 0,
                        'long_weight' => 0
                    ],
                    'residential_extra_time' => [
                        'start_at' => '2022-10-31 00:00:00',
                        'end_at' => '2023-01-15 23:59:59',
                    ],
                    'residential_extra_price' => 0,
                ],
                'ZIPTO_EXP_PLUS_SP' => [
                    'time_slot' => [
                        'start_at' => date('Y') . '-01-01 00:00:00',
                        'end_at' => date('Y') . '-12-31 23:59:59',
                    ],
                    'busy_season_price' => [
                        'large' => 0,
                        'long_weight' => 0
                    ],
                    'residential_extra_time' => [
                        'start_at' => '2022-10-31 00:00:00',
                        'end_at' => '2023-01-15 23:59:59',
                    ],
                    'residential_extra_price' => 0,
                ],
                'ZIPTO_HD_LTL' => [
                    'time_slot' => [
                        'start_at' => date('Y') . '-01-01 00:00:00',
                        'end_at' => date('Y') . '-12-31 23:59:59',
                    ],
                    'busy_season_price' => [
                        'large' => 0,
                        'long_weight' => 0
                    ],
                    'residential_extra_time' => [
                        'start_at' => '2022-10-31 00:00:00',
                        'end_at' => '2023-01-15 23:59:59',
                    ],
                    'residential_extra_price' => 0,
                ],
                'ZIPTO_USPS' => [
                    'time_slot' => [
                        'start_at' => date('Y') . '-01-01 00:00:00',
                        'end_at' => date('Y') . '-12-31 23:59:59',
                    ],
                    'busy_season_price' => [
                        'large' => 0,
                        'long_weight' => 0
                    ],
                    'residential_extra_time' => [
                        'start_at' => '2022-10-31 00:00:00',
                        'end_at' => '2023-01-15 23:59:59',
                    ],
                    'residential_extra_price' => 0,
                ],
            ],
            'channel_ca_post' => [
                'POST_CAD' => [
                    'time_slot' => [
                        'start_at' => date('Y') . '-01-01 00:00:00',
                        'end_at' => date('Y') . '-12-31 23:59:59',
                    ],
                    'busy_season_price' => [
                        'large' => 0,
                        'long_weight' => 0
                    ],
                    'residential_extra_time' => [
                        'start_at' => '2022-10-31 00:00:00',
                        'end_at' => '2023-01-15 23:59:59',
                    ],
                    'residential_extra_price' => 0,
                ],
            ],
            'channel_ca_ups' => [
                'UPS_CAD_GRD' => [
                    'time_slot' => [
                        'start_at' => date('Y') . '-01-01 00:00:00',
                        'end_at' => date('Y') . '-12-31 23:59:59',
                    ],
                    'busy_season_price' => [
                        'large' => 0,
                        'long_weight' => 0
                    ],
                    'residential_extra_time' => [
                        'start_at' => '2022-10-31 00:00:00',
                        'end_at' => '2023-01-15 23:59:59',
                    ],
                    'residential_extra_price' => 0,
                ],
            ]
        ];

        foreach ($channels as $fileName => $chs) {
            foreach ($chs as $channelName => $channel) {
                // 拿取渠道配置
                $channelConfig = config("shipping.{$fileName}.{$channelName}");
                $channelConfig['key'] = $channelName;
                $shippingChannel = ShippingChannel::get($channelConfig['key']);

                // 模拟小包数据
                $outbound = factory(OutboundOrder::class)->create([
                    'shipping_channel_key' => $channelName,
                ]);
                // 模拟退件订单数据
                $returnOrder = factory(ReturnOrder::class)->create([
                    'shipping_channel_key' => $channelName,
                ]);

                // 模拟大宗订单数据
                $bulkOrder = factory(BulkOutboundOrder::class)->create([
                    'user_id' => 80000,
                    'type' => BulkOutboundOrder::TYPE_TRANSFER,
                ]);
                $bulkOrderDelivery = factory(OutboundOrderDelivery::class)->create([
                   'order_id' => $bulkOrder->id,
                    'shipping_channel_key' => $channelName,
                ]);

                $outbound->setShippingChannel($shippingChannel);
                $returnOrder->setShippingChannel($shippingChannel);
                $bulkOrderDelivery->setShippingChannel($shippingChannel);

                // 获取chargeManager
                $chargeManageList = collect();
                $outboundChargeManager = $outbound->getChargeManager();
                $returnOrderChargeManager = $returnOrder->getChargeManager();
                $bulkOrderChargeManger = $bulkOrder->getChargeManager();

                // 整理到一起，一起过一遍
                $chargeManageList->push($outboundChargeManager);
                $chargeManageList->push($returnOrderChargeManager);
                $chargeManageList->push($bulkOrderChargeManger);

                foreach ($chargeManageList->toArray() as $chargeManager) {
                    /**
                     * 去判断是否在旺季时间段内
                     * 判断标准
                     * 1. 旺季配置的起始时间是否符合，
                     * 2. 找一个旺季区间内的时间，看下是否符合
                     * 3. 找一个旺季区间之外的时间，看下是否符合
                     */
                    // 开始时间
                    $startAt = Carbon::parse($channel['time_slot']['start_at']);
                    // 结束时间
                    $endAt = Carbon::parse($channel['time_slot']['end_at']);
                    // 测试极限结束时间， 在结束时间上面新增几毫秒，测试在毫秒级判断是否有问题
                    $endAt->addMilliseconds(100);
                    // 居中时间
                    $centerAt = clone $startAt; // 处理变量污染问题
                    $centerAt->addDays(1);
                    // 区间外时间
                    $sectionAt = clone $endAt; // 处理变量污染问题
                    $sectionAt->addDays(1);

                    // 测试时间
                    Carbon::setTestNow($startAt);
                    $boolStartAt = $chargeManager->isBusySeason();
                    if (!$boolStartAt) {
                        $this->fail("渠道：{$channelName} 旺季时间段测试失败，【开始时间】测试数据和配置数据不符合");
                    } else {
                        $this->assertTrue(true);
                    }

                    Carbon::setTestNow($endAt);
                    $boolEndAt = $chargeManager->isBusySeason();
                    if (!$boolEndAt) {
                        $this->fail("渠道：{$channelName} 旺季时间段测试失败，【结束时间】测试数据和配置数据不符合");
                    } else {
                        $this->assertTrue(true);
                    }

                    Carbon::setTestNow($centerAt);
                    $boolCenterAt = $chargeManager->isBusySeason();
                    if (!$boolCenterAt) {
                        $this->fail("渠道：{$channelName} 旺季时间段测试失败，【居中时间】测试数据和配置数据不符合");
                    } else {
                        $this->assertTrue(true);
                    }

                    Carbon::setTestNow($sectionAt);
                    $boolSectionAt = $chargeManager->isBusySeason();
                    if ($boolSectionAt) {
                        $this->fail("渠道：{$channelName} 旺季时间段测试失败，【区间外时间】测试数据和配置数据不符合");
                    } else {
                        $this->assertTrue(true);
                    }

                    // 清理测试时间
                    Carbon::setTestNow();

                    // 测试旺季附加费的价格是否准确
                    // 拿取配置里面的旺季附加费
                    // 超长超重
                    $busySeasonPriceLongWeight = $chargeManager->getBusySeasonPrice('long_weight');
                    // 超大件
                    $busySeasonPriceLarge = $chargeManager->getBusySeasonPrice('large');

                    if ($busySeasonPriceLongWeight != $channel['busy_season_price']['long_weight']) {
                        $this->fail("渠道：{$channelName} 旺季附加费超长超重测试失败，测试费用：{$channel['busy_season_price']['long_weight']}，配置费用：{$busySeasonPriceLongWeight}");
                    } else {
                        $this->assertTrue(true);
                    }
                    if ($busySeasonPriceLarge != $channel['busy_season_price']['large']) {
                        $this->fail("渠道：{$channelName} 旺季附加费超大件测试失败，测试费用：{$channel['busy_season_price']['large']}，配置费用：{$busySeasonPriceLarge}");
                    } else {
                        $this->assertTrue(true);
                    }
                }

                /**
                 * 去判断是否在旺季住宅地址时间段内
                 * 判断标准
                 * 1. 旺季住宅地址配置的起始时间是否符合，
                 * 2. 找一个旺季区间内的时间，看下是否符合
                 * 3. 找一个旺季区间之外的时间，看下是否符合
                 */
                // 开始时间
                $startAt = Carbon::parse($channel['residential_extra_time']['start_at']);
                // 结束时间
                $endAt = Carbon::parse($channel['residential_extra_time']['end_at']);
                // 居中时间
                $centerAt = clone $startAt; // 处理变量污染问题
                $centerAt->addDays(1);
                // 区间外时间
                $sectionAt = clone $endAt; // 处理变量污染问题
                $sectionAt->addDays(1);

                // 测试时间
                Carbon::setTestNow($startAt);
                $boolStartAt = $outboundChargeManager->isResidentialExtraTime();
                if (!$boolStartAt) {
                    $this->fail("渠道：{$channelName} 旺季时间段测试失败，【开始时间】测试数据和配置数据不符合");
                } else {
                    $this->assertTrue(true);
                }

                Carbon::setTestNow($endAt);
                $boolEndAt = $outboundChargeManager->isResidentialExtraTime();
                if (!$boolEndAt) {
                    $this->fail("渠道：{$channelName} 旺季时间段测试失败，【结束时间】测试数据和配置数据不符合");
                } else {
                    $this->assertTrue(true);
                }

                Carbon::setTestNow($centerAt);
                $boolCenterAt = $outboundChargeManager->isResidentialExtraTime();
                if (!$boolCenterAt) {
                    $this->fail("渠道：{$channelName} 旺季时间段测试失败，【居中时间】测试数据和配置数据不符合");
                } else {
                    $this->assertTrue(true);
                }

                Carbon::setTestNow($sectionAt);
                $boolSectionAt = $outboundChargeManager->isResidentialExtraTime();
                if ($boolSectionAt) {
                    $this->fail("渠道：{$channelName} 旺季时间段测试失败，【区间外时间】测试数据和配置数据不符合");
                } else {
                    $this->assertTrue(true);
                }

                // 清理测试时间
                Carbon::setTestNow();

                // 测试旺季住宅地址附加费的价格是否准确
                // 拿取配置里面的旺季住宅地址附加费
                $c = $outbound->getShippingChannel();
                if (0 != $channel['residential_extra_price']) {
                    $residentialExtraPrice = $c->getResidentialExtraPrice();
                } else {
                    $residentialExtraPrice = 0;
                }

                if ($residentialExtraPrice != $channel['residential_extra_price']) {
                    $this->fail("渠道：{$channelName} 旺季住宅地址附加费测试失败，测试费用：{$channel['residential_extra_price']}，配置费用：{$residentialExtraPrice}");
                } else {
                    $this->assertTrue(true);
                }
            }
        }
    }

    /**
     * 测试配置文件里面的旺季附加费时间是否准确
     * @test
     * @group test-busy-season-time-slot
     * @group test-busy-season-test
     * @return void
     */
    public function testBusySeasonTimeSlotForConfig(): void
    {
        $shippingChannel = ShippingChannel::get('UPS_GRD');

        // 设置旺季附加费的时间段 2-3 月份，方便测试
        Config::set('shipping.channel_us_ups.UPS_GRD.busy_season_time_slot', [
            'start_at' => date('Y') . '-02-01 00:00:00',
            'end_at' => date('Y') . '-03-31 23:59:59',
        ]);
        // 在设置一个 超长超重的旺季附加费，在设置一个超大件的旺季附加费
        Config::set('shipping.channel_us_ups.UPS_GRD.busy_season_price', [
            'large' => 1,  //超大旺季附加费
            'long_weight' => 2, //超长超重旺季附加费
        ]);

        // 读取配置文件创建渠道类
        $channelsConfig = config('shipping.channel_us_ups.UPS_GRD');
        $channelsConfig['key'] = 'UPS_GRD';
        $shippingChannel->applyConfig($channelsConfig);

        // 拿取一个订单计获取下旺季附加费的时间段看下
        $user = User::query()->find(80000);
        $warehouse = factory(Warehouse::class)->create();
        // 绑定仓库渠道
        factory(WarehouseShippingChannel::class)->create([
            'warehouse_id' => $warehouse->id,
            'channel_key' => $shippingChannel->getAttribute('key')
        ]);
        factory(WarehouseShippingChannel::class)->create([
            'warehouse_id' => 1,
            'channel_key' => $shippingChannel->getAttribute('key')
        ]);

        // 整理商品
        $commodity = factory(Commodity::class)->create([
            'user_id' => $user->id,
            'category_id' => 201,
            "declareChineseName" => "测试商品一",
            "declareEnglishName" => "test produc 1",
            "declareValue" => "1000",
            "weight" => "80",
            "length" => "121",
            "width" => "15",
            "height" => "8",
            "image" => ""
        ]);

        $postData = [
            "consigneeAddress" => [
                "country" => "US",
                "contact_name" => "	Carsen Anderson",
                "state" => "TX",
                "city" => "Dallas",
                "street1" => "6303 Fox Trl",
                "postal_code" => '75248',
                "phone" => "(859) 492-7596"
            ],
            "warehouse_id" => $warehouse->id,
            "shipping_channel_key" => 'UPS_GRD',
            "ref_no" => "234234",
            "shop_name" => "测试店铺",
            "remark" => "出库单备注",
            "is_package" => true,
            "is_sigcon" => true,
            "items" => [
                [
                    "count" => 1,
                    "key" => $commodity->id
                ]
            ],
            "orderType" => "outbound_order",
        ];

        $this->signIn($user)->postJson(route('home.outbound-orders.store'), $postData);

        $outbound = OutboundOrder::query()->orderBy('id', 'desc')->first();
        $outbound->setShippingChannel($shippingChannel);

        // 获取chargeManager
        $chargeManager = $outbound->getChargeManager();

        // 拿取渠道数据后，判断下旺季附加费的时间段是否准确
        // 设置当前时间，设置个不在旺季附加费的时间段
        Carbon::setTestNow(Carbon::parse(date('Y') . '-01-01 00:00:00'));
        $this->assertFalse($chargeManager->isBusySeason());
        // 趁着不在旺季时间段内，查看下旺季附加费的价格是否准确
        $price = $chargeManager->getBusySeasonCharge();
        $this->assertNull($price);

        // 在设置个在旺季的时间段
        Carbon::setTestNow(Carbon::parse(date('Y') . '-02-01 00:00:00'));
        $this->assertTrue($chargeManager->isBusySeason());
        // 趁着在旺季时间段内，查看下旺季附加费的价格是否准确
        $price = $chargeManager->getBusySeasonCharge();
        $this->assertEquals(2, $price->base());
    }

    /**
     * 测试配置文件里面的旺季附加费超大stag计费是否准确
     * @test
     * @group test-busy-season-time-slot
     * @group test-busy-season-test
     * @return void
     */
    public function testBusySeasonLargePriceStagesForConfig(): void
    {
        // 读取配置文件创建渠道类
        $channelsConfig = config('shipping.channel_us_ups.UPS_GRD');
        $channelsConfig['key'] = 'UPS_GRD';
        $shippingChannel = ShippingChannel::get($channelsConfig['key']);

        $user = User::query()->find(80000);
        $warehouse = factory(Warehouse::class)->create();
        factory(WarehouseShippingChannel::class)->create([
            'warehouse_id' => $warehouse->id,
            'channel_key' => $shippingChannel->getAttribute('key')
        ]);
        factory(WarehouseShippingChannel::class)->create([
            'warehouse_id' => 1,
            'channel_key' => $shippingChannel->getAttribute('key')
        ]);

        // 模拟超大件
        $commodity = factory(Commodity::class)->create([
            'user_id' => $user->id,
            'category_id' => 201,
            "declareChineseName" => "测试商品一",
            "declareEnglishName" => "test produc 1",
            "declareValue" => "1000",
            "weight" => "80",
            "length" => "1211",
            "width" => "15",
            "height" => "8",
            "image" => ""
        ]);

        $postData = [
            "consigneeAddress" => [
                "country" => "US",
                "contact_name" => "	Carsen Anderson",
                "state" => "TX",
                "city" => "Dallas",
                "street1" => "6303 Fox Trl",
                "postal_code" => '75248',
                "phone" => "(859) 492-7596"
            ],
            "warehouse_id" => $warehouse->id,
            "shipping_channel_key" => 'UPS_GRD',
            "ref_no" => "234234",
            "shop_name" => "测试店铺",
            "remark" => "出库单备注",
            "is_package" => true,
            "is_sigcon" => true,
            "items" => [
                [
                    "count" => 1,
                    "key" => $commodity->id
                ]
            ],
            "orderType" => "outbound_order",
        ];

        $this->signIn($user)->postJson(route('home.outbound-orders.store'), $postData);

        $outbound = OutboundOrder::query()->orderBy('id', 'desc')->first();
        $outbound->setShippingChannel($shippingChannel);

        // 获取chargeManager
        $chargeManager = $outbound->getChargeManager();
        // 测试每个 stage 的超大附加费
        foreach ($channelsConfig['busy_season_price']['stages'] as $stage) {
            Carbon::setTestNow(Carbon::parse($stage['>='])->addDays(1));
            $this->assertTrue($chargeManager->isBusySeason());
            $price = $chargeManager->getBusySeasonCharge();
            $this->assertEquals($stage['large'], $price->base());
        }
    }

     /**
     * 测试配置文件里面的旺季附加费超重stag计费是否准确
     * @test
     * @group test-busy-season-time-slot
     * @group test-busy-season-test
     * @return void
     */
    public function testBusySeasonOverWeightPriceStagesForConfig(): void
    {
        // 读取配置文件创建渠道类
        $channelsConfig = config('shipping.channel_us_ups.UPS_GRD');
        $channelsConfig['key'] = 'UPS_GRD';
        $shippingChannel = ShippingChannel::get($channelsConfig['key']);

        $user = User::query()->find(80000);
        $warehouse = factory(Warehouse::class)->create();
        factory(WarehouseShippingChannel::class)->create([
            'warehouse_id' => $warehouse->id,
            'channel_key' => $shippingChannel->getAttribute('key')
        ]);
        factory(WarehouseShippingChannel::class)->create([
            'warehouse_id' => 1,
            'channel_key' => $shippingChannel->getAttribute('key')
        ]);

        // 模拟超重件
        $commodity = factory(Commodity::class)->create([
            'user_id' => $user->id,
            'category_id' => 201,
            "declareChineseName" => "测试商品一",
            "declareEnglishName" => "test produc 1",
            "declareValue" => "1000",
            "weight" => "60000",
            "length" => "11",
            "width" => "15",
            "height" => "8",
            "image" => ""
        ]);

        $postData = [
            "consigneeAddress" => [
                "country" => "US",
                "contact_name" => "	Carsen Anderson",
                "state" => "TX",
                "city" => "Dallas",
                "street1" => "6303 Fox Trl",
                "postal_code" => '75248',
                "phone" => "(859) 492-7596"
            ],
            "warehouse_id" => $warehouse->id,
            "shipping_channel_key" => 'UPS_GRD',
            "ref_no" => "234234",
            "shop_name" => "测试店铺",
            "remark" => "出库单备注",
            "is_package" => true,
            "is_sigcon" => true,
            "items" => [
                [
                    "count" => 1,
                    "key" => $commodity->id
                ]
            ],
            "orderType" => "outbound_order",
        ];

        $this->signIn($user)->postJson(route('home.outbound-orders.store'), $postData)->assertOk();

        $outbound = OutboundOrder::query()->orderBy('id', 'desc')->first();
        $outbound->setShippingChannel($shippingChannel);

        // 获取chargeManager
        $chargeManager = $outbound->getChargeManager();
        // 测试每个 stage 的超大附加费
        foreach ($channelsConfig['busy_season_price']['stages'] as $stage) {
            Carbon::setTestNow(Carbon::parse($stage['>='])->addDays(1));
            $this->assertTrue($chargeManager->isBusySeason());
            $price = $chargeManager->getBusySeasonCharge();
            $this->assertEquals($stage['long_weight'], $price->base());
        }
    }
}
