<?php

use App\Models\Temu\TemuQueryCustomerLabelBatchOrder;
use App\Models\Temu\TemuQueryCustomerLabelBatchOrderList;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(TemuQueryCustomerLabelBatchOrderList::class, function (Faker $faker) {
    $batchOrder = factory(TemuQueryCustomerLabelBatchOrder::class)->create();
    return [
        'bulk_batch_id' => $batchOrder->id,
        'batch_order_no' => $batchOrder->batch_order_no,
        'user_id' => $batchOrder->user_id,
        'split_order_list' => [],
    ];
});
