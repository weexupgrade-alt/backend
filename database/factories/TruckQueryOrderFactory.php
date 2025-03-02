<?php

namespace Database\Factories;

use App\User;
use App\AdminUser;
use Carbon\Carbon;
use Faker\Generator as Faker;
use App\Models\TruckQueryOrder;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(TruckQueryOrder::class, function (Faker $faker) {
    return [
        'querySN' => $faker->numerify('TQ8###########'),
        'userId' => function () {
            return factory(User::class)->create([
                'confirmed_clause' => true,
                'email_verify' => true,
                'can_use_truck_service' => true,
            ])->id;
        },
        'adminId' => function () {
            return factory(AdminUser::class)->create()->id;
        },
        'dock' => $faker->word(),
        'country' => $faker->randomElement(['US','CA','DE']),
        'state' => $faker->regexify('[A-Z]{2}'),
        'city' => $faker->word(),
        'zipcode' => $faker->numerify('#####'),
        'address' => $faker->word(),
        'containerStandard' => $faker->randomElement(['20GP','40GP','40HQ','45HQ','Other']),
        'isDangerous' => $faker->boolean(),
        'liveOrDrop' => $faker->randomElement(['live','drop']),
        'weight' => $faker->randomFloat(2, 1000, 30000),
        'entryCount' => $this->faker->randomElement([1, 2, 3, 4, 5, 6, 7, 8, 9]),
        'drayage' => $faker->randomFloat(2, 1000, 3000),
        'validBefore' => $faker->dateTimeBetween('+3 day', '+4 weeks'),
        'predictedDeliveryStart' => $faker->dateTimeBetween('+1 day', '+2 days'),
        'predictedDeliveryEnd' => $faker->dateTimeBetween('+2 days', '+4 weeks'),
        'client_remark' => $faker->sentence(),
        'host_remark' => $faker->sentence(),
        'standard_remark' => $faker->sentence(),
        'created_at' => Carbon::now(),
        'updated_at' => Carbon::now(),
    ];
});
