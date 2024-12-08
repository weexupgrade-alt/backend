<?php

use App\OutboundOrder;
use App\StateMachineLog;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(StateMachineLog::class, function (Faker $faker) {
    return [
        'from' => 'draft',
        'to' => 'waiting_for_sort',
        'logable_id' => factory(OutboundOrder::class),
        'logable_type' => OutboundOrder::class,
    ];
});
