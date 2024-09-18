<?php

use App\Models\Temu\TemuQueryBatchOrder;
use App\Models\Temu\TemuQueryBatchOrderList;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(TemuQueryBatchOrderList::class, function (Faker $faker) {
    $batchOrder = factory(TemuQueryBatchOrder::class)->create();
    return [
        'batch_id' => $batchOrder->id,
        'batch_order_no' => $batchOrder->batch_order_no,
        'user_id' => $batchOrder->user_id,
        'split_order_list' => [],
    ];
});
