<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// @codingStandardsIgnoreStart
return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('channels_config', function (Blueprint $table) {
            $table->jsonb('lowest_price')->nullable()->comment('获取保底最低价 价格表每个区间计算出的价格小于最低价，则使用最低价'); //
            $table->jsonb('busy_season_time_slot')->nullable()->comment('旺季时间段');
            $table->jsonb('busy_season_price')->nullable()->comment('旺季附加费附加费用');
            $table->jsonb('charge_service')->nullable()->comment('渠道服务费'); //
            $table->decimal('sigcon_price', 10, 2)->nullable()->comment('签收费'); //
            $table->decimal('charge_packing', 10, 2)->nullable()->comment('固定包材费用'); //
            $table->jsonb('province_extra_price')->nullable()->comment('特定发件或收件省/州附加运费 '); //
            $table->jsonb('residential_extra_time')->nullable()->comment('旺季住宅地址收费时间段');
            $table->jsonb('over_extra_price_and_rules')->nullable()->comment('渠道附加费相关收取规则和收取价格'); //
        });

        /**
         * lowest_price
         * 获取保底最低价 价格表每个区间计算出的价格小于最低价，则使用最低价
         * 现在看来只有ZIPTO_HD_LTL 渠道拥有此值
         */
        // region lowest_price 获取保底最低价
        DB::table('channels_config')->where('key', 'ZIPTO_HD_LTL')->update([
            'lowest_price' => json_encode([
                'z1' => 123.07,
                'z2' => 128.09,
                'z3' => 131.86,
                'z4' => 135.63,
                'z5' => 138.14,
                'z6' => 139.40
            ])
        ]);
        // endregion

        /**
         * busy_season_time_slot
         * 旺季时间段
         * 用以判断当前日期是否为旺季的一个数组，分别有开始时间和结束时间。现在系统内都以date(’Y’)-01-01 的形式来存储。
         * 此处除了现在系统内已有的固定日期存储到数据库外，其余的日期存一个大日期来保证旺季附加费的计算
         */
        // region busy_season_time_slot 旺季时间段
        DB::table('channels_config')->where('key', 'ZIPTO_HD_LTL')->update([
            'busy_season_time_slot' => json_encode([
                'start_at' => '2025-01-01',
                'end_at'   => '2055-12-31',
            ])
        ]);
        DB::table('channels_config')->where('key', 'DHL_EC_EXP')->update([
            'busy_season_time_slot' => json_encode([
                'start_at' => '2025-10-01',
                'end_at'   => '2026-02-16',
            ])
        ]);
        DB::table('channels_config')->where('key', 'DHL_EC_EXP_PLUS')->update([
            'busy_season_time_slot' => json_encode([
                'start_at' => '2025-10-01',
                'end_at'   => '2026-02-16',
            ])
        ]);
        DB::table('channels_config')->where('key', 'DHL_EC_MAX')->update([
            'busy_season_time_slot' => json_encode([
                'start_at' => '2025-10-01',
                'end_at'   => '2026-02-16',
            ])
        ]);
        DB::table('channels_config')->where('key', 'DHL_PACKET_INT_PKY')->update([
            'busy_season_time_slot' => json_encode([
                'start_at' => '2025-01-01',
                'end_at'   => '2055-12-31',
            ])
        ]);
        DB::table('channels_config')->where('key', 'DHL_PARCEL_INT_DIRECT_PLT')->update([
            'busy_season_time_slot' => json_encode([
                'start_at' => '2025-01-01',
                'end_at'   => '2055-12-31',
            ])
        ]);
        DB::table('channels_config')->where('key', 'USPS_FC_PACKAGE')->update([
            'busy_season_time_slot' => json_encode([
                'start_at' => '2025-01-01',
                'end_at'   => '2055-12-31',
            ])
        ]);
        DB::table('channels_config')->where('key', 'ZIPTO_EXP_PLUS_SP')->update([
            'busy_season_time_slot' => json_encode([
                'start_at' => '2025-01-01',
                'end_at'   => '2055-12-31',
            ])
        ]);
        DB::table('channels_config')->where('key', 'POST_CAD')->update([
            'busy_season_time_slot' => json_encode([
                'start_at' => '2025-01-01',
                'end_at'   => '2055-12-31',
            ])
        ]);
        DB::table('channels_config')->where('key', 'DHL_PARCEL_INT_STANDARD_PLY')->update([
            'busy_season_time_slot' => json_encode([
                'start_at' => '2025-01-01',
                'end_at'   => '2055-12-31',
            ])
        ]);
        DB::table('channels_config')->where('key', 'E-PAQ-PLUS')->update([
            'busy_season_time_slot' => json_encode([
                'start_at' => '2025-01-01',
                'end_at'   => '2055-12-31',
            ])
        ]);
        DB::table('channels_config')->where('key', 'ZIPTO_LTWT')->update([
            'busy_season_time_slot' => json_encode([
                'start_at' => '2025-01-01',
                'end_at'   => '2055-12-31',
            ])
        ]);
        DB::table('channels_config')->where('key', 'E-PAQ-SELECT')->update([
            'busy_season_time_slot' => json_encode([
                'start_at' => '2025-01-01',
                'end_at'   => '2055-12-31',
            ])
        ]);
        DB::table('channels_config')->where('key', 'ZIPTO_USPS')->update([
            'busy_season_time_slot' => json_encode([
                'start_at' => '2025-01-01',
                'end_at'   => '2055-12-31',
            ])
        ]);
        DB::table('channels_config')->where('key', 'E-PAQ-STANDARD')->update([
            'busy_season_time_slot' => json_encode([
                'start_at' => '2025-01-01',
                'end_at'   => '2055-12-31',
            ])
        ]);
        DB::table('channels_config')->where('key', 'UPS_Mail_Innovations_Return')->update([
            'busy_season_time_slot' => json_encode([
                'start_at' => '2024-01-01',
                'end_at'   => '2024-01-13',
            ])
        ]);
        DB::table('channels_config')->where('key', 'FedEx_GRD')->update([
            'busy_season_time_slot' => json_encode([
                'start_at' => '2024-01-01',
                'end_at'   => '2025-01-19',
            ])
        ]);
        DB::table('channels_config')->where('key', 'ZIPTO_PS')->update([
            'busy_season_time_slot' => json_encode([
                'start_at' => '2025-01-01',
                'end_at'   => '2055-12-31',
            ])
        ]);
        DB::table('channels_config')->where('key', 'FedEx_GRD_LARGE')->update([
            'busy_season_time_slot' => json_encode([
                'start_at' => '2025-09-29',
                'end_at'   => '2026-01-18',
            ])
        ]);
        DB::table('channels_config')->where('key', 'PAC_SS')->update([
            'busy_season_time_slot' => json_encode([
                'start_at' => '2025-01-01',
                'end_at'   => '2055-12-31',
            ])
        ]);
        DB::table('channels_config')->where('key', 'USPS_PM_FR_LB')->update([
            'busy_season_time_slot' => json_encode([
                'start_at' => '2025-01-01',
                'end_at'   => '2055-12-31',
            ])
        ]);
        DB::table('channels_config')->where('key', 'UNIUNI')->update([
            'busy_season_time_slot' => json_encode([
                'start_at' => '2025-01-01',
                'end_at'   => '2055-12-31',
            ])
        ]);
        DB::table('channels_config')->where('key', 'UPS_2_DAY_AIR')->update([
            'busy_season_time_slot' => json_encode([
                'start_at' => '2024-01-01',
                'end_at'   => '2024-01-13',
            ])
        ]);
        DB::table('channels_config')->where('key', 'UPS_CAD_GRD')->update([
            'busy_season_time_slot' => json_encode([
                'start_at' => '2025-01-01',
                'end_at'   => '2055-12-31',
            ])
        ]);
        DB::table('channels_config')->where('key', 'UPS_GRD')->update([
            'busy_season_time_slot' => json_encode([
                'start_at' => '2024-01-01',
                'end_at'   => '2025-01-19',
            ])
        ]);
        DB::table('channels_config')->where('key', 'USPS_PM')->update([
            'busy_season_time_slot' => json_encode([
                'start_at' => '2025-01-01',
                'end_at'   => '2055-12-31',
            ])
        ]);
        DB::table('channels_config')->where('key', 'ZIPTO_EXP')->update([
            'busy_season_time_slot' => json_encode([
                'start_at' => '2025-10-05',
                'end_at'   => '2026-01-18', // 截止日期是计算到了当天最后一毫秒
            ])
        ]);
        DB::table('channels_config')->where('key', 'ZIPTO_EXP_PLUS')->update([
            'busy_season_time_slot' => json_encode([
                'start_at' => '2025-10-05',
                'end_at'   => '2026-01-18', // 截止日期是计算到了当天最后一毫秒
            ])
        ]);
        // endregion

        /**
         * busy_season_price
         * 旺季附加费附加费用
         * 旺季附加费收费项目系统内基本上有两种， 超大附加费，以及超长超重附加费，此数组主要存储这两个费用。
         */
        // region busy_season_price 旺季附加费附加费用
        DB::table('channels_config')->where('key', 'US_USPS')->update([
            'busy_season_price' => json_encode([
                'large' => 0,
                'long_weight' => 0,
            ])
        ]);
        DB::table('channels_config')->where('key', 'DHL_EC_EXP')->update([
            'busy_season_price' => json_encode([
                'calculate_type' => 'weight_stage',
                'stages' => [
                    '1-8' => [
                        '0-450)' => 0.62
                    ],
                    'remote' => [
                        '0-450)' => 0.67
                    ]
                ]
            ])
        ]);
        DB::table('channels_config')->where('key', 'DHL_EC_EXP_PLUS')->update([
            'busy_season_price' => json_encode([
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
            ])
        ]);
        DB::table('channels_config')->where('key', 'DHL_EC_MAX')->update([
            'busy_season_price' => json_encode([
                'calculate_type' => 'weight_stage',
                'stages' => [
                    '1-8' => [
                        '0-1350)' => 0.62,
                        '1350-4500)' => 0.77,
                        '4500-11250)' => 1.07
                    ],
                ]
            ])
        ]);
        DB::table('channels_config')->where('key', 'DHL_PACKET_INT_PKY')->update([
            'busy_season_price' => json_encode([
                'large'       => 0,
                'long_weight' => 0,
            ])
        ]);
        DB::table('channels_config')->where('key', 'DHL_PARCEL_INT_DIRECT_PLT')->update([
            'busy_season_price' => json_encode([
                'large'       => 0,
                'long_weight' => 0,
            ])
        ]);
        DB::table('channels_config')->where('key', 'DHL_PARCEL_INT_STANDARD_PLY')->update([
            'busy_season_price' => json_encode([
                'large'       => 0,
                'long_weight' => 0,
            ])
        ]);
        DB::table('channels_config')->where('key', 'E-PAQ-PLUS')->update([
            'busy_season_price' => json_encode([
                'large'       => 0,
                'long_weight' => 0,
            ])
        ]);
        DB::table('channels_config')->where('key', 'E-PAQ-SELECT')->update([
            'busy_season_price' => json_encode([
                'large'       => 0,
                'long_weight' => 0,
            ])
        ]);
        DB::table('channels_config')->where('key', 'E-PAQ-STANDARD')->update([
            'busy_season_price' => json_encode([
                'large'       => 0,
                'long_weight' => 0,
            ])
        ]);
        DB::table('channels_config')->where('key', 'FedEx_GRD')->update([
            'busy_season_price' => json_encode([
                'calculate_type' => 'over_price',
                'stages' => [
                    [
                        '>=' => '2024-09-30 00:00:00',
                        '<' => '2024-11-25 00:00:00',
                        'large' => 99.71,  //超大旺季附加费
                        'long_weight' => 9.15, //超长超重旺季附加费
                    ],
                    [
                        '>=' => '2024-11-25 00:00:00',
                        '<' => '2024-12-30 00:00:00',
                        'large' => 118,  //超大旺季附加费
                        'long_weight' => 11.8, //超长超重旺季附加费
                    ],
                    [
                        '>=' => '2024-12-30 00:00:00',
                        '<' => '2025-01-20 00:00:00',
                        'large' => 99.71,  //超大旺季附加费
                        'long_weight' => 9.15, //超长超重旺季附加费
                    ],
                ],
                'large' => 99.71,
                'long_weight' => 9.15,
            ])
        ]);
        DB::table('channels_config')->where('key', 'FedEx_GRD_LARGE')->update([
            'busy_season_price' => json_encode([
                'calculate_type' => 'over_price',
                'large' => 65,
                'long_weight' => 6,
            ])
        ]);
        DB::table('channels_config')->where('key', 'PAC_SS')->update([
            'busy_season_price' => json_encode([
                'large'       => 0,
                'long_weight' => 0,
            ])
        ]);
        DB::table('channels_config')->where('key', 'POST_CAD')->update([
            'busy_season_price' => json_encode([
                'large'       => 0,
                'long_weight' => 0,
            ])
        ]);
        DB::table('channels_config')->where('key', 'UNIUNI')->update([
            'busy_season_price' => json_encode([
                'large' => 0,
                'long_weight' => 0,
            ])
        ]);
        DB::table('channels_config')->where('key', 'UPS_2_DAY_AIR')->update([
            'busy_season_price' => json_encode([
                'large'       => 0,
                'long_weight' => 0,
            ])
        ]);
        DB::table('channels_config')->where('key', 'UPS_CAD_GRD')->update([
            'busy_season_price' => json_encode([
                'large'       => 0,
                'long_weight' => 0,
            ])
        ]);
        DB::table('channels_config')->where('key', 'UPS_GRD')->update([
            'busy_season_price' => json_encode([
                'calculate_type' => 'over_price',
                'stages' => [
                    [
                        '>=' => '2024-09-30 00:00:00',
                        '<' => '2024-11-25 00:00:00',
                        'large' => 100,
                        'long_weight' => 9.15,
                    ],
                    [
                        '>=' => '2024-11-25 00:00:00',
                        '<' => '2024-12-30 00:00:00',
                        'large' => 117,
                        'long_weight' => 11.74,
                    ],
                    [
                        '>=' => '2024-12-30 00:00:00',
                        '<' => '2025-01-20 00:00:00',
                        'large' => 100,
                        'long_weight' => 9.15,
                    ],
                ],
                'large' => 100,
                'long_weight' => 9.15,
            ])
        ]);
        DB::table('channels_config')->where('key', 'UPS_Mail_Innovations_Return')->update([
            'busy_season_price' => json_encode([
                'large'       => 0,
                'long_weight' => 0,
            ])
        ]);
        DB::table('channels_config')->where('key', 'USPS_FC_PACKAGE')->update([
            'busy_season_price' => json_encode([
                'large'       => 0,
                'long_weight' => 0,
            ])
        ]);
        DB::table('channels_config')->where('key', 'USPS_PM')->update([
            'busy_season_price' => json_encode([
                'large'       => 0,
                'long_weight' => 0,
            ])
        ]);
        DB::table('channels_config')->where('key', 'USPS_PM_FR_LB')->update([
            'busy_season_price' => json_encode([
                'large'       => 0,
                'long_weight' => 0,
            ])
        ]);
        DB::table('channels_config')->where('key', 'ZIPTO_EXP')->update([
            'busy_season_price' => json_encode([
                'calculate_type' => 'weight_stage',
                'stages' => [
                    '1-8' => [
                        '0-450)' => 0.45
                    ],
                ]
            ])
        ]);
        DB::table('channels_config')->where('key', 'ZIPTO_EXP_PLUS')->update([
            'busy_season_price' => json_encode([
                'calculate_type' => 'weight_stage',
                'stages' => [
                    '1-8' => [
                        '0-1350)' => 0.45,
                        '1350-4500)' => 0.55,
                        '4500-11250)' => 0.85
                    ],
                ]
            ])
        ]);
        DB::table('channels_config')->where('key', 'ZIPTO_EXP_PLUS_SP')->update([
            'busy_season_price' => json_encode([
                'large'       => 0,
                'long_weight' => 0,
            ])
        ]);
        DB::table('channels_config')->where('key', 'ZIPTO_HD_LTL')->update([
            'busy_season_price' => json_encode([
                'large'       => 0,
                'long_weight' => 0,
            ])
        ]);
        DB::table('channels_config')->where('key', 'ZIPTO_LTWT')->update([
            'busy_season_price' => json_encode([
                'large'       => 0,
                'long_weight' => 0,
            ])
        ]);
        DB::table('channels_config')->where('key', 'ZIPTO_PS')->update([
            'busy_season_price' => json_encode([
                'large'       => 0,
                'long_weight' => 0,
            ])
        ]);
        DB::table('channels_config')->where('key', 'ZIPTO_USPS')->update([
            'busy_season_price' => json_encode([
                'large'       => 0,
                'long_weight' => 0,
            ])
        ]);
        // endregion

        /**
         * charge_service
         * 渠道服务费
         * 现在只有 ZIPTO_HD_LTL 渠道收取，其他渠道都不收取
         */
        // region charge_service 渠道服务费
        DB::table('channels_config')->where('key', 'ZIPTO_HD_LTL')->update([
            'charge_service' => json_encode([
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
            ])
        ]);
        // endregion

        /**
         * sigcon_price
         * 签收费
         * 签收费之前是在 api_params 字段内，现在单独剥离出来，单独创建一个字段来存储
         * 这里注意将签收费剥离出来之后，同步更新去除掉 api_params 字段内的签收费
         */
        // region sigcon_price 签收费
        DB::table('channels_config')->where('key', 'DHL_EC_EXP')->update([
            'sigcon_price' => 3.25
        ]);
        DB::table('channels_config')->where('key', 'DHL_EC_EXP')->update([
            'api_params' => json_encode(json_decode(
                '{"requiredMeta": ["service"], "orderedProduct": "EXP"}'
            ))
        ]);
        DB::table('channels_config')->where('key', 'DHL_EC_EXP')->update([
            'enabled_parameters' => json_encode([
                "api_params",
                "dimension_limit_unit",
                "label_watermark_params",
                "longest_side",
                "price_table",
                "price_table_weight_unit",
                "remote_extra_price",
                "remote_extra_table",
                "second_long_side",
                "third_long_side",
                "tracking_url",
                "use_warehouse_zone",
                "volume_equation",
                "volume_limit",
                "weight_limit",
                "weight_limit_unit",
                "zone_table",
                "can_transform_package",
                "is_dhl",
                "is_auto_get_label",
                "is_resize_when_get_label_image",
                "tracking_query_company",
                "is_set_bill_third_party_in_api",
                "is_support_return_order",
                "is_user_defined",
                "can_edit_order_manually",
                "can_sort_with_other_channel",
                "is_osm_channel",
                "need_compliance",
                "calc_fuel_surcharge_separate",
                "can_cancel_confirm",
                "international_channel",
                "domestic_channel",
                "use_price_unit",
                "remote_extra_price_type",
                "remote_zone_table",
                "remote_filter_method",
                "label_image_params",
                "sigcon_price"
            ]),
        ]);

        DB::table('channels_config')->where('key', 'DHL_EC_EXP_PLUS')->update([
            'sigcon_price' => 3.25
        ]);
        DB::table('channels_config')->where('key', 'DHL_EC_EXP_PLUS')->update([
            'api_params' => json_encode(json_decode(
                '{"requiredMeta": ["service"], "orderedProduct": "EXP"}'
            ))
        ]);
        DB::table('channels_config')->where('key', 'DHL_EC_EXP_PLUS')->update([
            'enabled_parameters' => json_encode([
                "api_params",
                "dimension_limit_unit",
                "label_watermark_params",
                "longest_side",
                "price_table",
                "price_table_weight_unit",
                "remote_extra_price",
                "remote_extra_table",
                "second_long_side",
                "third_long_side",
                "tracking_url",
                "use_warehouse_zone",
                "vol_weight_parameter",
                "volume_equation",
                "volume_limit",
                "weight_limit",
                "weight_limit_unit",
                "zone_table",
                "can_transform_package",
                "is_dhl",
                "is_auto_get_label",
                "is_resize_when_get_label_image",
                "tracking_query_company",
                "is_set_bill_third_party_in_api",
                "is_support_return_order",
                "is_user_defined",
                "can_edit_order_manually",
                "can_sort_with_other_channel",
                "is_osm_channel",
                "need_compliance",
                "calc_fuel_surcharge_separate",
                "can_cancel_confirm",
                "international_channel",
                "domestic_channel",
                "use_price_unit",
                "remote_extra_price_type",
                "remote_zone_table",
                "remote_filter_method",
                "label_image_params",
                "sigcon_price"
            ]),
        ]);

        DB::table('channels_config')->where('key', 'DHL_EC_MAX')->update([
            'sigcon_price' => 3.25
        ]);
        DB::table('channels_config')->where('key', 'DHL_EC_MAX')->update([
            'api_params' => json_encode(json_decode(
                '{"requiredMeta": ["service"], "orderedProduct": "MAX"}'
            ))
        ]);
        DB::table('channels_config')->where('key', 'DHL_EC_MAX')->update([
            'enabled_parameters' => json_encode([
                "api_params",
                "dimension_limit_unit",
                "label_watermark_params",
                "longest_side",
                "price_table",
                "price_table_weight_unit",
                "remote_extra_price",
                "remote_extra_table",
                "second_long_side",
                "third_long_side",
                "tracking_url",
                "use_remote_zone",
                "use_warehouse_zone",
                "vol_weight_parameter",
                "volume_equation",
                "volume_limit",
                "weight_limit",
                "weight_limit_unit",
                "zone_table",
                "can_transform_package",
                "is_dhl",
                "is_auto_get_label",
                "is_resize_when_get_label_image",
                "tracking_query_company",
                "is_set_bill_third_party_in_api",
                "is_support_return_order",
                "is_user_defined",
                "can_edit_order_manually",
                "can_sort_with_other_channel",
                "is_osm_channel",
                "need_compliance",
                "calc_fuel_surcharge_separate",
                "can_cancel_confirm",
                "international_channel",
                "domestic_channel",
                "use_price_unit",
                "remote_extra_price_type",
                "remote_zone_table",
                "remote_filter_method",
                "label_image_params",
                "sigcon_price"
            ]),
        ]);

        DB::table('channels_config')->where('key', 'FedEx_GRD')->update([
            'sigcon_price' => 6
        ]);
        DB::table('channels_config')->where('key', 'FedEx_GRD')->update([
            'api_params' => json_encode(json_decode(
                '{"switch": [{"api": {"0": "ck1_fedex", "100": "fedex"}, "rule": "percent", "class": ["App\\BulkOutboundOrder", "App\\OutboundOrder"], "users": ["*"]}], "Service": {"Code": "ULC"}, "requiredMeta": ["service"]}'
            ))
        ]);
        DB::table('channels_config')->where('key', 'FedEx_GRD')->update([
            'enabled_parameters' => json_encode([
                "api_params",
                "dimension_equation",
                "dimension_limit",
                "dimension_limit_unit",
                "disabled",
                "height_limit",
                "label_watermark_params",
                "length_limit",
                "price_table",
                "price_table_weight_unit",
                "remote_extra_price",
                "remote_extra_table",
                "tracking_url",
                "use_remote_zone",
                "use_warehouse_zone",
                "vol_weight_parameter",
                "weight_limit",
                "weight_limit_unit",
                "width_limit",
                "zone_table",
                "can_transform_package",
                "is_dhl",
                "is_auto_get_label",
                "is_resize_when_get_label_image",
                "tracking_query_company",
                "is_set_bill_third_party_in_api",
                "is_support_return_order",
                "is_user_defined",
                "can_edit_order_manually",
                "can_sort_with_other_channel",
                "is_osm_channel",
                "need_compliance",
                "calc_fuel_surcharge_separate",
                "can_cancel_confirm",
                "international_channel",
                "domestic_channel",
                "use_price_unit",
                "remote_extra_price_type",
                "remote_zone_table",
                "remote_filter_method",
                "volume_equation",
                "volume_limit",
                "label_image_params",
                "sigcon_price"
            ]),
        ]);

        DB::table('channels_config')->where('key', 'FedEx_GRD_LARGE')->update([
            'sigcon_price' => 5
        ]);
        DB::table('channels_config')->where('key', 'FedEx_GRD_LARGE')->update([
            'api_params' => json_encode(json_decode(
                '{"switch": [], "Service": {"Code": "ULC"}, "requiredMeta": ["service"]}'
            ))
        ]);
        DB::table('channels_config')->where('key', 'FedEx_GRD_LARGE')->update([
            'enabled_parameters' => json_encode([
                "api_params",
                "dimension_equation",
                "dimension_limit",
                "dimension_limit_unit",
                "height_limit",
                "label_watermark_params",
                "length_limit",
                "price_table",
                "price_table_weight_unit",
                "remote_extra_price",
                "remote_extra_table",
                "tracking_url",
                "use_remote_zone",
                "use_warehouse_zone",
                "vol_weight_parameter",
                "weight_limit",
                "weight_limit_unit",
                "width_limit",
                "zone_table",
                "can_transform_package",
                "is_dhl",
                "is_auto_get_label",
                "is_resize_when_get_label_image",
                "tracking_query_company",
                "is_set_bill_third_party_in_api",
                "is_support_return_order",
                "is_user_defined",
                "can_edit_order_manually",
                "can_sort_with_other_channel",
                "is_osm_channel",
                "need_compliance",
                "calc_fuel_surcharge_separate",
                "can_cancel_confirm",
                "international_channel",
                "domestic_channel",
                "use_price_unit",
                "remote_extra_price_type",
                "remote_zone_table",
                "remote_filter_method",
                "volume_equation",
                "volume_limit",
                "label_image_params",
                "sigcon_price"
            ]),
        ]);

        DB::table('channels_config')->where('key', 'POST_CAD')->update([
            'sigcon_price' => 3.5
        ]);
        DB::table('channels_config')->where('key', 'POST_CAD')->update([
            'api_params' => json_encode(json_decode(
                '{"Service": {"Code": "03", "ReturnLabelType": "RETURN_ORDER"}}'
            ))
        ]);
        DB::table('channels_config')->where('key', 'POST_CAD')->update([
            'enabled_parameters' => json_encode([
                "api_params",
                "dimension_equation",
                "dimension_limit",
                "dimension_limit_unit",
                "domestic_channel",
                "label_watermark_params",
                "length_limit",
                "outbound_channel",
                "price_table",
                "price_table_weight_unit",
                "remote_extra_price",
                "remote_extra_table",
                "return_channel",
                "use_warehouse_zone",
                "vol_weight_parameter",
                "weight_limit",
                "weight_limit_unit",
                "zone_table",
                "can_transform_package",
                "is_dhl",
                "is_auto_get_label",
                "is_resize_when_get_label_image",
                "tracking_query_company",
                "is_set_bill_third_party_in_api",
                "is_support_return_order",
                "is_user_defined",
                "can_edit_order_manually",
                "can_sort_with_other_channel",
                "is_osm_channel",
                "need_compliance",
                "calc_fuel_surcharge_separate",
                "can_cancel_confirm",
                "international_channel",
                "use_price_unit",
                "remote_extra_price_type",
                "remote_zone_table",
                "remote_filter_method",
                "volume_equation",
                "volume_limit",
                "label_image_params",
                "sigcon_price"
            ]),
        ]);

        DB::table('channels_config')->where('key', 'UPS_2_DAY_AIR')->update([
            'sigcon_price' => 6
        ]);
        DB::table('channels_config')->where('key', 'UPS_2_DAY_AIR')->update([
            'api_params' => json_encode(json_decode(
                '{"Service": {"Code": "02"}, "requiredMeta": ["service"]}'
            ))
        ]);
        DB::table('channels_config')->where('key', 'UPS_2_DAY_AIR')->update([
            'enabled_parameters' => json_encode([
                "api_params",
                "disabled",
                "label_image_params",
                "label_watermark_params",
                "outbound_channel",
                "price_table",
                "price_table_weight_unit",
                "remote_extra_price",
                "remote_extra_table",
                "return_channel",
                "tracking_url",
                "use_warehouse_zone",
                "vol_weight_parameter",
                "weight_limit",
                "weight_limit_unit",
                "zone_table",
                "can_transform_package",
                "is_dhl",
                "is_auto_get_label",
                "is_resize_when_get_label_image",
                "tracking_query_company",
                "is_set_bill_third_party_in_api",
                "is_support_return_order",
                "is_user_defined",
                "can_edit_order_manually",
                "can_sort_with_other_channel",
                "is_osm_channel",
                "need_compliance",
                "calc_fuel_surcharge_separate",
                "can_cancel_confirm",
                "international_channel",
                "domestic_channel",
                "use_price_unit",
                "remote_extra_price_type",
                "remote_zone_table",
                "remote_filter_method",
                "volume_equation",
                "volume_limit",
                "sigcon_price"
            ]),
        ]);

        DB::table('channels_config')->where('key', 'UPS_CAD_GRD')->update([
            'sigcon_price' => 5
        ]);
        DB::table('channels_config')->where('key', 'UPS_CAD_GRD')->update([
            'api_params' => json_encode(json_decode(
                '{"Service": {"Code": "11", "ReturnLabelType": "RETURN_ORDER"}, "sigconPrice": 5}'
            ))
        ]);
        DB::table('channels_config')->where('key', 'UPS_CAD_GRD')->update([
            'enabled_parameters' => json_encode([
                "api_params",
                "dimension_equation",
                "dimension_limit",
                "dimension_limit_unit",
                "label_image_params",
                "label_watermark_params",
                "length_limit",
                "outbound_channel",
                "price_table",
                "price_table_weight_unit",
                "remote_extra_price",
                "remote_extra_table",
                "remote_filter_method",
                "remote_zone_table",
                "return_channel",
                "use_remote_zone",
                "use_warehouse_zone",
                "vol_weight_parameter",
                "weight_limit",
                "weight_limit_unit",
                "zone_table",
                "can_transform_package",
                "is_dhl",
                "is_auto_get_label",
                "is_resize_when_get_label_image",
                "tracking_query_company",
                "is_set_bill_third_party_in_api",
                "is_support_return_order",
                "is_user_defined",
                "can_edit_order_manually",
                "can_sort_with_other_channel",
                "is_osm_channel",
                "need_compliance",
                "calc_fuel_surcharge_separate",
                "can_cancel_confirm",
                "international_channel",
                "domestic_channel",
                "use_price_unit",
                "remote_extra_price_type",
                "volume_equation",
                "volume_limit",
                "sigcon_price"
            ]),
        ]);

        DB::table('channels_config')->where('key', 'UPS_GRD')->update([
            'sigcon_price' => 6.5
        ]);
        DB::table('channels_config')->where('key', 'UPS_GRD')->update([
            'api_params' => json_encode(json_decode(
                '{"Service": {"Code": "03", "ReturnLabelType": "RETURN_ORDER"}, "requiredMeta": ["service"]}'
            ))
        ]);
        DB::table('channels_config')->where('key', 'UPS_GRD')->update([
            'enabled_parameters' => json_encode([
                "api_params",
                "label_image_params",
                "label_watermark_params",
                "outbound_channel",
                "price_table",
                "price_table_weight_unit",
                "remote_extra_price",
                "remote_extra_table",
                "return_channel",
                "tracking_url",
                "use_warehouse_zone",
                "vol_weight_parameter",
                "weight_limit",
                "weight_limit_unit",
                "zone_table",
                "can_transform_package",
                "is_dhl",
                "is_auto_get_label",
                "is_resize_when_get_label_image",
                "tracking_query_company",
                "is_set_bill_third_party_in_api",
                "is_support_return_order",
                "is_user_defined",
                "can_edit_order_manually",
                "can_sort_with_other_channel",
                "is_osm_channel",
                "need_compliance",
                "calc_fuel_surcharge_separate",
                "can_cancel_confirm",
                "international_channel",
                "domestic_channel",
                "use_price_unit",
                "remote_extra_price_type",
                "remote_zone_table",
                "remote_filter_method",
                "volume_equation",
                "volume_limit",
                "sigcon_price"
            ]),
        ]);
        // endregion

        /**
         * charge_packing
         * 固定包材费用
         * 现在只有 ZIPTO_HD_LTL 渠道在使用，其他渠道应该设置为 null，
         */
        // region charge_packing 固定包材费用
        DB::table('channels_config')->where('key', 'ZIPTO_HD_LTL')->update([
            'charge_packing' => 15
        ]);
        // endregion

        /**
         * province_extra_price
         * 特定发件或收件省/州附加运费
         * 现在只有 ZIPTO_HD_LTL 渠道在使用，其他渠道应该设置为 null，
         */
        // region province_extra_price 特定发件或收件省/州附加运费
        DB::table('channels_config')->where('key', 'ZIPTO_HD_LTL')->update([
            'province_extra_price' => json_encode([
                'shipTo' => [
                    'CA' => 18,
                ],
                'shipFrom' => [
                    'CA' => 18,
                ]
            ])
        ]);
        // endregion

        /**
         * residential_extra_time
         * 旺季住宅地址收费时间段
         * 系统内渠道有设置旺季住宅地址收费时间段的都有具体日期。
         */
        // region residential_extra_time 旺季住宅地址收费时间段
        DB::table('channels_config')->where('key', 'ZIPTO_HD_LTL')->update([
            'residential_extra_time' => json_encode([
                'start_at' => '2022-10-31',
                'end_at'   => '2023-01-15',
            ])
        ]);
        DB::table('channels_config')->where('key', 'DHL_EC_EXP')->update([
            'residential_extra_time' => json_encode([
                'start_at' => '2022-10-31',
                'end_at'   => '2023-01-15',
            ])
        ]);
        DB::table('channels_config')->where('key', 'DHL_EC_EXP_PLUS')->update([
            'residential_extra_time' => json_encode([
                'start_at' => '2022-10-31',
                'end_at'   => '2023-01-15',
            ])
        ]);
        DB::table('channels_config')->where('key', 'DHL_EC_MAX')->update([
            'residential_extra_time' => json_encode([
                'start_at' => '2022-10-31',
                'end_at'   => '2023-01-15',
            ])
        ]);
        DB::table('channels_config')->where('key', 'DHL_PACKET_INT_PKY')->update([
            'residential_extra_time' => json_encode([
                'start_at' => '2022-10-31',
                'end_at'   => '2023-01-15',
            ])
        ]);
        DB::table('channels_config')->where('key', 'DHL_PARCEL_INT_DIRECT_PLT')->update([
            'residential_extra_time' => json_encode([
                'start_at' => '2022-10-31',
                'end_at'   => '2023-01-15',
            ])
        ]);
        DB::table('channels_config')->where('key', 'DHL_PARCEL_INT_STANDARD_PLY')->update([
            'residential_extra_time' => json_encode([
                'start_at' => '2022-10-31',
                'end_at'   => '2023-01-15',
            ])
        ]);
        DB::table('channels_config')->where('key', 'E-PAQ-PLUS')->update([
            'residential_extra_time' => json_encode([
                'start_at' => '2022-10-31',
                'end_at'   => '2023-01-15',
            ])
        ]);
        DB::table('channels_config')->where('key', 'E-PAQ-SELECT')->update([
            'residential_extra_time' => json_encode([
                'start_at' => '2022-10-31',
                'end_at'   => '2023-01-15',
            ])
        ]);
        DB::table('channels_config')->where('key', 'E-PAQ-STANDARD')->update([
            'residential_extra_time' => json_encode([
                'start_at' => '2022-10-31',
                'end_at'   => '2023-01-15',
            ])
        ]);
        DB::table('channels_config')->where('key', 'FedEx_GRD')->update([
            'residential_extra_time' => json_encode([
                'start_at' => '2022-10-31',
                'end_at'   => '2023-01-15',
            ])
        ]);
        DB::table('channels_config')->where('key', 'FedEx_GRD_LARGE')->update([
            'residential_extra_time' => json_encode([
                'start_at' => '2022-10-31',
                'end_at'   => '2023-01-15',
            ])
        ]);
        DB::table('channels_config')->where('key', 'PAC_SS')->update([
            'residential_extra_time' => json_encode([
                'start_at' => '2022-10-31',
                'end_at'   => '2023-01-15',
            ])
        ]);
        DB::table('channels_config')->where('key', 'POST_CAD')->update([
            'residential_extra_time' => json_encode([
                'start_at' => '2022-10-31',
                'end_at'   => '2023-01-15',
            ])
        ]);
        DB::table('channels_config')->where('key', 'UNIUNI')->update([
            'residential_extra_time' => json_encode([
                'start_at' => '2022-10-31',
                'end_at' => '2023-01-15',
            ])
        ]);
        DB::table('channels_config')->where('key', 'UPS_2_DAY_AIR')->update([
            'residential_extra_time' => json_encode([
                'start_at' => '2022-10-31',
                'end_at'   => '2023-01-15',
            ])
        ]);
        DB::table('channels_config')->where('key', 'UPS_CAD_GRD')->update([
            'residential_extra_time' => json_encode([
                'start_at' => '2022-10-31',
                'end_at'   => '2023-01-15',
            ])
        ]);
        DB::table('channels_config')->where('key', 'UPS_GRD')->update([
            'residential_extra_time' => json_encode([
                'start_at' => '2022-10-31',
                'end_at' => '2023-01-15',
            ])
        ]);
        DB::table('channels_config')->where('key', 'UPS_Mail_Innovations_Return')->update([
            'residential_extra_time' => json_encode([
                'start_at' => '2022-10-31',
                'end_at'   => '2023-01-15',
            ])
        ]);
        DB::table('channels_config')->where('key', 'USPS_FC_PACKAGE')->update([
            'residential_extra_time' => json_encode([
                'start_at' => '2022-10-31',
                'end_at'   => '2023-01-15',
            ])
        ]);
        DB::table('channels_config')->where('key', 'USPS_PM')->update([
            'residential_extra_time' => json_encode([
                'start_at' => '2022-10-31',
                'end_at'   => '2023-01-15',
            ])
        ]);
        DB::table('channels_config')->where('key', 'USPS_PM_FR_LB')->update([
            'residential_extra_time' => json_encode([
                'start_at' => '2022-10-31',
                'end_at'   => '2023-01-15',
            ])
        ]);
        DB::table('channels_config')->where('key', 'ZIPTO_EXP')->update([
            'residential_extra_time' => json_encode([
                'start_at' => '2022-10-31',
                'end_at'   => '2023-01-15',
            ])
        ]);
        DB::table('channels_config')->where('key', 'ZIPTO_EXP_PLUS')->update([
            'residential_extra_time' => json_encode([
                'start_at' => '2022-10-31',
                'end_at'   => '2023-01-15',
            ])
        ]);
        DB::table('channels_config')->where('key', 'ZIPTO_EXP_PLUS_SP')->update([
            'residential_extra_time' => json_encode([
                'start_at' => '2022-10-31',
                'end_at'   => '2023-01-15',
            ])
        ]);
        DB::table('channels_config')->where('key', 'ZIPTO_LTWT')->update([
            'residential_extra_time' => json_encode([
                'start_at' => '2022-10-31',
                'end_at'   => '2023-01-15',
            ])
        ]);
        DB::table('channels_config')->where('key', 'ZIPTO_PS')->update([
            'residential_extra_time' => json_encode([
                'start_at' => '2022-10-31',
                'end_at'   => '2023-01-15',
            ])
        ]);
        DB::table('channels_config')->where('key', 'ZIPTO_USPS')->update([
            'residential_extra_time' => json_encode([
                'start_at' => '2022-10-31',
                'end_at'   => '2023-01-15',
            ])
        ]);
        // endregion

        /**
         * over_extra_price_and_rules
         * 渠道附加费相关收取规则和收取价格
         */
        // region over_extra_price_and_rules 渠道附加费相关收取规则和收取价格
        DB::table('channels_config')->where('key', 'UPS_CAD_GRD')->update([
            'over_extra_price_and_rules' => json_encode([
                'over_long_price'   => 20,
                'over_weight_price' => 22,
                'over_large_price'  => 125,
                'over_long_rule'    => ['or' => [['and' => ['Length >= 121','Length <= 243']], 'Width > 76']],
                'over_weight_rule'  => ['or' => ['Length > 243', 'Weight > 22500',['and' => ['Length+(Width+Height)*2 > 330','Length+(Width+Height)*2 <= 419']]]],
                'over_large_rule'   => ['or' => ['Length > 243', ['and' => ['Length+(Width+Height)*2 > 330','Length+(Width+Height)*2 <= 419']]]],
                'over_large_weight' => 41000,
            ])
        ]);
        DB::table('channels_config')->where('key', 'UNIUNI')->update([
            'over_extra_price_and_rules' => json_encode([
                'over_long_price'           => 15,
                'over_weight_price'         => 0,
                'over_large_price'          => 30,
                'over_long_rule'            => ['Length > 50'],
                'over_long_overlay_charge'  => true,
                'over_weight_rule'          => [],
                'over_large_rule'           => ['Length * Width * Height > 27000'],
                'over_large_overlay_charge' => true,
            ])
        ]);
        DB::table('channels_config')->where('key', 'FedEx_GRD')->update([
            'over_extra_price_and_rules' => json_encode([
                'over_long_price'   => 16.5,
                'over_weight_price' => 20,
                'over_large_price'  => 100,
                'over_long_rule'    => ['or' => [['and' => ['Length >= 121','Length <= 243']], 'Width > 76',['and' => ['Length+(Width+Height)*2 >= 266','Length+(Width+Height)*2 <= 330']]]],
                'over_weight_rule'  => ['or' => ['Length > 243', 'Weight > 22500',['and' => ['Length+(Width+Height)*2 > 330','Length+(Width+Height)*2 <= 407']]]],
                'over_large_rule'   => ['or' => ['Length > 243', ['and' => ['Length+(Width+Height)*2 > 330','Length+(Width+Height)*2 <= 407']]]],
                'over_large_weight' => 40500,
            ])
        ]);
        DB::table('channels_config')->where('key', 'FedEx_GRD_LARGE')->update([
            'over_extra_price_and_rules' => json_encode([
                'over_long_price'   => [
                    'range' => [
                        '2-4' => 6,
                        '5-6' => 6.5,
                        '7-8' => 7
                    ],
                    'params' => 'shipping_zone'
                ],
                'over_weight_price' => [
                    'range' => [
                        '2-4' => 8.5,
                        '5-6' => 9,
                        '7-8' => 9.5
                    ],
                    'params' => 'shipping_zone'
                ],
                'over_large_price'  => [
                    'range' => [
                        '2-4' => 75,
                        '5-6' => 85,
                        '7-8' => 90
                    ],
                    'params' => 'shipping_zone'
                ],
                'over_long_rule'    => ['or' => [['and' => ['Length >= 121','Length <= 243']], 'Width > 76',['and' => ['Length+(Width+Height)*2 >= 266','Length+(Width+Height)*2 <= 330']]]],
                'over_weight_rule'  => ['or' => ['Length > 243', 'Weight > 22500',['and' => ['Length+(Width+Height)*2 > 330','Length+(Width+Height)*2 <= 407']]]],
                'over_large_rule'   => ['or' => ['Length > 243', ['and' => ['Length+(Width+Height)*2 > 330','Length+(Width+Height)*2 <= 407']]]],
                'over_large_weight' => 40500,
                'over_long_weight' => 18450,
            ])
        ]);
        DB::table('channels_config')->where('key', 'POST_CAD')->update([
            'over_extra_price_and_rules' => json_encode([
                'over_long_price'   => 28,
                'over_weight_price' => 0,
                'over_large_price'  => 0,
                'over_long_rule'    => ['or' => ['Length > 100','Width > 100','Height > 100']],
                'over_weight_rule'  => [],
                'over_large_rule'   => [],
            ])
        ]);
        DB::table('channels_config')->where('key', 'UPS_2_DAY_AIR')->update([
            'over_extra_price_and_rules' => json_encode([
                'over_long_price'   => 18,
                'over_weight_price' => 22.5,
                'over_large_price'  => 95,
                'over_long_rule'    => ['or' => [['and' => ['Length >= 121','Length <= 243']], 'Width > 76',['and' => ['Length+(Width+Height)*2 >= 266','Length+(Width+Height)*2 <= 330']]]],
                'over_weight_rule'  => ['or' => ['Length > 243', 'Weight > 22500',['and' => ['Length+(Width+Height)*2 > 330','Length+(Width+Height)*2 <= 407']]]],
                'over_large_rule'   => ['or' => ['Length > 243', ['and' => ['Length+(Width+Height)*2 > 330','Length+(Width+Height)*2 <= 407']]]],
                'over_large_weight' => 40500,
            ])
        ]);
        DB::table('channels_config')->where('key', 'UPS_GRD')->update([
            'over_extra_price_and_rules' => json_encode([
                'over_long_price'   => 14,
                'over_weight_price' => 19,
                'over_large_price'  => 91,
                'over_long_rule'    => ['or' => [['and' => ['Length >= 121','Length <= 243']], 'Width > 76',['and' => ['Length+(Width+Height)*2 >= 266','Length+(Width+Height)*2 <= 330']]]],
                'over_weight_rule'  => ['or' => ['Length > 243', 'Weight > 22500',['and' => ['Length+(Width+Height)*2 > 330','Length+(Width+Height)*2 <= 419']]]],
                'over_large_rule'   => ['or' => ['Length > 243', ['and' => ['Length+(Width+Height)*2 > 330','Length+(Width+Height)*2 <= 419']]]],
                'over_large_weight' => 40500,
            ])
        ]);
        DB::table('channels_config')->where('key', 'UPS_Mail_Innovations_Return')->update([
            'over_extra_price_and_rules' => json_encode([
                'over_long_price'   => ['range' => ['(50-70' => 5,'(70-INF' => 15], 'params' => ['or' => ['Length','Width','Height']]],
                'over_weight_price' => 0,
                'over_large_price'  => 0,
                'over_long_rule'    => ['or' => ['Length > 50','Width > 50','Height >50']],
                'over_weight_rule'  => [],
                'over_large_rule'   => [],
            ])
        ]);
        DB::table('channels_config')->where('key', 'ZIPTO_EXP')->update([
            'over_extra_price_and_rules' => json_encode([
                'over_long_price'   => 0,
                'over_weight_price' => 0,
                'over_large_price'  => 0,
                'over_long_rule'    => [],
                'over_weight_rule'  => [],
                'over_large_rule'   => [],
            ])
        ]);
        // endregion

        DB::table('channels_config')->where('key', 'UPS_GRD')->update([
            'extra_params' => json_encode([
                'return_addition_price' => 1.5
            ])
        ]);
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('channels_config', function (Blueprint $table) {
            $table->dropColumn('lowest_price');
            $table->dropColumn('busy_season_time_slot');
            $table->dropColumn('busy_season_price');
            $table->dropColumn('charge_service');
            $table->dropColumn('sigcon_price');
            $table->dropColumn('charge_packing');
            $table->dropColumn('province_extra_price');
            $table->dropColumn('residential_extra_time');
            $table->dropColumn('over_extra_price_and_rules');
        });
    }
};
// @codingStandardsIgnoreEnd
