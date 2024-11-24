<?php

use App\WarehouseStorageHistory;
use App\User;
use App\WarehouseStorage;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(WarehouseStorageHistory::class, function (Faker $faker) {
    return [
        'user_id' => factory(User::class)->create()->id,
        'type' => 'box',
        'source' => 'warehouse-entry',
        'held_at' => Carbon::now(),
        'last_paid_at' => null,
        'next_paid_at' => Carbon::now(),
        'container_id' => factory(WarehouseStorage::class)->create()->id,
        'data_type' => 'commodity',
    ];
});
