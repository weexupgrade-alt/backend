<?php

use App\BulkStorageBox;
use App\BulkWarehouseStorage;
use App\ReturnPlanEntryBox;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(BulkStorageBox::class, function (Faker $faker) {
    return [
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'boxId' => $faker->word(),

        'container_id' => function () {
            return factory(BulkWarehouseStorage::class)->create()->id;
        },
        'tracking_no' => function () {
            return factory(ReturnPlanEntryBox::class)->create()->trackingNumber;
        },
    ];
});
