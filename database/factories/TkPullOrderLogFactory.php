<?php

namespace Database\Factories;

use App\Models\Tiktok\TkPullOrderLog;
use App\Models\Tiktok\TkPullOrderUserConfig;
use App\User;
use Faker\Generator as Faker;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(TkPullOrderLog::class, function (Faker $faker) {
    $user = factory(User::class)->create();
    return [
        'tk_pull_order_user_config_id' => factory(TkPullOrderUserConfig::class)->create(['user_id' => $user->id])->id,
        'user_id' => $user->id,
        'batch_no' => $this->faker->unique()->uuid,
        'pull_time_start' => now()->timestamp,
        'pull_time_end' => now()->timestamp,
        'pull_status' => $this->faker->randomElement(['SUCCESS', 'FAIL']),
        'pull_error_message' => function (array $attributes) {
            return $attributes['pull_status'] === 'FAIL'
                ? $this->faker->sentence
                : null;
        },
    ];
});
