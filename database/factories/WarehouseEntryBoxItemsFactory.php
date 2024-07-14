<?php

use App\Commodity;
use App\WarehouseEntryBox;
use App\WarehouseEntryBoxItem;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(WarehouseEntryBoxItem::class, function (Faker $faker) {
    return [
        'count' => $faker->randomNumber(),
        'state' => $faker->word(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'mounted_count' => $faker->randomNumber(),
        'real_count' => $faker->randomNumber(),
        'unqualified_count' => $faker->randomNumber(),

        'commodity_id' => function () {
            return factory(Commodity::class)->create()->id;
        },
        'box_id' => function () {
            return factory(WarehouseEntryBox::class)->create()->id;
        },
        'data_type' => 'commodity',
    ];
});
