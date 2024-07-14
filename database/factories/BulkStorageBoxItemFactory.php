<?php

use App\BulkCommodity;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\Warehouse;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(BulkStorageBoxItem::class, function (Faker $faker) {
    $now = Carbon::now();

    return [
        'commodity_type' => $faker->word(),
        'data_type' => 'bulk_commodity',
        'count' => $faker->randomNumber(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'mounted_count' => 100,
        'put_on_at' => $now->subDays($faker->randomElement([ //根据价格表，从几个库龄区间中随机选择一个
            $faker->numberBetween(0, 30),
            $faker->numberBetween(31, 60),
            $faker->numberBetween(61, 90),
            $faker->numberBetween(91, 120),
            $faker->numberBetween(121, 180),
            $faker->numberBetween(181, 360),
            $faker->numberBetween(361, 999)
        ])),
        'commodity_id' => function () {
            return factory(BulkCommodity::class)->create()->id;
        },
        'box_id' => function () {
            return factory(BulkStorageBox::class)->create()->id;
        },
        'container_id' => $faker->randomNumber(),
        'storage_area' => Warehouse::AREA_RACK,
        'warehouse_id' => 1,
    ];
});
