<?php

/** @var \Illuminate\Database\Eloquent\Factory $factory */

use App\Models\DailyTask;
use Faker\Generator as Faker;

$factory->define(DailyTask::class, function (Faker $faker) {
    return [
        'type' => $faker->randomElement([DailyTask::TYPE_AUTO_OUTBOUND]),
        'state' => $faker->randomElement([DailyTask::STATE_PROCESSING, DailyTask::STATE_COMPLETED, DailyTask::STATE_FAILED, DailyTask::STATE_INVALID]),
        'admin_id' => function () {
            return factory(\App\AdminUser::class)->create()->id;
        },
        'file_url' => $faker->asciify('http://www.****.com'),
        'verify_result' => $faker->sentence,
        'execute_result' => $faker->sentence,
    ];
});
