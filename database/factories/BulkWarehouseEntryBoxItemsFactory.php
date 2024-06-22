<?php

use App\BulkCommodity;
use App\BulkWarehouseEntryBox;
use App\BulkWarehouseEntryBoxItem;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(BulkWarehouseEntryBoxItem::class, function (Faker $faker) {
    return [
        'count' => $faker->randomNumber(),
        'state' => $faker->word(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'mounted_count' => $faker->randomNumber(),
        'real_count' => $faker->randomNumber(),
        'commodity_id' => function () {
            return factory(BulkCommodity::class)->create()->id;
        },
        'box_id' => function () {
            return factory(BulkWarehouseEntryBox::class)->create()->id;
        },
        'data_type' => 'bulk_commodity',
    ];
});
