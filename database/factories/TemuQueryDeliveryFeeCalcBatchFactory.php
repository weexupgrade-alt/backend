<?php

use App\Models\Temu\TemuQueryDeliveryFeeCalc;
use App\Models\Temu\TemuQueryDeliveryFeeCalcBatch;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(TemuQueryDeliveryFeeCalcBatch::class, function (Faker $faker) {
    $feeCalc = factory(TemuQueryDeliveryFeeCalc::class)->create();
    return [
        'user_id' => $feeCalc->user_id,
        'cw_warehouse_code' => 'IL1',
        'logistics_product_code' => 'UPS_GRD',
        'batch_group_id' => $feeCalc->batch_group_id,
        'calc_id' => $feeCalc->id,
        'batch_id' => $faker->numerify('CWTB##########################'),
        'order_list' => '',
    ];
});
