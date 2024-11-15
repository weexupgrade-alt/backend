<?php

use App\BulkOutboundOrder;
use App\WarehouseEntry;
use App\WarehouseEntryBox;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(WarehouseEntryBox::class, function (Faker $faker) {
    return [
        'boxId' => $faker->word(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
        'state' => $faker->word(),
        'entry_id' => function () {
            return factory(WarehouseEntry::class)->create()->id;
        },
        'order_id' => function () {
            return factory(BulkOutboundOrder::class)->create()->id;
        },
        'data_type' => 'bulk_commodity',
    ];
});
