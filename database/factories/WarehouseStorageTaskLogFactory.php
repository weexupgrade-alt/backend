<?php

use App\Models\WarehouseStorageTaskLog;
use App\Models\WarehouseStorageTask;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(WarehouseStorageTaskLog::class, function (Faker $faker) {
    $task = factory(WarehouseStorageTask::class)->create();
    return [
        'task_id' => $task->id,
        'meta' => [],
    ];
});
