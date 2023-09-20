<?php


/** @var \Illuminate\Database\Eloquent\Factory $factory */

use App\Commodity;
use App\User;
use App\Warehouse;
use App\WarehouseEntriesStocktake;
use App\WarehouseEntriesStocktakeItem;
use Faker\Generator as Faker;

$factory->define(WarehouseEntriesStocktakeItem::class, function (Faker $faker) {
    return [
        'stocktake_id' => function () {
            return factory(WarehouseEntriesStocktake::class)->create()->id;
        },
        'commodity_id' => function () {
            return factory(Commodity::class)->create()->id;
        },
        'warehouse_id' => function () {
            return factory(Warehouse::class)->create()->id;
        },
        'count' => $faker->numberBetween(1, 100),
        'unqualified_count' => $faker->numberBetween(1, 100),
        'put_item_count' => $faker->numberBetween(1, 100),
        'entry_max_count' => $faker->numberBetween(1, 100),
        'user_id' => function () {
            return factory(User::class)->create()->id;
        },
    ];
});