<?php

use App\BulkCommodity;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryBoxItem;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(ReturnPlanEntryBoxItem::class, function (Faker $faker) {
    return [
        'count' => $faker->randomNumber(),
        'mounted_count' => $faker->randomNumber(),
        'state' => $faker->word(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'commodity_id' => function () {
            return factory(BulkCommodity::class)->create()->id;
        },
        'box_id' => function () {
            return factory(ReturnPlanEntryBox::class)->create()->id;
        },
    ];
});
