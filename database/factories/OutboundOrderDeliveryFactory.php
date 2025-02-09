<?php

use App\BulkOutboundOrder;
use App\OutboundOrderDelivery;
use App\User;
use App\Warehouse;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(OutboundOrderDelivery::class, function (Faker $faker) {
    return [
        'order_id' =>  function () {
            return factory(BulkOutboundOrder::class)->create()->id;
        },
        'shipping_channel_key' => 'FedEx_GRD',
        'reference_2' => 'abc',
        'ship_from' => json_encode(['key' => 'value']),
        'custom_channel' => 1,
        'meta' => ['key' => 'value'],
        'bill_of_landing' => 'bill123',
        'packing_slip_url' => 'slip_url',
        'third_part_order_id' => 'third_id',
        'sub_box_type' => 1,
    ];
});
