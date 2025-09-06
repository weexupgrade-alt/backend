<?php

namespace Database\Factories;

use App\Commodity;
use Carbon\Carbon;
use App\WarehouseStorage;
use App\Models\RobotOrderJob;
use App\Models\RobotOrderJobTask;
use App\OrderAddress;
use App\OutboundOrder;
use Faker\Generator as Faker;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(
    RobotOrderJobTask::class,
    function (Faker $faker) {
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $commodity->user_id,
            'warehouse_id' => 1,
        ]);
        $container = factory(WarehouseStorage::class)->create(['warehouse_id' => 1, 'commodity_id' => $commodity->id]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id,
        ]);
        return [
            'job_id' => function () {
                return factory(RobotOrderJob::class)->create()->id;
            },
            'warehouse_id' => 1,
            'container_id' => $container->id,
            'storage_area' => $faker->randomElement(['stack','rack']),
            'user_id' => $commodity->user_id,
            'commodity_id' => $commodity->id,
            'orderable_id' => $order->id,
            'order_sn' => $order->orderId,
            'state' => $faker->randomElement(RobotOrderJobTask::getStateLists()),
            'cust_owner' => $faker->word(),
            'task_type' => $faker->randomElement(['PICK','PACK']),
            'task_location' => $faker->word(),
            'item_no' => $commodity->barCode,
            'item_upc' => $commodity->SKU,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ];
    }
);
