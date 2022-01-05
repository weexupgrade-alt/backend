<?php

use App\BulkCommodity;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(BulkStorageBoxItem::class, function (Faker $faker) {
    $now = Carbon::now();
    return [
        'commodity_type' => $faker->word(),
        'count' => $faker->randomNumber(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'mounted_count' => 100,
        'put_on_at' => $faker->randomElement([ //根据价格表，从几个库龄区间中随机选择一个
            $now->subDays($faker->numberBetween(0,30)),
            $now->subDays($faker->numberBetween(31,60)),
            $now->subDays($faker->numberBetween(61,90)),
            $now->subDays($faker->numberBetween(91,120)),
            $now->subDays($faker->numberBetween(121,180)),
            $now->subDays($faker->numberBetween(181,360)),
            $now->subDays($faker->numberBetween(361,999)),
        ]),

        'commodity_id' => function () {
            return factory(BulkCommodity::class)->create()->id;
        },
        'box_id' => function () {
            return factory(BulkStorageBox::class)->create()->id;
        },
    ];
});
