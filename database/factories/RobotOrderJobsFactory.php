<?php

namespace Database\Factories;

use App\AdminUser;
use App\OutboundOrderPickingBatch;
use Carbon\Carbon;
use App\Models\Robot;
use App\Models\RobotOrderJob;
use App\Models\RobotTote;
use App\Models\RobotToteBin;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(
    RobotOrderJob::class,
    function (Faker $faker) {
        $toteBin = \factory(RobotToteBin::class)->create();
        return [
            'warehouse_id' => 1,
            'admin_id' => function () {
                return factory(AdminUser::class)->create()->id;
            },
            'robot_id' => function () {
                return factory(Robot::class)->create()->id;
            },
            'tote_id' => $toteBin->tote->id,
            'tote_sn' => $toteBin->tote->tote_sn,
            'bin_id' => $toteBin->tote->id,
            'label_sn' => $toteBin->label_sn,
            'batch_id' => function () {
                return factory(OutboundOrderPickingBatch::class)->create()->id;
            },
            'state' => $faker->randomElement(RobotOrderJob::getStateLists()),
            'job_date' => Carbon::now(),
            'job_method' => $faker->randomElement(['STANDARD','SINGLE']),
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ];
    }
);
