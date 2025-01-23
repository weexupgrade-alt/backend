<?php

use App\ImportTask;
use Faker\Generator as Faker;
use Illuminate\Support\Carbon;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(ImportTask::class, function (Faker $faker) {
    return [
        'status' => 0,
        'file_path' => $faker->word(),
        'type' => 'OSMImport',
        'terminate_message' => $faker->word(),
        'params' => ['warehouse_id' => 1],
        'progress' => [],
        'started_at' => Carbon::now(),
        'ended_at' => Carbon::now(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
    ];
});
