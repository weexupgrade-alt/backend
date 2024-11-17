<?php

use App\InboundOrderReservation;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(InboundOrderReservation::class, function (Faker $faker) {
    return [
        'warehouse_id' => 1,
        'location' => $faker->word(),
        'note' => $faker->word(),
        'entryId' => $faker->word(),
        'start_at' => $faker->dateTime()->format('Y-m-d H:i:s'),
        'end_at' => $faker->dateTime()->format('Y-m-d H:i:s'),
        'is_bulk' => false,
        'reservable_id' => $faker->randomNumber(),
        'reservable_type' => 'App\WarehouseEntry',
    ];
});
