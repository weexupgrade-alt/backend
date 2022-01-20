<?php

use App\BulkWarehouseStorage;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(ReturnPlanEntryBox::class, function (Faker $faker) {
    return [
        'boxId' => 1,
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'trackingNumber' => "t" . microtime(true),
        'state' => 'checked',
        'price_table' => null,
        'entry_id' => function () {
            return factory(ReturnPlanEntry::class)->create()->id;
        },
        'container_id' => function () {
            return factory(BulkWarehouseStorage::class)->create()->id;
        },
    ];
});
