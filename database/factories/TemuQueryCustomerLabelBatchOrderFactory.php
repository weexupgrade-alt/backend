<?php

use App\Models\Temu\TemuQueryCustomerLabelBatchOrder;
use App\User;
use App\Warehouse;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(TemuQueryCustomerLabelBatchOrder::class, function (Faker $faker) {
    $warehouse = factory(Warehouse::class)->create();
    return [
        'batch_order_no' => $faker->numerify('batch-order-no-#####'),
        'cw_provider_code' => $faker->word(),
        'cw_provider_name' => $faker->word(),
        'cw_custom_code' => $faker->word(),
        'carrier_name' => $faker->word(),
        'tracking_number' => $faker->word(),
        'shipping_label' => $faker->word(),
        'img_type' => 'PDF',
        'platform' => 'Temu',
        'cw_warehouse_code' => $warehouse->code,
        'cw_warehouse_name' => $warehouse->code,
        'estimated_delivery_time' => Carbon::now()->timestamp,
        'estimated_shipping_time' => Carbon::now()->timestamp,
        'create_order_ts' => Carbon::now()->timestamp,
        'logistics_product_list' => ['UPS_GRD'],
        'order_list' => [],
        'user_id' => function () {
            return factory(User::class)->create()->id;
        },
    ];
});
