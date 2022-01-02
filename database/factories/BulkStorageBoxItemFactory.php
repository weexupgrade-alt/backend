<?php

use App\BulkCommodity;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(BulkStorageBoxItem::class, function (Faker $faker) {
    return [
        'commodity_type' => $faker->word(),
        'count' => $faker->randomNumber(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'mounted_count' => $faker->randomNumber(),
        'put_on_at' => Carbon::now(),

        'commodity_id' => function () {
            return factory(BulkCommodity::class)->create()->id;
        },
        'box_id' => function () {
            return factory(BulkStorageBox::class)->create()->id;
        },
    ];
});
