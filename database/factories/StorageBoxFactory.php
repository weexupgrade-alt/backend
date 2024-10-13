<?php

use App\StorageBox;
use App\WarehousesStorage;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(StorageBox::class, function (Faker $faker) {
    return [
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'boxId' => $faker->word(),
        'data_type' => 'commodity',
        'container_id' => function () {
            return factory(WarehousesStorage::class)->create()->id;
        },
        'tracking_no' => $faker->word
    ];
});
