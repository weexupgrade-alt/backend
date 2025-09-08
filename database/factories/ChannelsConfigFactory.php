<?php

use App\ChannelsConfig;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(ChannelsConfig::class, function (Faker $faker) {
    return [
        'key' => $faker->unique()->lexify('channel_????'),
        'name' => $faker->company,
        'english_name' => $faker->words(2, true),
        'chinese_name' => $faker->companySuffix,
        'api' => $faker->word,

        // jsonb 默认给空数组，避免类型不符
        'api_params' => [],
        'extra_params' => [],

        // 限制类字段，模拟数字 + 单位
        'weight_limit' => $faker->numberBetween(500, 50000), // 克
        'length_limit' => $faker->numberBetween(5, 200),     // cm
        'width_limit'  => $faker->numberBetween(5, 200),
        'height_limit' => $faker->numberBetween(5, 200),
        'longest_side' => $faker->numberBetween(10, 200),
        'second_long_side' => $faker->numberBetween(5, 200),
        'third_long_side'  => $faker->numberBetween(5, 200),

        'dimension_equation' => 'L+W+H',
        'dimension_limit'    => $faker->numberBetween(50, 600),

        'vol_weight_parameter' => $faker->numberBetween(5000, 6000),
        'price_table_weight_unit' => 'g',

        'price' => $faker->randomFloat(2, 1, 9999),
        'fule_rate' => $faker->randomFloat(3, 0, 0.2), // 燃油费率 0~0.2

        'zone_table' => $faker->word,
        'price_table' => $faker->word,
        'remote_extra_table' => $faker->word,
        'remote_extra_price' => [],

        'use_remote_zone' => $faker->boolean,
        'use_warehouse_zone' => $faker->boolean,
        'outbound_channel' => $faker->boolean,
        'return_channel' => $faker->boolean,
        'disabled' => $faker->boolean,

        'service_charge_rate' => $faker->randomFloat(2, 0, 10),
        'residential_extra_price' => $faker->randomFloat(2, 0, 50),

        'can_transform_package' => $faker->boolean,
        'is_dhl' => false,
        'is_auto_get_label' => false,
        'is_resize_when_get_label_image' => false,
        'is_set_bill_third_party_in_api' => false,
        'is_support_return_order' => false,
        'is_user_defined' => false,
        'can_edit_order_manually' => false,
        'can_sort_with_other_channel' => true,
        'is_osm_channel' => false,
        'need_compliance' => false,
        'calc_fuel_surcharge_separate' => false,
        'can_cancel_confirm' => true,
        'international_channel' => $faker->boolean,
        'domestic_channel' => $faker->boolean,
        'use_price_unit' => false,

        'remote_extra_price_type' => null,
        'remote_zone_table' => 'default',
        'remote_filter_method' => 'single',
        'volume_equation' => 'L*W*H',
        'volume_limit' => null,

        'enabled_parameters' => [],
        'dimension_limit_unit' => 'cm',
        'weight_limit_unit' => 'g',

        'tracking_query_company' => null,
        'label_image_params' => null,
        'label_watermark_params' => null,
    ];
});
