<?php

use App\Commodity;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\User;
use App\Warehouse;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(OrderAddress::class, function (Faker $faker) {
    return [
        'orderable_id' => function () {
            return factory(OutboundOrder::class)->create()->id;
        },
        'country' =>'US',
        'contact_name' => 'TEST NAME',
        'street1' => '4101 W 42nd Pl, Chicago',
        'city' => 'Chicago',
        'state' => 'IL',
        'postal_code' => '60632',
        'orderable_type' => 'App\OutboundOrder',
    ];
});
