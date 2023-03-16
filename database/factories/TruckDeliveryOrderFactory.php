<?php

namespace Database\Factories;

use App\User;
use App\AdminUser;
use Carbon\Carbon;
use Faker\Generator as Faker;
use App\Models\TruckQueryOrder;
use App\Models\TruckDeliveryOrder;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(TruckDeliveryOrder::class, function (Faker $faker) {
    $userId = factory(User::class)->create([
        'confirmed_clause' => true,
        'can_use_truck_service' => true,
    ])->id;
    return [
        'deliverySN' => $faker->numerify('TD8###########'),
        'state' => $faker->randomElement(['draft','submitted','appointed','loaded','delivered','unloaded','returned','finished','uncharged']),
        'queryId' => function () use ($userId) {
            return factory(TruckQueryOrder::class)->create([
                'status' => TruckQueryOrder::STATE_ANSWERED,
                'userId' => $userId,
            ])->id;
        },
        'userId' => $userId,
        'adminId' => function () {
            return factory(AdminUser::class)->create()->id;
        },
        'email' => $faker->lexify('??????@example.com'),
        'punumber' => $faker->lexify(),
        'dourl' => $faker->word(),
        'pod' => $faker->word(),
        'eir' => $faker->word(),
        'deliveryFiles' => [$faker->word()],
        'extra_files' => [$faker->word()],
        'chargeTable' => [],
        'containerNumber' => $faker->regexify('[A-Z]{4}\d{7}'),
        'arrivedAt' => $faker->dateTimeBetween('today', '+1 day'),
        'appointed_at' => $faker->dateTimeBetween('+1 day', '+2 days'),
        'loaded_at' => $faker->dateTimeBetween('+2 day', '+3 days'),
        'delivered_at' => $faker->dateTimeBetween('+3 day', '+4 days'),
        'unloaded_at' => $faker->dateTimeBetween('+4 day', '+5 days'),
        'returned_at' => $faker->dateTimeBetween('+5 day', '+6 days'),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
    ];
});
