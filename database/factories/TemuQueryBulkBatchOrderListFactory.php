<?php

use App\Models\Temu\TemuQueryBulkBatchOrder;
use App\Models\Temu\TemuQueryBulkBatchOrderList;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(TemuQueryBulkBatchOrderList::class, function (Faker $faker) {
    $batchOrder = factory(TemuQueryBulkBatchOrder::class)->create();
    return [
        'bulk_batch_id' => $batchOrder->id,
        'batch_order_no' => $batchOrder->batch_order_no,
        'user_id' => $batchOrder->user_id,
        'split_order_list' => [],
    ];
});
