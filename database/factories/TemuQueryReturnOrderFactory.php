<?php

use App\Commodity;
use App\Models\Temu\TemuQueryReturnOrder;
use App\User;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(TemuQueryReturnOrder::class, function (Faker $faker) {
    $user = factory(User::class)->create();

    return [
        'return_order_no' => $faker->numerify('CPR-###-###-#####'),
        'cw_provider_code' => $faker->word(),
        'cw_provider_name' => $faker->word(),
        'cw_custom_code' => $faker->word(),
        'logistics_provider_name' => 'UPS_GRD',
        'platform' => "Temu",
        'user_id' => $user->id,
        'waybill_sn' => $faker->word(),
        'auxiliary_waybill_sn_list' => [],
        'recipient_address' => [],
        'return_goods_list' => [],
        'package_info' => [],
    ];
});
