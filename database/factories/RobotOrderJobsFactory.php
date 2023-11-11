<?php

namespace Database\Factories;

use App\AdminUser;
use App\BatchOutboundOrder;
use Carbon\Carbon;
use App\Models\Robot;
use App\Models\RobotOrderJob;
use App\Models\RobotTote;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(
    RobotOrderJob::class,
    function (Faker $faker) {
        return [
            'warehouse_id' => 1,
            'admin_id' => function () {
                return factory(AdminUser::class)->create()->id;
            },
            'robot_id' => function () {
                return factory(Robot::class)->create()->id;
            },
            'tote_id' => function () {
                return factory(RobotTote::class)->create()->id;
            },
            'batch_id' => function () {
                return factory(BatchOutboundOrder::class)->create()->id;
            },
            'state' => $faker->randomElement(RobotOrderJob::getStateLists()),
            'job_date' => Carbon::now(),
            'job_method' => $faker->randomElement(['STANDARD','SINGLE']),
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ];
    }
);
