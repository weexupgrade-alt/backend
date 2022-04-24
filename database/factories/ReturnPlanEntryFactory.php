<?php

use App\ReturnPlanEntry;
use App\User;
use App\Warehouse;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(ReturnPlanEntry::class, function (Faker $faker) {
    return [
        'entryId' => "RP" . microtime(true),
        'selfDelivery' => $faker->boolean(),
        'weight' => $faker->numberBetween(1, 10000),
        'delivery' => null,
        'state' => 'confirmed',
        'sender' => $faker->word(),
        'address' => $faker->address(),
        'zipCode' => $faker->postcode(),
        'contact' => $faker->word(),
        'remark' => $faker->word(),
        'questionRemark' => null,
        'boxes_count' => $faker->randomNumber(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'is_truck' => $faker->boolean(),
        'cant_sold_barcodes' => null,
        'ws_storage_index' => null,
        'is_check_repair' => $faker->boolean(),
        'price_table' => null,
        'is_inbound_first' => $faker->boolean(),
        'scan_order_at' => Carbon::now(),

        'user_id' => function () {
            return factory(User::class)->create()->id;
        },
        'warehouse_id' => function () {
            return factory(Warehouse::class)->create()->id;
        },
    ];
});
