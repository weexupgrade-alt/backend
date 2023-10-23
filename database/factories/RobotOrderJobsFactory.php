<?php

namespace Database\Factories;

use App\AdminUser;
use Carbon\Carbon;
use App\Models\Robots;
use App\Models\RobotOrderJobs;
use App\Models\RobotTotes;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(
    RobotOrderJobs::class,
    function (Faker $faker) {
        return [
            'warehouse_id' => 1,
            'admin_id' => function () {
                return factory(AdminUser::class)->create()->id;
            },
            'robot_id' => function () {
                return factory(Robots::class)->create()->id;
            },
            'tote_id' => function () {
                return factory(RobotTotes::class)->create()->id;
            },
            'state' => $faker->randomElement(RobotOrderJobs::getStateLists()),
            'job_date' => Carbon::now(),
            'job_method' => $faker->randomElement(['STANDARD','SINGLE']),
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ];
    }
);
