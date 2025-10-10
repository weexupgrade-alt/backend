<?php

namespace App\Console\Commands\Ones\Release\Shipping;

use App\Exceptions\LogicException;
use App\ShippingChannel;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;

// @codingStandardsIgnoreStart
class CheckInitShippingMigrate20251005 extends Command
{
    protected $signature = 'one:release:shipping:check-init-shipping-migrate-20251005';

    protected $description = '检查一下第三批渠道属性的迁移情况';

    /**
     * @throws LogicException
     */
    public function handle(): void
    {
        $this->echoInfo('开始进行检查');

        $channels = ShippingChannel::all();
        $count = $channels->count();
        $bar = $this->output->createProgressBar($count);

        foreach ($channels as $channel) {
            $bar->advance();
            switch ($channel->getAttribute('key')) {
                case 'DHL_EC_EXP':
                    $key = $channel->getAttribute('key');
                    $this->echoInfo($key . ' 开始验证');
                    /**
                     * 'busy_season_time_slot';
                     * 'busy_season_price';
                     * 'residential_extra_time';
                     */
                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('busy_season_time_slot')),
                        Arr::sortRecursive([
                            'start_at' => '2025-10-01',
                            'end_at' => '2026-02-16',
                        ]),
                        $key);

                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('busy_season_price')),
                        Arr::sortRecursive([
                            'calculate_type' => 'weight_stage',
                            'stages' => [
                                '1-8' => [
                                    '0-450)' => 0.62
                                ],
                                'remote' => [
                                    '0-450)' => 0.67
                                ]
                            ]
                        ]),
                        $key
                    );

                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('residential_extra_time')),
                        Arr::sortRecursive([
                            'start_at' => '2022-10-31',
                            'end_at' => '2023-01-15', // 截止日期是计算到了当天最后一毫秒
                        ]),
                        $key
                    );
                    $this->alignmentData(
                        (float) $channel->getAttribute('sigcon_price'),
                        3.25,
                        $key
                    );

                    $this->echoInfo($key . ' 检查完毕');
                    break;
                case 'DHL_EC_EXP_PLUS':
                    $key = $channel->getAttribute('key');
                    $this->echoInfo($key . ' 开始验证');
                    /**
                     * 'busy_season_time_slot';
                     * 'busy_season_price';
                     * 'residential_extra_time';
                     */
                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('busy_season_time_slot')),
                        Arr::sortRecursive([
                            'start_at' => '2025-10-01',
                            'end_at'   => '2026-02-16', // 截止日期是计算到了当天最后一毫秒
                        ]),
                        $key);

                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('busy_season_price')),
                        Arr::sortRecursive([
                            'calculate_type' => 'weight_stage',
                            'stages' => [
                                '1-8' => [
                                    '0-1350)' => 0.62,
                                    '1350-4500)' => 0.77,
                                    '4500-11250)' => 1.07
                                ],
                                'remote' => [
                                    '0-1350)' => 0.67,
                                    '1350-4500)' => 1.07,
                                    '4500-11250)' => 1.57
                                ]
                            ]
                        ]),
                        $key
                    );

                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('residential_extra_time')),
                        Arr::sortRecursive([
                            'start_at' => '2022-10-31',
                            'end_at'   => '2023-01-15', // 截止日期是计算到了当天最后一毫秒
                        ]),
                        $key
                    );
                    $this->alignmentData(
                        (float) $channel->getAttribute('sigcon_price'),
                        3.25,
                        $key
                    );

                    $this->echoInfo($key . ' 检查完毕');
                    break;
                case 'DHL_EC_MAX':
                    $key = $channel->getAttribute('key');
                    $this->echoInfo($key . ' 开始验证');
                    /**
                     * 'busy_season_time_slot';
                     * 'busy_season_price';
                     * 'residential_extra_time';
                     */
                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('busy_season_time_slot')),
                        Arr::sortRecursive([
                            'start_at' => '2025-10-01',
                            'end_at'   => '2026-02-16', // 截止日期是计算到了当天最后一毫秒
                        ]),
                        $key);

                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('busy_season_price')),
                        Arr::sortRecursive([
                            'calculate_type' => 'weight_stage',
                            'stages' => [
                                '1-8' => [
                                    '0-1350)' => 0.62,
                                    '1350-4500)' => 0.77,
                                    '4500-11250)' => 1.07
                                ],
                            ]
                        ]),
                        $key
                    );

                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('residential_extra_time')),
                        Arr::sortRecursive([
                            'start_at' => '2022-10-31',
                            'end_at'   => '2023-01-15', // 截止日期是计算到了当天最后一毫秒
                        ]),
                        $key
                    );
                    $this->alignmentData(
                        (float) $channel->getAttribute('sigcon_price'),
                        3.25,
                        $key
                    );

                    $this->echoInfo($key . ' 检查完毕');
                    break;
                case 'DHL_PACKET_INT_PKY':
                    $key = $channel->getAttribute('key');
                    $this->echoInfo($key . ' 开始验证');
                    /**
                     * 'busy_season_price';
                     * 'residential_extra_time';
                     */
                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('busy_season_price')),
                        Arr::sortRecursive([
                            'large'       => 0,  //超大旺季附加费
                            'long_weight' => 0, //超长超重旺季附加费
                        ]),
                        $key
                    );

                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('residential_extra_time')),
                        Arr::sortRecursive([
                            'start_at' => '2022-10-31',
                            'end_at'   => '2023-01-15', // 截止日期是计算到了当天最后一毫秒
                        ]),
                        $key
                    );

                    $this->echoInfo($key . ' 检查完毕');
                    break;
                case 'DHL_PARCEL_INT_DIRECT_PLT':
                    $key = $channel->getAttribute('key');
                    $this->echoInfo($key . ' 开始验证');
                    /**
                     * 'busy_season_price';
                     * 'residential_extra_time';
                     */
                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('busy_season_price')),
                        Arr::sortRecursive([
                            'large'       => 0,  //超大旺季附加费
                            'long_weight' => 0, //超长超重旺季附加费
                        ]),
                        $key
                    );

                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('residential_extra_time')),
                        Arr::sortRecursive([
                            'start_at' => '2022-10-31',
                            'end_at'   => '2023-01-15', // 截止日期是计算到了当天最后一毫秒
                        ]),
                        $key
                    );

                    $this->echoInfo($key . ' 检查完毕');
                    break;
                case 'DHL_PARCEL_INT_STANDARD_PLY':
                    $key = $channel->getAttribute('key');
                    $this->echoInfo($key . ' 开始验证');
                    /**
                     * 'busy_season_price';
                     * 'residential_extra_time';
                     */
                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('busy_season_price')),
                        Arr::sortRecursive([
                            'large'       => 0,  //超大旺季附加费
                            'long_weight' => 0, //超长超重旺季附加费
                        ]),
                        $key
                    );

                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('residential_extra_time')),
                        Arr::sortRecursive([
                            'start_at' => '2022-10-31',
                            'end_at'   => '2023-01-15', // 截止日期是计算到了当天最后一毫秒
                        ]),
                        $key
                    );

                    $this->echoInfo($key . ' 检查完毕');
                    break;
                case 'E-PAQ-PLUS':
                    $key = $channel->getAttribute('key');
                    $this->echoInfo($key . ' 开始验证');
                    /**
                     * 'busy_season_price';
                     * 'residential_extra_time';
                     */
                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('busy_season_price')),
                        Arr::sortRecursive([
                            'large'       => 0,  //超大旺季附加费
                            'long_weight' => 0, //超长超重旺季附加费
                        ]),
                        $key
                    );

                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('residential_extra_time')),
                        Arr::sortRecursive([
                            'start_at' => '2022-10-31',
                            'end_at'   => '2023-01-15', // 截止日期是计算到了当天最后一毫秒
                        ]),
                        $key
                    );

                    $this->echoInfo($key . ' 检查完毕');
                    break;
                case 'E-PAQ-SELECT':
                    $key = $channel->getAttribute('key');
                    $this->echoInfo($key . ' 开始验证');
                    /**
                     * 'busy_season_price';
                     * 'residential_extra_time';
                     */
                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('busy_season_price')),
                        Arr::sortRecursive([
                            'large'       => 0,  //超大旺季附加费
                            'long_weight' => 0, //超长超重旺季附加费
                        ]),
                        $key
                    );

                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('residential_extra_time')),
                        Arr::sortRecursive([
                            'start_at' => '2022-10-31',
                            'end_at'   => '2023-01-15', // 截止日期是计算到了当天最后一毫秒
                        ]),
                        $key
                    );

                    $this->echoInfo($key . ' 检查完毕');
                    break;
                case 'E-PAQ-STANDARD':
                    $key = $channel->getAttribute('key');
                    $this->echoInfo($key . ' 开始验证');
                    /**
                     * 'busy_season_price';
                     * 'residential_extra_time';
                     */
                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('busy_season_price')),
                        Arr::sortRecursive([
                            'large'       => 0,  //超大旺季附加费
                            'long_weight' => 0, //超长超重旺季附加费
                        ]),
                        $key
                    );

                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('residential_extra_time')),
                        Arr::sortRecursive([
                            'start_at' => '2022-10-31',
                            'end_at'   => '2023-01-15', // 截止日期是计算到了当天最后一毫秒
                        ]),
                        $key
                    );

                    $this->echoInfo($key . ' 检查完毕');
                    break;
                case 'FedEx_GRD':
                    $key = $channel->getAttribute('key');
                    $this->echoInfo($key . ' 开始验证');
                    /**
                     * 'busy_season_time_slot';
                     * 'busy_season_price';
                     * 'residential_extra_time';
                     */
                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('busy_season_time_slot')),
                        Arr::sortRecursive([
                            'start_at' => '2024-01-01',
                            'end_at'   => '2025-01-19', // 截止日期是计算到了当天最后一毫秒
                        ]),
                        $key);

                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('busy_season_price')),
                        Arr::sortRecursive([
                            'calculate_type' => 'over_price',
                            // 时间必须完全衔接，注意 >= 和 <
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
                            // 如stages的时间皆未命中，则取此处的金额
                            'large' => 99.71,  //超大旺季附加费
                            'long_weight' => 9.15, //超长超重旺季附加费
                        ]),
                        $key
                    );

                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('residential_extra_time')),
                        Arr::sortRecursive([
                            'start_at' => '2022-10-31',
                            'end_at'   => '2023-01-15', // 截止日期是计算到了当天最后一毫秒
                        ]),
                        $key
                    );

                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('over_extra_price_and_rules')),
                        Arr::sortRecursive([
                            'over_long_price'   => 16.5,
                            'over_weight_price' => 20,
                            'over_large_price'  => 100,
                            'over_long_rule'    => ['or' => [['and' => ['Length >= 121','Length <= 243']], 'Width > 76',['and' => ['Length+(Width+Height)*2 >= 266','Length+(Width+Height)*2 <= 330']]]],
                            'over_weight_rule'  => ['or' => ['Length > 243', 'Weight > 22500',['and' => ['Length+(Width+Height)*2 > 330','Length+(Width+Height)*2 <= 407']]]],
                            'over_large_rule'   => ['or' => ['Length > 243', ['and' => ['Length+(Width+Height)*2 > 330','Length+(Width+Height)*2 <= 407']]]],
                            'over_large_weight' => 40500,
                        ]),
                        $key
                    );
                    $this->alignmentData(
                        (float) $channel->getAttribute('sigcon_price'),
                        6.00,
                        $key
                    );

                    $this->echoInfo($key . ' 检查完毕');
                    break;
                case 'FedEx_GRD_LARGE':
                    $key = $channel->getAttribute('key');
                    $this->echoInfo($key . ' 开始验证');
                    /**
                     * 'busy_season_time_slot';
                     * 'busy_season_price';
                     * 'residential_extra_time';
                     */
                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('busy_season_time_slot')),
                        Arr::sortRecursive([
                            'start_at' => '2025-09-29',
                            'end_at'   => '2026-01-18', // 截止日期是计算到了当天最后一毫秒
                        ]),
                        $key);

                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('busy_season_price')),
                        Arr::sortRecursive([
                            'calculate_type' => 'over_price',
                            // 时间必须完全衔接，注意 >= 和 <
                            // 'stages' => [
                            //     [
                            //         // 2024-09-30 ~ 2024-11-24
                            //         '>=' => '2024-09-30 00:00:00',
                            //         '<' => '2024-11-25 00:00:00',
                            //         'large' => 50,  //超大旺季附加费
                            //         'long_weight' => 4.6, //超长超重旺季附加费
                            //     ],
                            //     [
                            //         // 2024-11-25 ~ 2024-12-29
                            //         '>=' => '2024-11-25 00:00:00',
                            //         '<' => '2024-12-30 00:00:00',
                            //         'large' => 59,  //超大旺季附加费
                            //         'long_weight' => 5.9, //超长超重旺季附加费
                            //     ],
                            //     [
                            //         // 2024-12-29 ~ 2025-01-19
                            //         '>=' => '2024-12-30 00:00:00',
                            //         '<' => '2025-01-20 00:00:00',
                            //         'large' => 50,  //超大旺季附加费
                            //         'long_weight' => 4.6, //超长超重旺季附加费
                            //     ],
                            // ],
                            // 如stages的时间皆未命中，则取此处的金额
                            'large' => 65,  //超大旺季附加费
                            'long_weight' => 6, //超长超重旺季附加费
                        ]),
                        $key
                    );

                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('residential_extra_time')),
                        Arr::sortRecursive([
                            'start_at' => '2022-10-31',
                            'end_at'   => '2023-01-15', // 截止日期是计算到了当天最后一毫秒
                        ]),
                        $key
                    );

                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('over_extra_price_and_rules')),
                        Arr::sortRecursive([
                            'over_long_price'   => ['range' => [
                                '2-4' => 6,
                                '5-6' => 6.5,
                                '7-8' => 7
                            ], 'params' => 'shipping_zone'],
                            'over_weight_price' => ['range' => [
                                '2-4' => 8.5,
                                '5-6' => 9,
                                '7-8' => 9.5
                            ], 'params' => 'shipping_zone'],
                            'over_large_price'  => ['range' => [
                                '2-4' => 75,
                                '5-6' => 85,
                                '7-8' => 90
                            ], 'params' => 'shipping_zone'],
                            'over_long_rule'    => ['or' => [['and' => ['Length >= 121','Length <= 243']], 'Width > 76',['and' => ['Length+(Width+Height)*2 >= 266','Length+(Width+Height)*2 <= 330']]]],
                            'over_weight_rule'  => ['or' => ['Length > 243', 'Weight > 22500',['and' => ['Length+(Width+Height)*2 > 330','Length+(Width+Height)*2 <= 407']]]],
                            'over_large_rule'   => ['or' => ['Length > 243', ['and' => ['Length+(Width+Height)*2 > 330','Length+(Width+Height)*2 <= 407']]]],
                            'over_large_weight' => 40500,
                            'over_long_weight' => 18450,
                        ]),
                        $key
                    );
                    $this->alignmentData(
                        (float) $channel->getAttribute('sigcon_price'),
                        5.00,
                        $key
                    );

                    $this->echoInfo($key . ' 检查完毕');
                    break;
                case 'PAC_SS':
                    $key = $channel->getAttribute('key');
                    $this->echoInfo($key . ' 开始验证');
                    /**
                     * 'busy_season_price';
                     * 'residential_extra_time';
                     */
                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('busy_season_price')),
                        Arr::sortRecursive([
                            'large'       => 0,  //超大旺季附加费
                            'long_weight' => 0, //超长超重旺季附加费
                        ]),
                        $key
                    );

                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('residential_extra_time')),
                        Arr::sortRecursive([
                            'start_at' => '2022-10-31',
                            'end_at'   => '2023-01-15', // 截止日期是计算到了当天最后一毫秒
                        ]),
                        $key
                    );

                    $this->echoInfo($key . ' 检查完毕');
                    break;
                case 'POST_CAD':
                    $key = $channel->getAttribute('key');
                    $this->echoInfo($key . ' 开始验证');
                    /**
                     * 'busy_season_price';
                     * 'residential_extra_time';
                     */
                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('busy_season_price')),
                        Arr::sortRecursive([
                            'large'       => 0,  //超大旺季附加费
                            'long_weight' => 0, //超长超重旺季附加费
                        ]),
                        $key
                    );

                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('residential_extra_time')),
                        Arr::sortRecursive([
                            'start_at' => '2022-10-31',
                            'end_at'   => '2023-01-15', // 截止日期是计算到了当天最后一毫秒
                        ]),
                        $key
                    );
                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('over_extra_price_and_rules')),
                        Arr::sortRecursive([
                            'over_long_price'   => 28,
                            'over_weight_price' => 0,
                            'over_large_price'  => 0,
                            'over_long_rule'    => ['or' => ['Length > 100','Width > 100','Height > 100']],
                            'over_weight_rule'  => [],
                            'over_large_rule'   => [],
                        ]),
                        $key
                    );
                    $this->alignmentData(
                        (float) $channel->getAttribute('sigcon_price'),
                        3.5,
                        $key
                    );

                    $this->echoInfo($key . ' 检查完毕');
                    break;
                case 'UNIUNI':
                    $key = $channel->getAttribute('key');
                    $this->echoInfo($key . ' 开始验证');
                    /**
                     * 'busy_season_price';
                     * 'residential_extra_time';
                     */
                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('busy_season_price')),
                        Arr::sortRecursive([
                            'large'       => 0,  //超大旺季附加费
                            'long_weight' => 0, //超长超重旺季附加费
                        ]),
                        $key
                    );

                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('residential_extra_time')),
                        Arr::sortRecursive([
                            'start_at' => '2022-10-31',
                            'end_at' => '2023-01-15', // 截止日期是计算到了当天最后一毫秒
                        ]),
                        $key
                    );
                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('over_extra_price_and_rules')),
                        Arr::sortRecursive([
                            'over_long_price'           => 15,
                            'over_weight_price'         => 0,
                            'over_large_price'          => 30,
                            'over_long_rule'            => ['Length > 50'],
                            'over_long_overlay_charge'  => true,
                            'over_weight_rule'          => [],
                            'over_large_rule'           => ['Length * Width * Height > 27000'],
                            'over_large_overlay_charge' => true,
                        ]),
                        $key
                    );


                    $this->echoInfo($key . ' 检查完毕');
                    break;
                case 'UPS_2_DAY_AIR':
                    $key = $channel->getAttribute('key');
                    $this->echoInfo($key . ' 开始验证');
                    /**
                     * 'busy_season_time_slot';
                     * 'busy_season_price';
                     * 'residential_extra_time';
                     */
                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('busy_season_time_slot')),
                        Arr::sortRecursive([
                            'start_at' => '2024-01-01',
                            'end_at'   => '2024-01-13', // 截止日期是计算到了当天最后一毫秒
                        ]),
                        $key);

                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('busy_season_price')),
                        Arr::sortRecursive([
                            'large'       => 0,  //超大旺季附加费
                            'long_weight' => 0, //超长超重旺季附加费
                        ]),
                        $key
                    );

                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('residential_extra_time')),
                        Arr::sortRecursive([
                            'start_at' => '2022-10-31',
                            'end_at'   => '2023-01-15', // 截止日期是计算到了当天最后一毫秒
                        ]),
                        $key
                    );
                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('over_extra_price_and_rules')),
                        Arr::sortRecursive([
                            'over_long_price'   => 18,
                            'over_weight_price' => 22.5,
                            'over_large_price'  => 95,
                            'over_long_rule'    => ['or' => [['and' => ['Length >= 121','Length <= 243']], 'Width > 76',['and' => ['Length+(Width+Height)*2 >= 266','Length+(Width+Height)*2 <= 330']]]],
                            'over_weight_rule'  => ['or' => ['Length > 243', 'Weight > 22500',['and' => ['Length+(Width+Height)*2 > 330','Length+(Width+Height)*2 <= 407']]]],
                            'over_large_rule'   => ['or' => ['Length > 243', ['and' => ['Length+(Width+Height)*2 > 330','Length+(Width+Height)*2 <= 407']]]],
                            'over_large_weight' => 40500,
                        ]),
                        $key
                    );
                    $this->alignmentData(
                        (float) $channel->getAttribute('sigcon_price'),
                        6.00,
                        $key
                    );

                    $this->echoInfo($key . ' 检查完毕');
                    break;
                case 'UPS_CAD_GRD':
                    $key = $channel->getAttribute('key');
                    $this->echoInfo($key . ' 开始验证');
                    /**
                     * 'busy_season_price';
                     * 'residential_extra_time';
                     */
                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('busy_season_price')),
                        Arr::sortRecursive([
                            'large'       => 0,  //超大旺季附加费
                            'long_weight' => 0, //超长超重旺季附加费
                        ]),
                        $key
                    );

                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('residential_extra_time')),
                        Arr::sortRecursive([
                            'start_at' => '2022-10-31',
                            'end_at'   => '2023-01-15', // 截止日期是计算到了当天最后一毫秒
                        ]),
                        $key
                    );
                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('over_extra_price_and_rules')),
                        Arr::sortRecursive([
                            'over_long_price'   => 20,
                            'over_weight_price' => 22,
                            'over_large_price'  => 125,
                            'over_long_rule'    => ['or' => [['and' => ['Length >= 121','Length <= 243']], 'Width > 76']],
                            'over_weight_rule'  => ['or' => ['Length > 243', 'Weight > 22500',['and' => ['Length+(Width+Height)*2 > 330','Length+(Width+Height)*2 <= 419']]]],
                            'over_large_rule'   => ['or' => ['Length > 243', ['and' => ['Length+(Width+Height)*2 > 330','Length+(Width+Height)*2 <= 419']]]],
                            'over_large_weight' => 41000,
                        ]),
                        $key
                    );
                    $this->alignmentData(
                        (float) $channel->getAttribute('sigcon_price'),
                        5.00,
                        $key
                    );

                    $this->echoInfo($key . ' 检查完毕');
                    break;
                case 'UPS_GRD':
                    $key = $channel->getAttribute('key');
                    $this->echoInfo($key . ' 开始验证');
                    /**
                     * 'busy_season_time_slot';
                     * 'busy_season_price';
                     * 'residential_extra_time';
                     */
                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('busy_season_time_slot')),
                        Arr::sortRecursive([
                            'start_at' => '2024-01-01',
                            'end_at'   => '2025-01-19', // 截止日期是计算到了当天最后一毫秒
                        ]),
                        $key);

                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('busy_season_price')),
                        Arr::sortRecursive([
                            'calculate_type' => 'over_price',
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
                            // 如stages的时间皆未命中，则取此处的金额
                            'large' => 100,  //超大旺季附加费
                            'long_weight' => 9.15, //超长超重旺季附加费
                        ]),
                        $key
                    );

                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('residential_extra_time')),
                        Arr::sortRecursive([
                            'start_at' => '2022-10-31',
                            'end_at' => '2023-01-15', // 截止日期是计算到了当天最后一毫秒
                        ]),
                        $key
                    );
                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('over_extra_price_and_rules')),
                        Arr::sortRecursive([
                            'over_long_price'   => 14,
                            'over_weight_price' => 19,
                            'over_large_price'  => 91,
                            'over_long_rule'    => ['or' => [['and' => ['Length >= 121','Length <= 243']], 'Width > 76',['and' => ['Length+(Width+Height)*2 >= 266','Length+(Width+Height)*2 <= 330']]]],
                            'over_weight_rule'  => ['or' => ['Length > 243', 'Weight > 22500',['and' => ['Length+(Width+Height)*2 > 330','Length+(Width+Height)*2 <= 419']]]],
                            'over_large_rule'   => ['or' => ['Length > 243', ['and' => ['Length+(Width+Height)*2 > 330','Length+(Width+Height)*2 <= 419']]]],
                            'over_large_weight' => 40500,
                        ]),
                        $key
                    );
                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('extra_params')),
                        Arr::sortRecursive([
                            'return_addition_price'   => 1.5,
                        ]),
                        $key
                    );
                    $this->alignmentData(
                        (float) $channel->getAttribute('sigcon_price'),
                        6.5,
                        $key
                    );
                    $this->echoInfo($key . ' 检查完毕');
                    break;
                case 'UPS_Mail_Innovations_Return':
                    $key = $channel->getAttribute('key');
                    $this->echoInfo($key . ' 开始验证');
                    /**
                     * 'busy_season_time_slot';
                     * 'busy_season_price';
                     * 'residential_extra_time';
                     */
                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('busy_season_time_slot')),
                        Arr::sortRecursive([
                            'start_at' => '2024-01-01',
                            'end_at'   => '2024-01-13', // 截止日期是计算到了当天最后一毫秒
                        ]),
                        $key);

                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('busy_season_price')),
                        Arr::sortRecursive([
                            'large'       => 0,  //超大旺季附加费
                            'long_weight' => 0, //超长超重旺季附加费
                        ]),
                        $key
                    );

                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('residential_extra_time')),
                        Arr::sortRecursive([
                            'start_at' => '2022-10-31',
                            'end_at'   => '2023-01-15', // 截止日期是计算到了当天最后一毫秒
                        ]),
                        $key
                    );
                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('over_extra_price_and_rules')),
                        Arr::sortRecursive([
                            'over_long_price'   => ['range' => ['(50-70' => 5,'(70-INF' => 15], 'params' => ['or' => ['Length','Width','Height']]],
                            'over_weight_price' => 0,
                            'over_large_price'  => 0,
                            'over_long_rule'    => ['or' => ['Length > 50','Width > 50','Height >50']],
                            'over_weight_rule'  => [],
                            'over_large_rule'   => [],
                        ]),
                        $key
                    );
                    $this->echoInfo($key . ' 检查完毕');
                    break;
                case 'USPS_FC_PACKAGE':
                    $key = $channel->getAttribute('key');
                    $this->echoInfo($key . ' 开始验证');
                    /**
                     * 'busy_season_price';
                     * 'residential_extra_time';
                     */
                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('busy_season_price')),
                        Arr::sortRecursive([
                            'large'       => 0,  //超大旺季附加费
                            'long_weight' => 0, //超长超重旺季附加费
                        ]),
                        $key
                    );

                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('residential_extra_time')),
                        Arr::sortRecursive([
                            'start_at' => '2022-10-31',
                            'end_at'   => '2023-01-15', // 截止日期是计算到了当天最后一毫秒
                        ]),
                        $key
                    );
                    $this->echoInfo($key . ' 检查完毕');
                    break;
                case 'USPS_PM':
                    $key = $channel->getAttribute('key');
                    $this->echoInfo($key . ' 开始验证');
                    /**
                     * 'busy_season_price';
                     * 'residential_extra_time';
                     */
                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('busy_season_price')),
                        Arr::sortRecursive([
                            'large'       => 0,  //超大旺季附加费
                            'long_weight' => 0, //超长超重旺季附加费
                        ]),
                        $key
                    );

                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('residential_extra_time')),
                        Arr::sortRecursive([
                            'start_at' => '2022-10-31',
                            'end_at'   => '2023-01-15', // 截止日期是计算到了当天最后一毫秒
                        ]),
                        $key
                    );
                    $this->echoInfo($key . ' 检查完毕');
                    break;
                case 'USPS_PM_FR_LB':
                    $key = $channel->getAttribute('key');
                    $this->echoInfo($key . ' 开始验证');
                    /**
                     * 'busy_season_price';
                     * 'residential_extra_time';
                     */
                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('busy_season_price')),
                        Arr::sortRecursive([
                            'large'       => 0,  //超大旺季附加费
                            'long_weight' => 0, //超长超重旺季附加费
                        ]),
                        $key
                    );

                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('residential_extra_time')),
                        Arr::sortRecursive([
                            'start_at' => '2022-10-31',
                            'end_at'   => '2023-01-15', // 截止日期是计算到了当天最后一毫秒
                        ]),
                        $key
                    );
                    $this->echoInfo($key . ' 检查完毕');
                    break;
                case 'ZIPTO_EXP':
                    $key = $channel->getAttribute('key');
                    $this->echoInfo($key . ' 开始验证');
                    /**
                     * 'busy_season_time_slot';
                     * 'busy_season_price';
                     * 'residential_extra_time';
                     */
                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('busy_season_time_slot')),
                        Arr::sortRecursive([
                            'start_at' => '2025-10-05',
                            'end_at'   => '2026-01-18', // 截止日期是计算到了当天最后一毫秒
                        ]),
                        $key);

                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('busy_season_price')),
                        Arr::sortRecursive([
                            'calculate_type' => 'weight_stage',
                            'stages' => [
                                '1-8' => [
                                    '0-450)' => 0.45
                                ],
                            ]
                        ]),
                        $key
                    );

                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('residential_extra_time')),
                        Arr::sortRecursive( [
                            'start_at' => '2022-10-31',
                            'end_at'   => '2023-01-15', // 截止日期是计算到了当天最后一毫秒
                        ]),
                        $key
                    );
                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('over_extra_price_and_rules')),
                        Arr::sortRecursive([
                            'over_long_price'   => 0,
                            'over_weight_price' => 0,
                            'over_large_price'  => 0,
                            'over_long_rule'    => [],
                            'over_weight_rule'  => [],
                            'over_large_rule'   => [],
                        ]),
                        $key
                    );
                    $this->echoInfo($key . ' 检查完毕');
                    break;
                case 'ZIPTO_EXP_PLUS':
                    $key = $channel->getAttribute('key');
                    $this->echoInfo($key . ' 开始验证');
                    /**
                     * 'busy_season_time_slot';
                     * 'busy_season_price';
                     * 'residential_extra_time';
                     */
                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('busy_season_time_slot')),
                        Arr::sortRecursive([
                            'start_at' => '2025-10-05',
                            'end_at'   => '2026-01-18', // 截止日期是计算到了当天最后一毫秒
                        ]),
                        $key);

                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('busy_season_price')),
                        Arr::sortRecursive([
                            'calculate_type' => 'weight_stage',
                            'stages' => [
                                '1-8' => [
                                    '0-1350)' => 0.45,
                                    '1350-4500)' => 0.55,
                                    '4500-11250)' => 0.85
                                ],
                            ]
                        ]),
                        $key
                    );

                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('residential_extra_time')),
                        Arr::sortRecursive([
                            'start_at' => '2022-10-31',
                            'end_at'   => '2023-01-15', // 截止日期是计算到了当天最后一毫秒
                        ]),
                        $key
                    );
                    $this->echoInfo($key . ' 检查完毕');
                    break;
                case 'ZIPTO_EXP_PLUS_SP':
                    $key = $channel->getAttribute('key');
                    $this->echoInfo($key . ' 开始验证');
                    /**
                     * 'busy_season_price';
                     * 'residential_extra_time';
                     */
                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('busy_season_price')),
                        Arr::sortRecursive([
                            'large'       => 0,  //超大旺季附加费
                            'long_weight' => 0, //超长超重旺季附加费
                        ]),
                        $key
                    );

                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('residential_extra_time')),
                        Arr::sortRecursive([
                            'start_at' => '2022-10-31',
                            'end_at'   => '2023-01-15', // 截止日期是计算到了当天最后一毫秒
                        ]),
                        $key
                    );
                    $this->echoInfo($key . ' 检查完毕');
                    break;
                case 'ZIPTO_HD_LTL':
                    $key = $channel->getAttribute('key');
                    $this->echoInfo($key . ' 开始验证');
                    /**
                     * 'busy_season_price';
                     * 'residential_extra_time';
                     */
                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('busy_season_price')),
                        Arr::sortRecursive([
                            'large'       => 0,  //超大旺季附加费
                            'long_weight' => 0, //超长超重旺季附加费
                        ]),
                        $key
                    );

                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('residential_extra_time')),
                        Arr::sortRecursive([
                            'start_at' => '2022-10-31',
                            'end_at'   => '2023-01-15', // 截止日期是计算到了当天最后一毫秒
                        ]),
                        $key
                    );
                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('province_extra_price')),
                        Arr::sortRecursive([ //特定发件或收件省/州附加运费
                            'shipTo' => [
                                'CA' => 18,
                            ],
                            'shipFrom' => [
                                'CA' => 18,
                            ]
                        ]),
                        $key
                    );
                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('lowest_price')),
                        Arr::sortRecursive([
                            'z1' => 123.07,
                            'z2' => 128.09,
                            'z3' => 131.86,
                            'z4' => 135.63,
                            'z5' => 138.14,
                            'z6' => 139.40
                        ]),
                        $key
                    );
                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('charge_service')),
                        Arr::sortRecursive([
                            'postal_code'  => [
                                // 纽约城区政府附加费
                                '10000-10499' => 75,
                                // 纽约城区政府附加费
                                '11000-11999' => 75,
                            ],
                            'longest_side' => [ // 单位厘米
                                '(243-304'   => 100, // 最长边大于243cm，小于等于304cm，多收服务费 $100
                                '(304-487'   => 150,
                                '(487-609'   => 200,
                                '(609-99999' => 350,
                            ],
                        ]),
                        $key
                    );
                    $this->alignmentData(
                        (float) $channel->getAttribute('charge_packing'),
                        15.00,
                        $key
                    );
                    $this->echoInfo($key . ' 检查完毕');
                    break;
                case 'ZIPTO_LTWT':
                    $key = $channel->getAttribute('key');
                    $this->echoInfo($key . ' 开始验证');
                    /**
                     * 'busy_season_price';
                     * 'residential_extra_time';
                     */
                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('busy_season_price')),
                        Arr::sortRecursive([
                            'large'       => 0,  //超大旺季附加费
                            'long_weight' => 0, //超长超重旺季附加费
                        ]),
                        $key
                    );

                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('residential_extra_time')),
                        Arr::sortRecursive([
                            'start_at' => '2022-10-31',
                            'end_at'   => '2023-01-15', // 截止日期是计算到了当天最后一毫秒
                        ]),
                        $key
                    );
                    $this->echoInfo($key . ' 检查完毕');
                    break;
                case 'ZIPTO_PS':
                    $key = $channel->getAttribute('key');
                    $this->echoInfo($key . ' 开始验证');
                    /**
                     * 'busy_season_price';
                     * 'residential_extra_time';
                     */
                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('busy_season_price')),
                        Arr::sortRecursive([
                            'large'       => 0,  //超大旺季附加费
                            'long_weight' => 0, //超长超重旺季附加费
                        ]),
                        $key
                    );

                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('residential_extra_time')),
                        Arr::sortRecursive([
                            'start_at' => '2022-10-31',
                            'end_at'   => '2023-01-15', // 截止日期是计算到了当天最后一毫秒
                        ]),
                        $key
                    );
                    $this->echoInfo($key . ' 检查完毕');
                    break;
                case 'ZIPTO_USPS':
                    $key = $channel->getAttribute('key');
                    $this->echoInfo($key . ' 开始验证');
                    /**
                     * 'busy_season_price';
                     * 'residential_extra_time';
                     */
                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('busy_season_price')),
                        Arr::sortRecursive([
                            'large'       => 0,  //超大旺季附加费
                            'long_weight' => 0, //超长超重旺季附加费
                        ]),
                        $key
                    );

                    $this->alignmentData(
                        Arr::sortRecursive($channel->getAttribute('residential_extra_time')),
                        Arr::sortRecursive([
                            'start_at' => '2022-10-31',
                            'end_at'   => '2023-01-15', // 截止日期是计算到了当天最后一毫秒
                        ]),
                        $key
                    );
                    $this->echoInfo($key . ' 检查完毕');
                    break;
            }
        }
    }

    public function alignmentData($sqlData, $historyData, $key): void
    {
        if ($sqlData !== $historyData) {
            $this->echoInfo('------------------');
            $this->echoInfo('sqlData');
            $this->echoInfo($sqlData);
            $this->echoInfo('historyData');
            $this->echoInfo($historyData);
            throw new LogicException($key . ' 的 数据库数据和历史数据不一致');
        }
    }

    public function echoInfo($msg): void
    {
        print_r($msg);
        echo PHP_EOL;
    }
}
// @codingStandardsIgnoreEnd
