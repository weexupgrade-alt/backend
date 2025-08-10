<?php

use App\OutboundOrder;
use App\User;
use App\Warehouse;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(OutboundOrder::class, function (Faker $faker) {
    return [
        'orderId' => $faker->word(),
        'tracking_no' => $faker->word(),
        'shipping_channel_key' => 'FedEx_GRD_LARGE',
        'package_type' => null,
        'state' => $faker->randomElement(['draft','waiting_for_sort','sorting','sorted','uncharged','charging', 'finished']),
        'order_type' => 'outbound_order',
        'user_id' => function () {
            return factory(User::class)->create([
                'confirmed_clause' => true,
                'email_verify' => true,
            ])->id;
        },
        'label_fetched' => false,
        'warehouse_id' => function () {
            return factory(Warehouse::class)->create()->id;
        },
        'warehouse_code' => $faker->word(),
        'reference_1' => $faker->word(),
        'reference_2' => $faker->word(),
        'third_part_order_id' => $faker->word(),
        'packing_slip_url' => $faker->word(),
        'bill_of_landing' => $faker->word(),
        'sub_box_type' => $faker->randomElement([1,2,3]),
        'ship_from' => ['key' => 'value'],
        'charged_meta' => [],
        'erp_order_id' => $faker->word(),
    ];
});
