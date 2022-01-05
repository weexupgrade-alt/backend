<?php

use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(WarehousesStorageCommodity::class, function (Faker $faker) {
    $now = Carbon::now();
    return [
        'count' => $faker->randomNumber(),
        'put_on_at' => $faker->randomElement([ //根据价格表，从几个库龄区间中随机选择一个
            $now->subDays($faker->numberBetween(0,30)),
            $now->subDays($faker->numberBetween(31,60)),
            $now->subDays($faker->numberBetween(61,90)),
            $now->subDays($faker->numberBetween(91,120)),
            $now->subDays($faker->numberBetween(121,180)),
            $now->subDays($faker->numberBetween(181,360)),
            $now->subDays($faker->numberBetween(361,999)),
        ]),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'warehouse_id' => $faker->randomNumber(),
        'released_at' => Carbon::now(),
        'last_paid_at' => Carbon::now(),
        'next_paid_at' => Carbon::now(),
        'last_executed_at' => Carbon::now(),
        'source' => $faker->word(),
        'container_id' => function () {
            return factory(WarehousesStorage::class)->create()->container_id;
        },
    ];
});
