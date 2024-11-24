<?php

use App\WarehouseStorageBox;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryError;
use App\User;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(ReturnPlanEntryError::class, function (Faker $faker) {
    return [
        'state' => $faker->word(),
        'barcode' => $faker->word(),
        'count' => $faker->randomNumber(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'new_barcode' => $faker->word(),
        'images' => $faker->words(),

        'entry_id' => function () {
            return factory(ReturnPlanEntry::class)->create()->id;
        },
        'user_id' => function () {
            return factory(User::class)->create()->id;
        },
        'tracking' => function () {
            return factory(WarehouseStorageBox::class)->create()->tracking_no;
        },
    ];
});
