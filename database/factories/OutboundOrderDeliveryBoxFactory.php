<?php

use App\OutboundOrderDelivery;
use App\OutboundOrderDeliveryBox;
use Faker\Generator as Faker;

//App\BulkOutboundOrderDeliveryBox::class
/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(App\OutboundOrderDeliveryBox::class, function (Faker $faker) {
    return [
        'delivery_id' => factory(OutboundOrderDelivery::class),
    ];
});
