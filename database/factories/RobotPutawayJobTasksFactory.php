<?php

namespace Database\Factories;

use App\Commodity;
use Carbon\Carbon;
use App\WarehouseEntry;
use App\WarehousesStorage;
use App\Models\RobotToteBins;
use App\Models\RobotPutawayJobs;
use App\Models\RobotPutawayJobTasks;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(
    RobotPutawayJobTasks::class,
    function (Faker $faker) {
        $commodity = factory(Commodity::class)->create();
        $order = factory(WarehouseEntry::class)->create(['user_id' => $commodity->user_id]);
        $container = factory(WarehousesStorage::class)->create(['warehouse_id' => 1, 'commodity_id' => $commodity->id]);
        return [
            'job_id' => function () {
                return factory(RobotPutawayJobs::class)->create()->id;
            },
            'bin_id' => function () {
                return factory(RobotToteBins::class)->create()->id;
            },
            'warehouse_id' => 1,
            'container_id' => $container->id,
            'storage_area' => $faker->randomElement(['stack','rack']),
            'user_id' => $commodity->user_id,
            'commodity_id' => $commodity->id,
            'orderable_id' => $order->id,
            'order_sn' => $order->entryId,
            'orderable_type' => WarehouseEntry::class,
            'state' => $faker->randomElement(RobotPutawayJobTasks::getStateLists()),
            'cust_owner' => $faker->word(),
            'task_type' => $faker->randomElement(['PUT','PUTDROP']),
            'task_location' => $faker->word(),
            'item_no' => $commodity->barCode,
            'item_upc' => $commodity->SKU,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ];
    }
);
