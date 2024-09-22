<?php

use App\BulkOutboundOrder;
use App\User;
use App\Warehouse;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(BulkOutboundOrder::class, function (Faker $faker) {
    return [
        'orderId' => $faker->word(),
        'shipping_channel_key' => 'FedEx_GRD',
        'order_type' => $faker->randomElement([BulkOutboundOrder::TYPE_BILL_TO_THIRD, BulkOutboundOrder::TYPE_TRANSFER, BulkOutboundOrder::TYPE_CUSTOMER_LABEL, BulkOutboundOrder::TYPE_VC]),
        'type' => $faker->randomElement([BulkOutboundOrder::TYPE_BILL_TO_THIRD, BulkOutboundOrder::TYPE_TRANSFER, BulkOutboundOrder::TYPE_CUSTOMER_LABEL, BulkOutboundOrder::TYPE_VC]),
        //'type' => $faker->randomElement(['transfer', 'customer_label', 'bill_to_third', 'vc']),
        'state' => $faker->randomElement(['draft', 'waiting_for_sub_box', 'waiting_for_confirm_sub_box', 'waiting_for_packing_slip', 'waiting_for_tracking', 'waiting_for_ship', 'uncharged']),
        'user_id' => function () {
            return factory(User::class)->create()->id;
        },
        'warehouse_id' => function () {
            return factory(Warehouse::class)->create()->id;
        },
        'erp_name' => null,
        'erp_order_id' => $faker->word(),
    ];
});
