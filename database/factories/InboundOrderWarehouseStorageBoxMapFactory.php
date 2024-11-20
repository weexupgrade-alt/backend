<?php

use App\InboundOrderWarehouseStorageBoxMap;
use App\WarehouseEntryBox;
use \App\WarehouseStorageBox;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(InboundOrderWarehouseStorageBoxMap::class, function (Faker $faker) {
    return [
        'bulk_warehouse_entry_box_id' => function () {
            return factory(WarehouseEntryBox::class)->create()->id;
        },
        'bulk_storage_box_id' => function () {
            return factory(WarehouseStorageBox::class)->create()->id;
        },
        'updated_at' => Carbon::now(),
        'created_at' => Carbon::now(),
    ];
});
