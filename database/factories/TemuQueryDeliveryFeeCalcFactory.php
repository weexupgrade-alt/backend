<?php

use App\Models\Temu\TemuQueryDeliveryFeeCalc;
use App\User;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(TemuQueryDeliveryFeeCalc::class, function (Faker $faker) {
    return [
        'user_id' => factory(User::class)->create()->id,
        'cw_provider_code' => $faker->word(),
        'cw_provider_name' => $faker->word(),
        'cw_custom_code' => $faker->word(),
        'platform' => "Temu",
        'region_code' => 'US',
        'state_name' => 'IL',
        'city_name' => 'Chicago',
        'post_code' => '90036',
        'batch_group_id' => $faker->numerify('CWBA##########################'),
        'batch_order_info_list' => '',
    ];
});
