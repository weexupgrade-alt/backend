<?php

use App\WarehouseStorageBox;
use App\WarehouseStorage;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(WarehouseStorageBox::class, function (Faker $faker) {
    return [
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'boxId' => $faker->word(),
        'container_id' => function () {
            return factory(WarehouseStorage::class)->create()->id;
        },
        'tracking_no' => $faker->word
    ];
});
