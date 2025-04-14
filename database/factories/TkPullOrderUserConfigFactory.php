<?php

namespace Database\Factories;

use App\Models\Tiktok\ThirdPartyShopInfo;
use App\Models\Tiktok\TkPullOrderUserConfig;
use App\User;
use Faker\Generator as Faker;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(TkPullOrderUserConfig::class, function (Faker $faker) {

        $intervalTime = $this->faker->numberBetween(1, 30);
        $intervalUnit = $this->faker->randomElement(['MINUTE', 'HOUR', 'DAY']);
        $user = factory(User::class)->create();
        $thirdPartyShop = factory(ThirdPartyShopInfo::class)->create(['user_id' => $user->id]);
        return [
            'user_id' => $user->id,
            'third_party_shop_info_id' => $thirdPartyShop->id,
            'first_pull' => true,
            'enable' => true,
            'interval_time' => $intervalTime,
            'interval_time_unit' => $intervalUnit,
            'pull_time_start' => now()->subHours(1)->timestamp,
            'pull_time_end' => now()->timestamp,
            'next_pull_time_start' => now()->addHours(1)->timestamp,
        ];
});
