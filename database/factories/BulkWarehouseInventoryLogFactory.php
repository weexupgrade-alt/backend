<?php

use App\BulkWarehouseStorage;
use App\User;
use App\Warehouse;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(\App\BulkWarehouseInventoryLog::class, function (Faker $faker) {
    $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
        'warehouse_id' => 1,
        'user_id' => 80000,
    ]);
    return [
        'data_type' => 'bulk_commodity',
        'logable_type' => $faker->word(),
        'logable_id' => $faker->word(),
        'event' => $faker->randomElement(['bulk-commodity-storage-change','bulk-scattered-change']),
        'warehouse_id' => Warehouse::query()->first()->id,
        'change_method' => $faker->word(),
        'add_quantity' => 1,
        'deduce_quantity' => 2,
        'before_quantity' => 3,
        'after_quantity' => 4,
        'commodity_id' => 5,
        'commodity_name' => $faker->word(),
        'commodity_barcode' => $faker->word(),
        'container_id' => $bulkWarehouseStorage->id,
        'container' => $bulkWarehouseStorage->container_id,
        'order_id' => null,
        'order_no' => null,
        'entry_id' => null,
        'entry_no' => null,
        'user_id' => function () {
            return User::query()->first()->id;
        },
        'order_type' => $faker->word(),
        'request_id' => $faker->word(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
    ];
});
