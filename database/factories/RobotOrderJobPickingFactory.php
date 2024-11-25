<?php

namespace Database\Factories;

use App\AdminUser;
use App\OutboundOrderPickingBatch;
use Carbon\Carbon;
use App\Models\Robot;
use App\Models\RobotEventLog;
use App\Models\RobotOrderJob;
use App\Models\RobotOrderJobPicking;
use App\Models\RobotOrderJobTask;
use App\Models\RobotToteBin;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(
    RobotOrderJobPicking::class,
    function (Faker $faker) {
        $robotOrderJobTask = \factory(RobotOrderJobTask::class)->create();
        $eventLog = \factory(RobotEventLog::class)->create();
        $toteBin = \factory(RobotToteBin::class)->create();
        return [
            'job_id'            => $robotOrderJobTask->job_id,
            'task_id'           => $robotOrderJobTask->id,
            'eventlog_id'       => $eventLog->id,
            'tote_id'           => $toteBin->tote_id,
            'tote_sn'           => $toteBin->tote->tote_sn,
            'bin_id'            => $toteBin->id,
            'label_sn'          => $toteBin->label_sn,
            'task_qty'          => $faker->numberBetween(1, 10),
            'exec_qty'          => $faker->numberBetween(1, 10),
            'exec_user'         => $faker->word(),
            'exec_date'         => Carbon::now(),
            'exec_robot'        => $faker->word(),
            'task_location'     => $faker->word(),
            'execption_code'    => $faker->word(),
            'execption_reason'  => $faker->word(),
            'created_at'        => Carbon::now(),
            'updated_at'        => Carbon::now(),
        ];
    }
);
