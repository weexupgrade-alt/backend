<?php

use App\ChannelsConfig;
use App\WxUser;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(ChannelsConfig::class, function (Faker $faker) {
    return [
        'key' => $faker->word(),
        'name' => $faker->word(),
        'english_name' => $faker->word,
        'chinese_name' => $faker->word,
        'api' => $faker->word,
        'api_params' => [],
        'extra_params' => [],
        'weight_limit' => $faker->word,
        'length_limit' => $faker->word,
        'width_limit' => $faker->word,
        'height_limit' => $faker->word,
        'longest_side' => $faker->word,
        'second_long_side' => $faker->word,
        'third_long_side' => $faker->word,
        'dimension_equation' => $faker->word,
        'dimension_limit' => $faker->word,
        'vol_weight_parameter' => $faker->randomNumber(),
        'price_table_weight_unit' => $faker->word,
        'price' => $faker->randomFloat(),
        'fule_rate' => $faker->randomFloat(),
        'zone_table' => $faker->word,
        'price_table' => $faker->word,
        'remote_extra_table' => $faker->word,
        'remote_extra_price' => [],
        'use_remote_zone' => $faker->boolean,
        'use_warehouse_zone' => $faker->boolean,
        'outbound_channel' => $faker->boolean,
        'return_channel' => $faker->boolean,
        'disabled' => $faker->boolean,
    ];
});
