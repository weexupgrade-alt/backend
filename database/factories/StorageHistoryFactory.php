<?php

use App\StorageHistory;
use App\User;
use App\WarehousesStorage;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(StorageHistory::class, function (Faker $faker) {
    return [
        'user_id' => factory(User::class)->create()->id,
        'type' => 'box',
        'source' => 'warehouse-entry',
        'held_at' => Carbon::now(),
        'last_paid_at' => null,
        'next_paid_at' => Carbon::now(),
        'container_id' => factory(WarehousesStorage::class)->create()->id,
        'data_type' => 'commodity',
    ];
});
