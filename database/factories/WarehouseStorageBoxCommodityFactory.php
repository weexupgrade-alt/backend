<?php

use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(WarehouseStorageBoxCommodity::class, function (Faker $faker) {
    $now = Carbon::now();
    return [
        'count' => $faker->randomNumber(),
        'data_type' => 'commodity',
        'put_on_at' => $now->subDays($faker->randomElement([  //根据价格表，从几个库龄区间中随机选择一个
            $faker->numberBetween(0, 30),
            $faker->numberBetween(31, 60),
            $faker->numberBetween(61, 90),
            $faker->numberBetween(91, 120),
            $faker->numberBetween(121, 180),
            $faker->numberBetween(181, 360),
            $faker->numberBetween(361, 999)
        ])),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'warehouse_id' => function () {
            return factory(Warehouse::class)->create()->id;
        },
        'mounted_count' => 1,
        'storage_batch_id' => $faker->randomNumber(),
        'released_at' => Carbon::now(),
        'last_paid_at' => Carbon::now(),
        'next_paid_at' => Carbon::now(),
        'last_executed_at' => Carbon::now(),
        'source' => $faker->word(),
        'container_id' => function () {
            return factory(WarehouseStorage::class)->create()->container_id;
        },
        'commodity_id' => function () {
            return factory(\App\Commodity::class)->create()->id;
        },
        'box_id' => function () {
            return factory(\App\WarehouseStorageBox::class)->create()->id;
        },
    ];
});
