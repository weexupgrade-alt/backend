<?php

use App\User;
use App\Warehouse;
use App\WarehouseEntry;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(WarehouseEntry::class, function (Faker $faker) {
    return [
        'entryId' => $faker->word(),
        'trackingNumber' => $faker->word(),
        'selfDelivery' => $faker->boolean(),
        'weight' => $faker->word(),
        'delivery' => $faker->word(),
        'state' => $faker->word(),
        'sender' => $faker->word(),
        'address' => $faker->address(),
        'zipCode' => $faker->postcode(),
        'contact' => $faker->word(),
        'remark' => $faker->word(),
        'questionRemark' => $faker->word(),
        'boxes_count' => $faker->randomNumber(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'count_status' => $faker->randomNumber(),
        'state_table' => $faker->words(),
        'is_truck' => $faker->boolean(),
        'is_transport' => $faker->boolean(),
        'commercial_invoice_url' => $faker->url(),
        'packing_list_url' => $faker->url(),
        'customs_file_url' => $faker->url(),
        'entry_type' => $faker->word(),
        'is_official_shipper' => $faker->boolean(),
        'has_live_unloading_charge' => $faker->boolean(),
        'container_standard' => $faker->word(),

        'user_id' => function () {
            return factory(User::class)->create()->id;
        },
        'warehouse_id' => function () {
            return factory(Warehouse::class)->create()->id;
        },
    ];
});
