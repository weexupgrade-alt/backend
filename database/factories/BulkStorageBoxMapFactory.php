<?php

use App\BulkStorageBox;
use App\BulkStorageBoxMap;
use App\BulkWarehouseEntryBox;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(BulkStorageBoxMap::class, function (Faker $faker) {
    return [
        'bulk_warehouse_entry_box_id' => function () {
            return factory(BulkWarehouseEntryBox::class)->create()->id;
        },
        'bulk_storage_box_id' => function () {
            return factory(BulkStorageBox::class)->create()->id;
        },
        'updated_at' => Carbon::now(),
        'created_at' => Carbon::now(),
    ];
});
