<?php

use App\ReturnOrder;
use App\User;
use App\Warehouse;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(ReturnOrder::class, function (Faker $faker) {
    $warehouse = factory(Warehouse::class)->create();
    $user = factory(User::class)->create([
        'confirmed_clause' => true,
        'email_verify' => true,
        'default_warehouse' => $warehouse->id,
    ]);
    return [
        'orderId' => "R" . microtime(true),
        'price_table' => null,
        'label_image_url' => null,
        'tracking_no' => $faker->word(),
        'label_fetched' => $faker->boolean(),
        'state' => "finished",
        'shipping_channel_key' => "FedEx_GRD",
        'ref_no' => $faker->word(),
        'package_type' => 'package',
        'remark' => $faker->word(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'dhl_packing_id' => $faker->word(),
        'dhl_packing_request_id' => $faker->word(),
        'dhl_packing_is_closeout' => $faker->boolean(),
        'warehouse_id' => $warehouse->id,
        'source' => 'ali',
        'extend_info' => [],
        'user_id' => $user->id,
        'currency' => 'USD',
        'put_on_at' => null,
    ];
});
