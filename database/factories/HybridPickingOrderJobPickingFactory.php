<?php

namespace Database\Factories;

use App\Models\HybridPickingOrderJobEventLog;
use App\Models\HybridPickingOrderJobPicking;
use App\Models\HybridPickingOrderJobTask;
use Carbon\Carbon;
use App\Models\RobotToteBin;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(
    HybridPickingOrderJobPicking::class,
    function (Faker $faker) {
        $HybridPickingOrderJobTask = \factory(HybridPickingOrderJobTask::class)->create();
        $eventLog = \factory(HybridPickingOrderJobEventLog::class)->create();
        $toteBin = \factory(RobotToteBin::class)->create();
        return [
            'job_id'            => $HybridPickingOrderJobTask->job_id,
            'task_id'           => $HybridPickingOrderJobTask->id,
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
            'exception_code'    => $faker->word(),
            'exception_reason'  => $faker->word(),
            'created_at'        => Carbon::now(),
            'updated_at'        => Carbon::now(),
        ];
    }
);
