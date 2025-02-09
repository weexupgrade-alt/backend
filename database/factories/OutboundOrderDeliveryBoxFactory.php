<?php

use App\OutboundOrder;
use Faker\Generator as Faker;

//App\BulkOutboundOrderDeliveryBox::class
/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(App\OutboundOrderDeliveryBox::class, function (Faker $faker) {
    return [
        'order_id' => factory(OutboundOrder::class),
    ];
});
