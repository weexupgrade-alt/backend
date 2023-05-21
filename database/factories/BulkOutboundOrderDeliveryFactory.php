<?php

use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\User;
use App\Warehouse;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(BulkOutboundOrderDelivery::class, function (Faker $faker) {
    return [
        'order_id' =>  function () {
            return factory(BulkOutboundOrder::class)->create()->id;
        },
        'shipping_channel_key' => 'FedEx_GRD',
        'reference_2' => 'abc'
    ];
});
