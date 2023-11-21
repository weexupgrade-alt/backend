<?php

namespace Database\Factories;

use App\AdminUser;
use Carbon\Carbon;
use App\Models\Robot;
use App\Models\RobotPutawayJob;
use App\WarehouseEntriesStocktake;
use App\Models\RobotTote;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(
    RobotPutawayJob::class,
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
            'stocktake_id' => function () {
                return factory(WarehouseEntriesStocktake::class)->create()->id;
            },
            'source_type' => RobotPutawayJob::SOURCE_TYPE_WAREHOUSE_ENTRY,
            'state' => $faker->randomElement(RobotPutawayJob::getStateLists()),
            'license_plate' => $faker->word(),
            'job_date' => Carbon::now(),
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ];
    }
);
